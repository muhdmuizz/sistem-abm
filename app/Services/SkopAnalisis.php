<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Fasa;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TetapanAksesPtj;
use App\Models\User;

/** PTJ-level reporting boundary. No workplace-only grant authorises a PTJ total. */
final class SkopAnalisis
{
    public function canUse(User $actor): bool
    {
        return $actor->is_active && $actor->ptj_id !== null && $actor->penugasanPeranan()->exists();
    }

    /** Build the authorised intersection once, before any financial query. */
    public function pairs(User $actor, ?Fasa $phase): array
    {
        abort_unless($this->canUse($actor), 403);
        $assignments = $actor->penugasanPeranan()->get();
        $admin = $assignments->contains('peranan', Peranan::Superadmin);
        $isJpnt = $actor->ptj?->kategori === 'JPNT';
        $activities = AktivitiKewangan::orderBy('nama')->get();
        $ptjs = Ptj::orderBy('nama')->get();
        $objects = RujukanOs::orderBy('kod_objek')->orderBy('id')->get();
        $codes = $objects->pluck('kod_objek')->unique()->values()->all();
        $mapped = PemetaanOs::untukPelaksanaan()->get(['aktiviti_kewangan_id','rujukan_os_id'])->groupBy('aktiviti_kewangan_id');
        $byId = $objects->keyBy('id');
        $settings = [];
        if (!$admin) {
            foreach (TetapanAksesPtj::all() as $setting) {
                $key = $setting->aktiviti_kewangan_id.':'.($setting->rujukan_os_id ?? 0);
                $scope = $setting->ptj_id === null ? 'kategori:'.$setting->kategori_ptj : 'ptj:'.$setting->ptj_id;
                $settings[$key][$scope] = $setting->dibenarkan;
            }
        }
        $allowed = static fn ($ptj,$activity,$os=null) => ($settings[$activity.':'.($os ?? 0)]['ptj:'.$ptj->id]
            ?? $settings[$activity.':'.($os ?? 0)]['kategori:'.$ptj->kategori] ?? false) === true;
        $scopes = $phase?->skop()->get();
        $result = [];
        foreach ($activities as $activity) {
            foreach ($ptjs as $ptj) {
                if ($phase && !$scopes->contains(fn ($s) => ($s->ptj_id === null || $s->ptj_id === $ptj->id)
                    && ($s->aktiviti_kewangan_id === null || $s->aktiviti_kewangan_id === $activity->id))) continue;
                $review = $admin || $assignments->contains(fn ($a) => $a->aktiviti_kewangan_id === $activity->id
                    && ($a->peranan === Peranan::PenyeliaBidaan || ($isJpnt && $a->peranan === Peranan::KetuaBidaan)));
                $work = $admin || ($allowed($ptj,$activity->id) && $assignments->contains(fn ($a) => match ($a->peranan) {
                    Peranan::PenyediaBidaan => $a->ptj_id === $ptj->id && $a->aktiviti_kewangan_id === $activity->id,
                    Peranan::PenyediaAnggaran => $a->ptj_id === $ptj->id && $a->aktiviti_kewangan_id === $activity->id && $a->tempat_bertugas_id === null,
                    Peranan::PemantauBidaan => ($a->ptj_id === null || $a->ptj_id === $ptj->id)
                        && ($a->aktiviti_kewangan_id === null || $a->aktiviti_kewangan_id === $activity->id),
                    default => false,
                }));
                if (!$work && !$review) continue;
                $refs = $mapped->get($activity->id, collect())->pluck('rujukan_os_id')->unique()->values();
                $allowedRefs = $admin ? $objects->pluck('id')->all() : ($work ? $refs->filter(fn ($id) => $allowed($ptj,$activity->id,$id))->all() : []);
                // Historical records identify Kod Objek, not individual ABM OS variants. A
                // partial variant grant must not expose the entire historical object total.
                $wholeCodes = $admin ? $codes : $refs->groupBy(fn ($id) => $byId[$id]->kod_objek)
                    ->filter(fn ($ids) => $ids->every(fn ($id) => in_array($id,$allowedRefs,true)))->keys()->map(fn ($code) => (string)$code)->all();
                $historyCodes = $review ? $codes : $wholeCodes;
                $visibleCodes = $review ? $codes : array_values(array_unique(array_map(fn ($id) => $byId[$id]->kod_objek,$allowedRefs)));
                $result[$activity->id.':'.$ptj->id] = ['activity'=>$activity,'ptj'=>$ptj,'work'=>$work,'review'=>$review,
                    'refs'=>$allowedRefs,'codes'=>$visibleCodes,'history'=>$historyCodes,'wholeCodes'=>$wholeCodes];
            }
        }
        return $result;
    }
}