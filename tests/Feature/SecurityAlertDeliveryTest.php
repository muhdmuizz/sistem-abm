<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\Ptj;
use App\Models\User;
use App\Services\SecurityAlertDelivery;
use App\Services\SecurityAlertTransport;
use Database\Seeders\OrganisationalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityAlertDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private SecurityAlertTransport $transport;
    private array $sent = [];
    private bool $ready = true;
    private bool $uncertain = false;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfHour());
        $this->seed(OrganisationalReferenceSeeder::class);
        config(['google.workspace_domains'=>['example.test'],'security-alerts.enabled'=>true,
            'security-alerts.enabled_from'=>now()->subMinute()->utc()->format('Y-m-d\TH:i:s\Z')]);
        Mail::fake();
        Http::preventStrayRequests();
        $this->transport = \Mockery::mock(SecurityAlertTransport::class);
        $this->transport->shouldReceive('ready')->andReturnUsing(fn () => $this->ready);
        $this->transport->shouldReceive('deliver')->andReturnUsing(function ($recipient,$subject,$text,$id) {
            if ($this->uncertain) throw new \RuntimeException('synthetic secret from provider');
            $this->sent[] = [$recipient,$subject,$text,$id];
        });
        $this->app->instance(SecurityAlertTransport::class,$this->transport);
    }

    private function user(Peranan $role, bool $active=true, bool $verified=true): User
    {
        $email='recipient-'.(++$this->sequence).'@example.test';
        $user=User::factory()->create(['email'=>$email]);
        $user->forceFill(['is_active'=>$active,'ptj_id'=>Ptj::where('kategori','JPNT')->firstOrFail()->id,
            'google_subject'=>'synthetic-'.$this->sequence,
            'security_email_fingerprint'=>$verified?SecurityAlertDelivery::fingerprint($email):null])->save();
        $user->penugasanPeranan()->create(['peranan'=>$role]);
        return $user->fresh();
    }

    private function event(string $type='sign_in_rejected', ?string $audience='superadmin', ?User $target=null, $at=null, ?int $auditId=null): int
    {
        return DB::table('peristiwa_keselamatan')->insertGetId([
            'group_key'=>hash('sha256','fixture-'.(++$this->sequence)),
            'event_type'=>$type,'occurrences'=>5,'first_seen_at'=>($at??now())->utc()->format('Y-m-d H:i:s.uP'),'last_seen_at'=>($at??now())->utc()->format('Y-m-d H:i:s.uP'),
            'alert_required_at'=>$audience===null?null:($at??now())->utc()->format('Y-m-d H:i:s.uP'),'alert_audience'=>$audience,
            'target_id'=>$target?->id,'audit_id'=>$auditId,
        ]);
    }

    private function runAlerts(): array
    {
        return app(SecurityAlertDelivery::class)->run();
    }

    private function deliveries()
    {
        return DB::table('security_alert_deliveries');
    }

    public function test_disabled_and_invalid_cutoff_never_prepare_or_send(): void
    {
        $this->user(Peranan::Superadmin);
        $this->event();
        config(['security-alerts.enabled'=>false]);
        $this->assertSame('disabled_or_unconfigured',$this->runAlerts()['state']);
        config(['security-alerts.enabled'=>true,'security-alerts.enabled_from'=>'yesterday']);
        $this->assertSame('disabled_or_unconfigured',$this->runAlerts()['state']);
        $this->assertDatabaseCount('security_alert_deliveries',0);
        $this->assertSame([],$this->sent);
    }

    public function test_only_new_high_signal_events_notify_each_eligible_superadmin_once(): void
    {
        $one=$this->user(Peranan::Superadmin);
        $two=$this->user(Peranan::Superadmin);
        $this->user(Peranan::Superadmin,false);
        $this->user(Peranan::PemantauBidaan);
        $historical=$this->event(at:now()->subHour());
        $routine=$this->event('signed_in',null);
        $id=$this->event();
        $this->runAlerts();
        $this->runAlerts();
        $this->assertDatabaseCount('security_alert_deliveries',2);
        $this->assertSame([$one->email,$two->email],array_column($this->sent,0));
        $this->assertSame(2,count(array_unique(array_column($this->sent,3))));
        $this->assertDatabaseMissing('security_alert_deliveries',['event_id'=>$historical]);
        $this->assertDatabaseMissing('security_alert_deliveries',['event_id'=>$routine]);
        $this->assertSame(2,$this->deliveries()->where('event_id',$id)->where('status','sent')->count());
        $this->assertStringNotContainsString($one->email,$this->sent[0][2]);
        $this->assertStringContainsString('Peristiwa Keselamatan',$this->sent[0][2]);
        Mail::assertNothingSent(); // mock is the only delivery sink.
    }

    public function test_pre_handoff_failure_retries_with_backoff_and_never_duplicates(): void
    {
        $user=$this->user(Peranan::Superadmin);
        $this->event();
        $this->ready=false;
        $this->runAlerts();
        $this->assertDatabaseHas('security_alert_deliveries',['recipient_id'=>$user->id,'status'=>'retry','attempts'=>1,'failure_code'=>'transport_unconfigured']);
        $this->ready=true;
        $this->runAlerts();
        $this->assertSame([],$this->sent);
        $this->travel(1)->minutes();
        $this->runAlerts();
        $this->runAlerts();
        $this->assertCount(1,$this->sent);
        $this->assertDatabaseHas('security_alert_deliveries',['recipient_id'=>$user->id,'status'=>'sent','attempts'=>2]);
    }

    public function test_unverified_address_is_not_sent_and_later_verification_can_resume(): void
    {
        $user=$this->user(Peranan::Superadmin,verified:false);
        $this->event();
        $this->runAlerts();
        $this->assertDatabaseHas('security_alert_deliveries',['recipient_id'=>$user->id,'status'=>'retry','failure_code'=>'recipient_not_verified']);
        $this->assertSame([],$this->sent);
        $user->forceFill(['security_email_fingerprint'=>SecurityAlertDelivery::fingerprint($user->email)])->save();
        $this->travel(1)->minutes();
        $this->runAlerts();
        $this->assertCount(1,$this->sent);
    }

    public function test_ambiguous_handoff_and_interrupted_worker_do_not_retry(): void
    {
        $u=$this->user(Peranan::Superadmin);
        $this->event();
        $this->uncertain=true;
        $this->runAlerts();
        $this->assertDatabaseHas('security_alert_deliveries',['recipient_id'=>$u->id,'status'=>'uncertain','failure_code'=>'handoff_unconfirmed']);
        $this->assertDatabaseCount('peristiwa_keselamatan',1);
        $this->deliveries()->update(['status'=>'sending']);
        $this->uncertain=false;
        $this->runAlerts();
        $this->assertDatabaseHas('security_alert_deliveries',['recipient_id'=>$u->id,'status'=>'uncertain','failure_code'=>'interrupted_handoff']);
        $this->assertSame([],$this->sent);
    }

    public function test_revoked_role_and_changed_address_cancel_pending_delivery(): void
    {
        $u=$this->user(Peranan::Superadmin);
        $v=$this->user(Peranan::Superadmin);
        $this->event();
        $this->ready=false;
        $this->runAlerts();
        $u->penugasanPeranan()->update(['peranan'=>Peranan::PemantauBidaan->value]);
        $v->forceFill(['email'=>'changed@example.test'])->save();
        $this->ready=true;
        $this->travel(1)->minutes();
        $this->runAlerts();
        $this->assertSame(2,$this->deliveries()->where('status','cancelled')->count());
        $this->assertSame([],$this->sent);
    }

    public function test_deactivation_notice_goes_only_to_verified_affected_user(): void
    {
        $admin=$this->user(Peranan::Superadmin);
        $target=$this->user(Peranan::PemantauBidaan);
        $this->actingAs($admin)->withSession(['abm_access_revision'=>$admin->access_revision,
            'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->put('/pentadbiran/pengguna/'.$target->id,[
            'name'=>$target->name,'email'=>$target->email,'is_active'=>'0','ptj_id'=>$target->ptj_id,
            'access_revision'=>$target->access_revision,'reason'=>'Synthetic deactivation',
            'roles'=>['pemantau_bidaan'=>['enabled'=>'1','rows'=>[['selected'=>'1']]]],
        ])->assertRedirect();
        $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'account_deactivated','target_id'=>$target->id]);
        $this->runAlerts();
        $this->assertCount(1,$this->sent);
        $this->assertSame($target->email,$this->sent[0][0]);
        $this->assertStringNotContainsString($admin->email,$this->sent[0][2]);
        $this->assertStringNotContainsString('Synthetic deactivation',$this->sent[0][2]);
    }

    public function test_blocked_preflight_can_be_requeued_but_uncertain_cannot(): void
    {
        $this->user(Peranan::Superadmin);
        $this->event();
        $this->ready=false;
        $this->runAlerts();
        foreach ([1,5,15,30] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->runAlerts();
        }
        $row=$this->deliveries()->sole();
        $this->assertSame('blocked',$row->status);
        $this->assertSame(5,(int)$row->attempts);
        $this->assertSame([],$this->sent);
        $this->assertTrue(app(SecurityAlertDelivery::class)->retryBlocked($row->id));
        $this->ready=true;
        $this->runAlerts();
        $this->assertCount(1,$this->sent);
        $this->deliveries()->update(['status'=>'uncertain']);
        $this->assertFalse(app(SecurityAlertDelivery::class)->retryBlocked($row->id));
    }

    public function test_no_recipient_keeps_attention_event_and_does_not_replay_to_later_deputy(): void
    {
        $id=$this->event();
        $this->runAlerts();
        $this->assertDatabaseHas('peristiwa_keselamatan',['id'=>$id,'alert_plan_status'=>'no_recipient']);
        $this->user(Peranan::Superadmin);
        $this->runAlerts();
        $this->assertSame([],$this->sent);
        $this->assertDatabaseCount('security_alert_deliveries',0);
    }
}
