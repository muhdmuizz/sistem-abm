<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\PenugasanPeranan;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use App\Models\User;

/** Role-scope eligibility only; callers must also enforce permissions and workflow state. */
class SkopPeranan
{
    public function meliputi(int $userId, Peranan $role, int $ptjId, int $activityId, ?int $workplaceId = null, bool $allowSuperadmin = true): bool
    {
        $user = User::with('ptj')->find($userId);
        $activity = AktivitiKewangan::find($activityId);
        $ptj = Ptj::untukBidaan()->find($ptjId);
        if ($user === null || ! $user->is_active || $user->ptj === null ||
            ! $ptj || !$activity || !$activity->membenarkanPtj($ptjId) || !RujukanIpg::allowsActivity($ptj, $activity)
            || ($role === Peranan::PenyediaAnggaran && !$activity->membenarkanTempat($workplaceId))) {
            return false;
        }
        if ($workplaceId !== null && ! TempatBertugas::whereKey($workplaceId)->where('ptj_id', $ptjId)->exists()) {
            return false;
        }
        // Reload actual actor and assignments each time; never impersonate another user.
        if ($allowSuperadmin && PenugasanPeranan::where('user_id', $userId)->where('peranan', Peranan::Superadmin->value)->exists()) {
            return true;
        }
        if ($role === Peranan::PenyediaAnggaran) {
            $ipgPlaces = TempatBertugas::whereIn('id', array_filter([$user->tempat_bertugas_id,$workplaceId]))
                ->where('jenis','ipg')->pluck('id');
            if (($ipgPlaces->contains($workplaceId) && !RujukanIpg::isEarly($activity))
                || ($ipgPlaces->contains($user->tempat_bertugas_id)
                    && ($workplaceId !== $user->tempat_bertugas_id || !RujukanIpg::isEarly($activity)))) return false;
        }
        if ($role === Peranan::KetuaBidaan && $user->ptj->kategori !== 'JPNT') {
            return false;
        }
        if (!$activity->penggunaDalamSkop($user)) {
            return false;
        }
        foreach (PenugasanPeranan::where('user_id', $userId)->where('peranan', $role->value)->get() as $assignment) {
            // Wildcard monitoring and general PPN roles never inherit the restricted scope.
            if ($activity->skopTerhad() && $assignment->aktiviti_kewangan_id !== $activityId) continue;
            $matches = match ($role) {
                Peranan::Superadmin => false,
                Peranan::KetuaBidaan, Peranan::PenyeliaBidaan => $assignment->aktiviti_kewangan_id === $activityId,
                Peranan::PenyediaBidaan => $assignment->ptj_id === $ptjId && $assignment->aktiviti_kewangan_id === $activityId,
                Peranan::PenolongPenyediaBidaan => $user->ptj_id === $ptjId && $assignment->ptj_id === $ptjId && $assignment->aktiviti_kewangan_id === $activityId,
                Peranan::PenyediaAnggaran => $assignment->ptj_id === $ptjId && $assignment->aktiviti_kewangan_id === $activityId &&
                    ($assignment->tempat_bertugas_id === null ||
                        ($activity->skopTerhad() && $assignment->tempat_bertugas_id === $activity->tempat_bertugas_terhad_id) ||
                        ($workplaceId !== null && $assignment->tempat_bertugas_id === $workplaceId && $user->tempat_bertugas_id === $workplaceId)),
                Peranan::PemantauBidaan => ($assignment->ptj_id === null || $assignment->ptj_id === $ptjId) &&
                    ($assignment->aktiviti_kewangan_id === null || $assignment->aktiviti_kewangan_id === $activityId),
            };
            if ($matches) {
                return true;
            }
        }

        return false;
    }
}
