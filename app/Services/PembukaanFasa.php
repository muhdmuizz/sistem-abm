<?php

namespace App\Services;

use App\Models\AktivitiKewangan;
use App\Models\Fasa;
use App\Models\Ptj;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Opening-window eligibility only: callers still enforce role/central/financial-state rules. */
class PembukaanFasa
{
    /** One annual cycle for the shared header, not a new selector or edit permission.
     * Ambiguous legacy opening state is not silently resolved to an arbitrary year.
     */
    public function labelKitaranAktif(): string
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();
        $years = Fasa::where('dibuka', true)
            ->where('tarikh_mula', '<=', $today)->where('tarikh_tamat', '>=', $today)
            ->whereHas('skop')->distinct()->limit(2)->pluck('tahun_kitaran');
        return $years->count() === 1 ? 'Kitaran ABM '.$years->first()
            : ($years->isEmpty() ? 'Tiada Kitaran Aktif' : 'Semak Kitaran ABM');
    }

    public function kitaranAktif(int $cycleId): bool
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();

        return Fasa::where('kitaran_id', $cycleId)->where('dibuka', true)
            ->where('tarikh_mula', '<=', $today)->where('tarikh_tamat', '>=', $today)
            ->whereHas('skop')->exists();
    }

    public function dibenarkan(int $cycleId, int $ptjId, int $activityId, ?CarbonImmutable $when = null): bool
    {
        if (! Ptj::whereKey($ptjId)->exists() || ! AktivitiKewangan::whereKey($activityId)->exists()) { return false; }
        return $this->withinWindow($cycleId, $ptjId, $activityId, $when)->where('dibuka', true)->exists();
    }

    /** @return Collection<int, Fasa> */
    public function applicableWindows(int $cycleId, int $ptjId, int $activityId): Collection
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $current = $this->withinWindow($cycleId, $ptjId, $activityId, $today)
            ->orderByDesc('dibuka')->orderByDesc('tarikh_mula')->orderByDesc('id')->get();
        if ($current->isNotEmpty()) {
            return $current;
        }

        $scoped = $this->scopedWindows($cycleId, $ptjId, $activityId);
        $next = (clone $scoped)->where('tarikh_mula', '>', $today->toDateString())
            ->orderBy('tarikh_mula')->orderBy('id')->first();
        $nearest = $next ?? $scoped->orderByDesc('tarikh_tamat')->orderByDesc('id')->first();

        return new Collection($nearest ? [$nearest] : []);
    }

    private function withinWindow(int $cycleId, int $ptjId, int $activityId, ?CarbonImmutable $when = null): Builder
    {
        $date = ($when ?? CarbonImmutable::now('Asia/Kuala_Lumpur'))->setTimezone('Asia/Kuala_Lumpur')->toDateString();
        return $this->scopedWindows($cycleId, $ptjId, $activityId)
            ->where('tarikh_mula', '<=', $date)->where('tarikh_tamat', '>=', $date);
    }

    private function scopedWindows(int $cycleId, int $ptjId, int $activityId): Builder
    {
        return Fasa::where('kitaran_id', $cycleId)
            ->whereHas('skop', fn ($q) => $q
                ->where(fn ($p) => $p->whereNull('ptj_id')->orWhere('ptj_id', $ptjId))
                ->where(fn ($a) => $a->whereNull('aktiviti_kewangan_id')->orWhere('aktiviti_kewangan_id', $activityId)));
    }
}
