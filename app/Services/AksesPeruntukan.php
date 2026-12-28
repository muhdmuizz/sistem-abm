<?php

namespace App\Services;

use App\Models\AktivitiKewangan;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\TetapanAksesPtj;
use App\Models\TetapanAksesTempatBertugas;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Enums\Peranan;

/** Resolves PTJ configuration only; never substitutes for user/role authorisation. */
class AksesPeruntukan
{
    /** Null means unconfigured, distinct from an explicit false setting. */
    public function tetapanAktiviti(int $ptjId, int $aktivitiId): ?bool
    {
        $activity = AktivitiKewangan::find($aktivitiId);
        if ($activity && (!$activity->membenarkanPtj($ptjId) || !RujukanIpg::allowsActivity(Ptj::find($ptjId), $activity))) return false;
        return $this->resolve($ptjId, $aktivitiId, null);
    }

    /** Returns the stored effective OS setting even if the parent activity is disabled. */
    public function tetapanOs(int $ptjId, int $aktivitiId, int $osId): ?bool
    {
        $activity = AktivitiKewangan::find($aktivitiId);
        if ($activity && (!$activity->membenarkanPtj($ptjId) || !RujukanIpg::allowsActivity(Ptj::find($ptjId), $activity))) return false;
        return $this->resolve($ptjId, $aktivitiId, $osId);
    }

    public function bolehAksesAktiviti(int $ptjId, int $aktivitiId, ?int $tempatId = null): bool
    {
        return $this->tetapanAktiviti($ptjId, $aktivitiId) === true
            && ($tempatId === null || $this->tempatDalamSkop($ptjId, $aktivitiId, $tempatId)
                && $this->tetapanTempat($tempatId, $aktivitiId) !== false);
    }

    public function bolehAksesOs(int $ptjId, int $aktivitiId, int $osId, ?int $tempatId = null): bool
    {
        $activity = AktivitiKewangan::find($aktivitiId);
        if ($activity && (!RujukanIpg::allowsOs(Ptj::find($ptjId), $activity, $osId)
            || ($tempatId !== null && !RujukanIpg::allowsWorkplaceOs(TempatBertugas::find($tempatId), $activity, $osId)))) return false;
        if ($activity?->skopTerhad() && !\App\Models\RujukanOs::whereKey($osId)->whereIn('kod_objek',RujukanPusatKokurikulum::OBJECTS)->exists()) return false;
        if (! $this->bolehAksesAktiviti($ptjId, $aktivitiId, $tempatId) ||
            $this->tetapanOs($ptjId, $aktivitiId, $osId) !== true
            || ($tempatId !== null && $this->tetapanTempat($tempatId, $aktivitiId, $osId) === false)) {
            return false;
        }

        return PemetaanOs::untukPelaksanaan()
            ->where('aktiviti_kewangan_id', $activity?->idPemetaan() ?? $aktivitiId)
            ->where('rujukan_os_id', $osId)
            ->exists();
    }

    /** A workplace setting may only narrow the effective PTJ setting. */
    public function tetapanTempat(int $tempatId, int $aktivitiId, ?int $osId = null): ?bool
    {
        return TetapanAksesTempatBertugas::where('tempat_bertugas_id', $tempatId)
            ->where('aktiviti_kewangan_id', $aktivitiId)->where('rujukan_os_id', $osId)->first()?->dibenarkan;
    }

    private function tempatDalamSkop(int $ptjId, int $aktivitiId, int $tempatId): bool
    {
        $place = TempatBertugas::whereKey($tempatId)->where('ptj_id',$ptjId)->first();
        $activity = AktivitiKewangan::find($aktivitiId);
        return $place !== null && $activity !== null && $activity->membenarkanTempat($tempatId)
            && RujukanIpg::allowsWorkplaceActivity($place, $activity);
    }

    /** Null means an explicit PTJ-wide assignment (or an administrator).
     *  The caller must independently check role and workplace authority.
     *  A designated PTJ-wide preparer, e.g. payroll, is not a sector assignment.
     */
    public function tempatSkopPenyedia(User $actor, int $ptjId, int $aktivitiId): ?int
    {
        // The mutation guard supplies freshly locked assignments; avoid redundant
        // reads on each row of a draft. A presentation request uses its own actor.
        $assignments = $actor->relationLoaded('penugasanPeranan')
            ? $actor->penugasanPeranan : $actor->penugasanPeranan()->get();
        if ($assignments->contains('peranan', Peranan::Superadmin)
            || $assignments->contains(fn ($a) => $a->peranan === Peranan::PenyediaAnggaran
                && $a->ptj_id === $ptjId && $a->aktiviti_kewangan_id === $aktivitiId && $a->tempat_bertugas_id === null)) {
            return null;
        }
        return $actor->tempat_bertugas_id;
    }

    private function resolve(int $ptjId, int $aktivitiId, ?int $osId): ?bool
    {
        // Reload category and settings on each evaluation; do not cache old grants.
        $ptj = Ptj::untukBidaan()->find($ptjId);
        if ($ptj === null) {
            return null;
        }
        $settings = TetapanAksesPtj::where('aktiviti_kewangan_id', $aktivitiId)
            ->where('rujukan_os_id', $osId);
        $override = (clone $settings)->where('ptj_id', $ptjId)->first();
        if ($override !== null) {
            return $override->dibenarkan;
        }

        return $settings->where('kategori_ptj', $ptj->kategori)->first()?->dibenarkan;
    }
}
