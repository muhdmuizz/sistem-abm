<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\RekodAudit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SecurityAlertDelivery
{
    private const ADMIN_EVENTS = ['sign_in_rejected', 'oauth_throttled', 'access_denied',
        'superadmin_granted', 'superadmin_removed', 'sessions_revoked'];
    private const LOCK = 17626001;
    private const BATCH = 50;

    public function __construct(private SecurityAlertTransport $transport) {}

    public static function fingerprint(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), (string) config('app.key'));
    }

    private function cutoff(): ?CarbonImmutable
    {
        $value = config('security-alerts.enabled_from');
        if (! config('security-alerts.enabled') || ! is_string($value)
            || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            return null;
        }
        try {
            $instant = CarbonImmutable::parse($value)->utc();
            return $instant->lte(now()) ? $instant : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Once per minute, bounded work. No transport inside the event/audit transaction. */
    public function run(): array
    {
        $cutoff = $this->cutoff();
        if ($cutoff === null) {
            return ['state' => 'disabled_or_unconfigured'];
        }
        if (! DB::selectOne('select pg_try_advisory_lock(?) as acquired', [self::LOCK])->acquired) {
            return ['state' => 'busy'];
        }
        try {
            // A killed worker during the handoff may already have submitted the message.
            // Do not resend blindly; an operator must reconcile with the mail gateway.
            $interrupted = DB::table('security_alert_deliveries')->where('status', 'sending')
                ->update(['status'=>'uncertain','failure_code'=>'interrupted_handoff','updated_at'=>now()->utc()->format('Y-m-d H:i:s.uP')]);
            if ($interrupted > 0) Log::warning('abm.security.alert_interrupted', ['count'=>$interrupted]);
            $this->plan($cutoff);
            $rows = DB::table('security_alert_deliveries as d')
                ->join('peristiwa_keselamatan as e', 'e.id', '=', 'd.event_id')
                ->where('e.alert_required_at', '>=', $cutoff->format('Y-m-d H:i:s.uP'))
                ->whereIn('d.status', ['pending','retry'])
                ->where(fn ($q) => $q->whereNull('d.next_attempt_at')->orWhere('d.next_attempt_at', '<=', now()->utc()->format('Y-m-d H:i:s.uP')))
                ->orderBy('d.id')->limit(self::BATCH)
                ->select('d.*', 'e.event_type', 'e.alert_audience', 'e.target_id', 'e.audit_id', 'e.alert_required_at')->get();
            foreach ($rows as $row) {
                $this->attempt($row);
            }
            $counts = $this->status();
            return ['state'=>'processed'] + $counts;
        } finally {
            DB::selectOne('select pg_advisory_unlock(?)', [self::LOCK]);
        }
    }

    public function status(): array
    {
        $counts = DB::table('security_alert_deliveries')->selectRaw('status, count(*) as total')
            ->groupBy('status')->pluck('total','status')->map(fn ($count) => (int) $count)->all();
        $counts['no_recipient'] = DB::table('peristiwa_keselamatan')->where('alert_plan_status','no_recipient')->count();
        return $counts;
    }

    /** Inspect only safe operational metadata; no recipient addresses or payloads. */
    public function outstanding(): array
    {
        return DB::table('security_alert_deliveries')
            ->whereIn('status',['blocked','uncertain','sending'])
            ->orderBy('id')->limit(100)->get(['id','event_id','status','failure_code','attempts'])->all();
    }

    /** Retry only a confirmed pre-handoff block, never an uncertain external send. */
    public function retryBlocked(int $id): bool
    {
        return DB::table('security_alert_deliveries')->where('id',$id)->where('status','blocked')
            ->whereIn('failure_code',['recipient_not_verified','transport_unconfigured'])
            ->whereNull('attempted_at')->update(['status'=>'pending','attempts'=>0,'next_attempt_at'=>null,
                'failure_code'=>null,'updated_at'=>now()->utc()->format('Y-m-d H:i:s.uP')]) === 1;
    }

    private function plan(CarbonImmutable $cutoff): void
    {
        $ids = DB::table('peristiwa_keselamatan')->whereNotNull('alert_required_at')
            ->where('alert_required_at','>=',$cutoff->format('Y-m-d H:i:s.uP'))->whereNull('alert_planned_at')
            ->orderBy('id')->limit(self::BATCH)->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $event = DB::table('peristiwa_keselamatan')->where('id',$id)->lockForUpdate()->first();
                if ($event === null || $event->alert_planned_at !== null) return;
                $users = collect();
                if ($event->alert_audience === 'superadmin' && in_array($event->event_type,self::ADMIN_EVENTS,true)) {
                    $users = User::where('is_active', true)
                        ->whereHas('penugasanPeranan', fn ($q) => $q->where('peranan',Peranan::Superadmin->value))
                        ->orderBy('id')->get(['id','email']);
                } elseif ($event->alert_audience === 'affected_user' && $event->event_type === 'account_deactivated') {
                    $user = User::whereKey($event->target_id)->where('is_active',false)->first(['id','email']);
                    $audit = RekodAudit::find($event->audit_id);
                    // A later address change must never redirect a deactivation notice.
                    if ($user && is_string($audit?->selepas['email'] ?? null)
                        && self::fingerprint($audit->selepas['email']) === self::fingerprint($user->email)) {
                        $users = collect([$user]);
                    }
                }
                foreach ($users as $user) {
                    DB::table('security_alert_deliveries')->insertOrIgnore([
                        'event_id'=>$id, 'recipient_id'=>$user->id,
                        'recipient_fingerprint'=>self::fingerprint($user->email),
                        'status'=>'pending','created_at'=>now()->utc()->format('Y-m-d H:i:s.uP'),'updated_at'=>now()->utc()->format('Y-m-d H:i:s.uP'),
                    ]);
                }
                if ($users->isEmpty()) Log::warning('abm.security.alert_no_recipient', ['event_id'=>$id]);
                DB::table('peristiwa_keselamatan')->where('id',$id)
                    ->update(['alert_planned_at'=>now()->utc()->format('Y-m-d H:i:s.uP'),'alert_plan_status'=>$users->isEmpty()?'no_recipient':'planned']);
            });
        }
    }

    private function attempt(object $row): void
    {
        $user = User::find($row->recipient_id);
        if (! $user || ! $this->eligible($user,$row)) {
            $this->update($row->id,['status'=>'cancelled','failure_code'=>'recipient_no_longer_eligible']);
            return;
        }
        // Only an address verified by real Google identity in this application is eligible.
        $fingerprint = self::fingerprint($user->email);
        $domain = filter_var($user->email,FILTER_VALIDATE_EMAIL) ? strtolower(substr(strrchr($user->email,'@'),1)) : null;
        if ($domain === null || ! in_array($domain,config('google.workspace_domains',[]),true)
            || ! filled($user->google_subject) || ! hash_equals($fingerprint,(string)$user->security_email_fingerprint)) {
            $this->retryBeforeHandoff($row,'recipient_not_verified');
            return;
        }
        if (! $this->transport->ready()) {
            $this->retryBeforeHandoff($row,'transport_unconfigured');
            return;
        }
        $label = PeristiwaKeselamatan::LABELS[$row->event_type] ?? null;
        if ($label === null) {
            $this->update($row->id,['status'=>'cancelled','failure_code'=>'unknown_event']);
            return;
        }

        // Persist the claim BEFORE any external side effect. Never retry an
        // uncertain SMTP acceptance merely because the worker saw an exception.
        $claimed = DB::table('security_alert_deliveries')->where('id',$row->id)
            ->whereIn('status',['pending','retry'])->update([
                'status'=>'sending','attempts'=>(int)$row->attempts+1,'attempted_at'=>now()->utc()->format('Y-m-d H:i:s.uP'),'updated_at'=>now()->utc()->format('Y-m-d H:i:s.uP'),
            ]);
        if ($claimed !== 1) return;

        $subject = 'Sistem ABM: '.$label;
        $text = $row->alert_audience === 'affected_user'
            ? "Akaun Sistem ABM anda telah dinyahaktifkan. Sila hubungi pentadbir Sistem ABM untuk maklumat lanjut."
            : "Peristiwa keselamatan memerlukan perhatian Superadmin.\nPeristiwa: ".$label.
                "\nRujukan peristiwa: ".$row->event_id."\nSila semak Peristiwa Keselamatan dalam Sistem ABM.";
        $messageId = 'abm-security-'.hash_hmac('sha256',(string)$row->id,(string)config('app.key')).'@abm.invalid';
        try {
            $this->transport->deliver($user->email,$subject,$text,$messageId);
        } catch (Throwable) {
            $this->update($row->id,['status'=>'uncertain','failure_code'=>'handoff_unconfirmed']);
            Log::warning('abm.security.alert_handoff_unconfirmed', ['delivery_id'=>$row->id]);
            return;
        }
        $this->update($row->id,['status'=>'sent','sent_at'=>now()->utc()->format('Y-m-d H:i:s.uP'),'failure_code'=>null,'next_attempt_at'=>null]);
    }

    private function eligible(User $user, object $row): bool
    {
        if (! hash_equals($row->recipient_fingerprint,self::fingerprint($user->email))) return false;
        return match ($row->alert_audience) {
            'superadmin' => $user->is_active && in_array($row->event_type,self::ADMIN_EVENTS,true)
                && $user->penugasanPeranan()->where('peranan',Peranan::Superadmin->value)->exists(),
            'affected_user' => ! $user->is_active && (int)$user->id === (int)$row->target_id
                && $row->event_type === 'account_deactivated',
            default => false,
        };
    }

    private function retryBeforeHandoff(object $row, string $code): void
    {
        $attempt = (int)$row->attempts+1;
        if ($attempt >= 5) Log::warning('abm.security.alert_blocked', ['delivery_id'=>$row->id,'failure_code'=>$code]);
        $this->update($row->id, [
            'attempts'=>$attempt,'status'=>$attempt>=5?'blocked':'retry','failure_code'=>$code,
            'next_attempt_at'=>$attempt>=5?null:now()->addMinutes([1,5,15,30][$attempt-1])->utc()->format('Y-m-d H:i:s.uP'),
        ]);
    }

    private function update(int $id, array $data): void
    {
        DB::table('security_alert_deliveries')->where('id',$id)->update($data+['updated_at'=>now()->utc()->format('Y-m-d H:i:s.uP')]);
    }
}
