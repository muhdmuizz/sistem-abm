<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\Kitaran;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Canonical append-only rates; cycle tables are immutable application projections. */
final class RujukanKadarGlobal
{
    public const TABLE = 'rujukan_kadar_global';
    public const VIRTUAL_CYCLE = 0;

    public static function context(): Kitaran
    {
        return (new Kitaran)->forceFill(['id' => self::VIRTUAL_CYCLE, 'tahun' => 0]);
    }

    /** Must follow actor lock and precede any cycle row lock. */
    public function lock(): void
    {
        DB::select('select pg_advisory_xact_lock(41620101, 8010)');
    }

    public function latest(?string $family = null): array
    {
        return DB::table(self::TABLE)->when($family !== null, fn ($q) => $q->where('keluarga', $family))
            ->selectRaw('distinct on (keluarga, padanan) *')->orderBy('keluarga')->orderBy('padanan')
            ->orderByDesc('id')->get()->sortBy('id')->values()->all();
    }

    public function familyRows(string $family): \Illuminate\Support\Collection
    {
        return collect($this->latest($family))->keyBy('padanan');
    }

    public function participatingCycles(): array
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();

        // Open current phases and explicitly opened upcoming phases have opted in.
        // The latter must be prepared before the window starts automatically.
        return Kitaran::whereHas('fasa', fn ($q) => $q->where('dibuka', true)
            ->where('tarikh_tamat', '>=', $today)->whereHas('skop'))
            ->orderBy('id')->get()->all();
    }

    public function futureEmptyCycles(): array
    {
        return Kitaran::whereDoesntHave('bidaan')->whereDoesntHave('fasa', fn ($q) => $q->where('pernah_dibuka', true))
            ->orderBy('id')->get()->all();
    }

    public function table(string $family): string
    {
        return match ($family) {
            'travel' => 'penerbitan_kadar_os21000',
            'umum' => RujukanKadarUmum::TABLE,
            default => RujukanKadarBerkongsi::TABLE,
        };
    }

    public function projected(int $cycle, string $family, string $key): ?object
    {
        return DB::table($this->table($family))->where('kitaran_id', $cycle)->where('padanan', $key)
            ->when(!in_array($family, ['travel', 'umum'], true), fn ($q) => $q->where('keluarga', $family))
            ->orderByDesc('id')->first();
    }

    public function pendingForCycle(int $cycle): array
    {
        $year = Kitaran::whereKey($cycle)->value('tahun');
        return array_values(array_filter($this->latest(), function ($version) use ($cycle, $year) {
            $prior = $this->projected($cycle, $version->keluarga, $version->padanan);
            // Legacy approved 2027/2028 fuel planning already uses these exact source values.
            $origin = $version->asal ? json_decode($version->asal, true, flags: JSON_THROW_ON_ERROR) : [];
            if ($prior === null && $version->keluarga === 'raw' && ($origin['approved_budget'] ?? null) === 2028
                && in_array((int) $year, [2027, 2028], true)) { return false; }
            return $prior === null || $prior->kadar !== $version->kadar || ($prior->label ?? null) !== $version->label;
        }));
    }

    /** Only empty cycles may inherit directly; populated cycles require a preview. */
    public function inheritEmpty(Kitaran $cycle): array
    {
        abort_if($cycle->bidaan()->exists(), 409, 'Kitaran dengan bidaan mesti melalui Semak Impak.');
        $ids = [];
        foreach ($this->pendingForCycle($cycle->id) as $version) {
            $data = ['kitaran_id' => $cycle->id, 'padanan' => $version->padanan, 'kadar' => $version->kadar,
                'global_rate_id' => $version->id, 'diterbitkan_pada' => now()];
            if ($version->keluarga === 'travel') { $data['kemas_kini_bidaan'] = true; }
            elseif ($version->keluarga === 'umum') { $data['label'] = $version->label; }
            else { $data['keluarga'] = $version->keluarga; }
            DB::table($this->table($version->keluarga))->insert($data);
            $ids[] = $version->id;
        }
        return $ids;
    }
}
