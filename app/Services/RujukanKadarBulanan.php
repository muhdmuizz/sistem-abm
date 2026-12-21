<?php

namespace App\Services;

use App\Models\RujukanOs;
use Illuminate\Support\Facades\DB;

final class RujukanKadarBulanan
{
    public const TABLE = 'penerbitan_kadar_bulanan';
    public const TITLES = [
        'mystep' => ['MySTEP', 'MySTEP - Guru Ganti', 'MySTEP - Pembantu Pengurusan Murid (PPM) Ganti'],
        'taska' => ['Subsidi Yuran TASKA'],
    ];
    public const CODES = ['mystep' => '29000', 'taska' => '42000'];

    public static function family(RujukanOs $os): ?string
    {
        return $os->dikecualikan ? null : self::identify($os->kod_objek, $os->butiran_perbelanjaan);
    }

    public static function identify(string $code, string $title): ?string
    {
        foreach (self::TITLES as $family => $titles) {
            if ($code === self::CODES[$family] && in_array($title, $titles, true)) {
                return $family;
            }
        }

        return null;
    }

    public static function heading(string $family): string
    {
        return $family === 'mystep' ? 'OS29000 MySTEP' : 'OS42000 Subsidi Yuran TASKA';
    }

    public function definition(string $family, int $year, array $overrides = []): DefinisiAnggaran
    {
        return match ($family) {
            'mystep' => new DefinisiMystep($year, $overrides),
            'taska' => new DefinisiTaska($overrides),
        };
    }

    public function forCycle(string $family, int $year, int $cycleId): DefinisiAnggaran
    {
        return $this->definition($family, $year, $this->overrides($family, $cycleId));
    }

    public function overrides(string $family, int $cycleId): array
    {
        return DB::table(self::TABLE)->where('keluarga', $family)->where('kitaran_id', $cycleId)
            ->selectRaw('distinct on (padanan) padanan, kadar')->orderBy('padanan')->orderByDesc('id')
            ->pluck('kadar', 'padanan')->all();
    }

    public function rows(string $family, ?int $cycleId): array
    {
        $base = $this->definition($family, 0)->references();
        $effective = $cycleId === null ? [] : $this->overrides($family, $cycleId);
        $rows = [];
        foreach ($base as $key => $row) {
            $rows[hash('sha256', $key)] = [
                'key' => hash('sha256', $key), 'sourceKey' => $key,
                'label' => $family === 'taska' ? 'Subsidi Yuran TASKA' : $key,
                'category' => $family === 'taska' ? 'Subsidi' : 'Taraf Akademik',
                'grade' => null, 'amount' => $effective[$key] ?? $row['kadar'],
                'unit' => $family === 'taska' ? 'sebulan / anak' : 'sebulan / orang',
            ];
        }

        return $rows;
    }

    public static function sourceKey(string $family, object $source): ?string
    {
        return match ($family) {
            'mystep' => in_array($source->definition ?? null, [DefinisiMystep::VERSION, DefinisiMystep::LEGACY_VERSION], true)
                ? ($source->kategori2 ?? null) : null,
            'taska' => ($source->definition ?? null) === DefinisiTaska::VERSION ? 'TASKA' : null,
        };
    }
}
