<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\Kitaran;
use App\Models\RujukanOs;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Internal guard only: use inside an audited business transaction, not as a write API. */
class KawalanPenyediaanKewangan
{
    public function __construct(
        private SkopPeranan $roles,
        private AksesPeruntukan $permissions,
        private PembukaanFasa $phases,
    ) {}

    private function transaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Financial guard requires an active transaction.');
        }
    }

    public function actor(): User
    {
        $this->transaction();
        $actor = User::with('ptj')->whereKey(Auth::id())->lockForUpdate()->first();
        $authenticated = session('abm_authenticated_at');
        $active = session('abm_last_activity');
        $now = now()->timestamp;
        $profile = request()->attributes->get(UjiPeranan::PROFILE);
        $sandboxProfile = $actor && $profile?->id === $actor->id && UjiPeranan::isSynthetic($actor);
        abort_unless($actor && $actor->is_active && $actor->ptj !== null &&
            ($sandboxProfile || trim($actor->google_subject ?? '') !== '') &&
            session('abm_access_revision') === $actor->access_revision &&
            is_int($authenticated) && is_int($active) &&
            $authenticated <= $active && $active <= $now &&
            $now - $authenticated < 28800 && $now - $active < 1800, 403);
        $actor->setRelation('penugasanPeranan', $actor->penugasanPeranan()->lockForUpdate()->get());
        return $actor;
    }

    public function prepareLocks(int $cycleId): Kitaran
    {
        $this->transaction();
        // Same key as central-permission administration: do not authorise against an interleaved edit.
        DB::select('select pg_advisory_xact_lock(41620101, 8010)');
        // Phase administration locks this parent too; creation is serialised without a per-phase identity.
        return Kitaran::whereKey($cycleId)->lockForUpdate()->firstOrFail();
    }

    public function authorise(User $actor, Peranan $role, int $cycle, int $ptj, int $activity, ?int $os, ?string $reason, ?int $workplaceId = null, bool $lifecycle = false, bool $wholeActivity = false): array
    {
        $this->transaction();
        $scope = \App\Models\AktivitiKewangan::findOrFail($activity);
        $owner = \App\Models\Ptj::untukBidaan()->findOrFail($ptj);
        abort_unless(RujukanIpg::allowsActivity($owner, $scope) && ($os === null || RujukanIpg::allowsOs($owner, $scope, $os)), 403);
        abort_unless($scope->membenarkanPtj($ptj) && $scope->membenarkanTempat($workplaceId), 403);
        $admin = $actor->penugasanPeranan->contains('peranan', Peranan::Superadmin);
        $scopeWorkplace = $workplaceId ?? ($admin ? null : $actor->tempat_bertugas_id);
        abort_unless($this->roles->meliputi($actor->id, $role, $ptj, $activity, $scopeWorkplace), 403);
        $permissionPlace = $role === Peranan::PenyediaAnggaran
            ? $this->permissions->tempatSkopPenyedia($actor, $ptj, $activity) : null;
        // A whole-PTJ officer may prepare the campus payroll, but cannot put
        // non-payroll or non-Pendidikan Awal entries against the IPG workplace.
        $targetPlaceId = $workplaceId ?? $permissionPlace;
        $targetPlace = $targetPlaceId === null ? null : \App\Models\TempatBertugas::whereKey($targetPlaceId)->where('jenis','ipg')->first();
        abort_unless(RujukanIpg::allowsWorkplaceActivity($targetPlace, $scope)
            && ($os === null || RujukanIpg::allowsWorkplaceOs($targetPlace, $scope, $os)), 403);
        $central = $os === null
            ? $this->permissions->bolehAksesAktiviti($ptj, $activity, $permissionPlace)
            : $this->permissions->bolehAksesOs($ptj, $activity, $os, $permissionPlace);
        $open = $this->phases->dibenarkan($cycle, $ptj, $activity);
        abort_unless($admin || ($central && $open), 403);
        $reason = trim($reason ?? '');
        $override = ['kebenaran_pusat' => ! $central, 'fasa' => ! $open];
        // Only the approved activation/deactivation workflow adds an ordinary-role override.
        $roleOverride = $lifecycle && $admin && ! $this->roles->meliputi(
            $actor->id, $role, $ptj, $activity, $wholeActivity ? null : ($workplaceId ?? $actor->tempat_bertugas_id), false,
        );
        if ($lifecycle) { $override['peranan'] = $roleOverride; }
        if (strlen($reason) > 4000 || mb_strlen($reason) > 1000 || ($admin && (! $central || ! $open || $roleOverride) && $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Alasan sah diperlukan bagi pintasan Superadmin (maksimum 1000 aksara).']);
        }
        return ['override' => $override, 'reason' => $reason];
    }

    public function current(Bidaan $bid, int $revision, array $allowed = [StatusBidaan::DalamPenyediaan]): void
    {
        $this->transaction();
        abort_unless($revision >= 0, 422);
        abort_unless($bid->semakan === $revision, 409, 'Bidaan telah berubah. Muat semula sebelum meneruskan.');
        abort_unless(in_array($bid->status, $allowed, true), 409,
            'Tindakan tidak tersedia untuk status Bidaan semasa.');
    }

    public function catalogue(Bidaan $bid, int $osId): RujukanOs
    {
        $this->transaction();
        return RujukanOs::untukPelaksanaan()->whereKey($osId)
            ->whereHas('pemetaan', fn ($q) => $q->where('aktiviti_kewangan_id', $bid->aktivitiKewangan->idPemetaan()))
            ->when($bid->aktivitiKewangan->skopTerhad(), fn ($q) => $q->whereIn('kod_objek', RujukanPusatKokurikulum::OBJECTS))
            ->when($bid->ptj->kategori === 'IPG', fn ($q) => RujukanIpg::filterCatalogue($q, $bid->aktivitiKewangan))
            ->sharedLock()->firstOrFail();
    }
}
