<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\Bidaan;
use App\Models\PemetaanOs;
use App\Models\RujukanOs;
use App\Models\User;
use App\Models\TempatBertugas;
use Illuminate\Support\Collection;

/** Read-only reference visibility, never a grant to manage references or financial records. */
final class SkopRujukan
{
    public function __construct(private SkopAnalisis $analysis, private RuangBidaPeruntukan $workspace) {}

    public function canView(User $actor): bool
    {
        return $this->analysis->canUse($actor);
    }

    public function canManage(User $actor): bool
    {
        return $this->canView($actor) && $this->workspace->admin($actor);
    }

    public function links(User $actor): array
    {
        if (!$this->canView($actor)) return [];
        $items = config('abm-navigation.rujukan');
        if (!$this->canManage($actor)) unset($items['perbelanjaan-sejarah']);
        return $items;
    }

    /** Authorised activity/OS mappings only; do not use unscoped mapping counts. */
    public function mappings(User $actor): Collection
    {
        abort_unless($this->canView($actor), 403);
        $mappings = PemetaanOs::untukPelaksanaan()->with(['aktivitiKewangan', 'kodAktiviti', 'rujukanOs'])->get();
        if ($this->canManage($actor)) return $mappings;
        $pairs = $this->analysis->pairs($actor, null);
        // PTJ analysis deliberately excludes workplace-only grants. Add only their
        // permitted catalogue, never a PTJ-wide financial reporting grant.
        foreach ($actor->penugasanPeranan()->get() as $assignment) {
            if ($assignment->peranan !== Peranan::PenyediaAnggaran || $assignment->tempat_bertugas_id === null
                || $assignment->tempat_bertugas_id !== $actor->tempat_bertugas_id
                || !$this->workspace->canView($actor, $assignment->ptj_id, $assignment->aktiviti_kewangan_id)) continue;
            $key = $assignment->aktiviti_kewangan_id.':'.$assignment->ptj_id;
            if (($pairs[$key]['work'] ?? false)) continue;
            $bid = new Bidaan;
            $bid->forceFill(['ptj_id' => $assignment->ptj_id, 'aktiviti_kewangan_id' => $assignment->aktiviti_kewangan_id]);
            $refs = $this->workspace->catalogue($actor, $bid)->pluck('id')->all();
            $activity = $bid->aktivitiKewangan;
            $ptj = $bid->ptj;
            $pairs[$key] = ['activity' => $activity, 'ptj' => $ptj, 'work' => true,
                'review' => $pairs[$key]['review'] ?? false, 'refs' => $refs,
                'ipg_only' => TempatBertugas::whereKey($assignment->tempat_bertugas_id)->where('jenis','ipg')->exists()];
        }

        return $mappings->flatMap(function ($mapping) use ($pairs, $actor) {
            $activity = $mapping->aktivitiKewangan;
            if ($activity->nyahaktif_pada !== null || !$activity->penggunaDalamSkop($actor)) return [];
            // 010802 must never leak via an ordinary PPN mapping, even if stale source rows exist.
            if ($mapping->kodAktiviti?->kod_aktiviti === RujukanPusatKokurikulum::CODE && !$activity->skopTerhad()) return [];
            $visible = [];
            foreach ($pairs as $pair) {
                $logical = $pair['activity'];
                if ($logical->idPemetaan() !== $activity->id || $logical->nyahaktif_pada !== null
                    || !$logical->penggunaDalamSkop($actor) || !$logical->membenarkanPtj($pair['ptj']->id)) continue;
                if ($activity->skopTerhad() && !in_array($mapping->rujukanOs->kod_objek, RujukanPusatKokurikulum::OBJECTS, true)) continue;
                if (($pair['ptj']->kategori === 'IPG' || (($pair['ipg_only'] ?? false) && !$pair['review'])) && (!RujukanIpg::isEarly($activity)
                    || $mapping->kodAktiviti?->kod_aktiviti !== RujukanIpg::ACTIVITY_CODE
                    || !in_array($mapping->rujukanOs->kod_objek, RujukanIpg::OBJECTS, true))) continue;
                if ($pair['review'] || ($pair['work'] && in_array($mapping->rujukan_os_id, $pair['refs']))) {
                    $projection = clone $mapping; // Read-only logical attribution; canonical mapping ID is unchanged.
                    $projection->aktiviti_kewangan_id = $logical->id;
                    $projection->setRelation('aktivitiKewangan', $logical);
                    $visible[$logical->id] = $projection;
                }
            }
            return array_values($visible);
        })->values();
    }

    public function authoriseOs(User $actor, RujukanOs $os): void
    {
        abort_unless($this->canManage($actor) || $this->mappings($actor)->contains('rujukan_os_id', $os->id), 403);
    }

    public function canViewPersonnel(User $actor): bool
    {
        return $this->canManage($actor) || $this->mappings($actor)->contains(
            fn ($m) => in_array(RujukanKadarBerkongsi::family($m->rujukanOs), ['personnel', 'benefit'], true));
    }
}
