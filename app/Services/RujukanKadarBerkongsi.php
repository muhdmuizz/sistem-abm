<?php

namespace App\Services;

use App\Models\RujukanOs;
use Illuminate\Support\Facades\DB;

final class RujukanKadarBerkongsi
{
    public const TABLE = 'penerbitan_kadar_berkongsi';
    public const TITLES = [
        'mystep' => ['MySTEP', 'MySTEP - Guru Ganti', 'MySTEP - Pembantu Pengurusan Murid (PPM) Ganti'],
        'taska' => ['Subsidi Yuran TASKA'],
        'raw' => [DefinisiBahanMentah::GENERAL],
        'office' => ['Bekalan Alat Pejabat'],
        'maintenance' => ['Penyelenggaraan dan Pembaikan Kecil Yang Dibeli'],
        'transport' => [DefinisiPengangkutan::LABEL],
        'benefit' => [DefinisiFaedah::LABEL],
        'personnel' => ['Gaji dan Upahan'],
        'allowance' => ['Elaun/ Imbuhan Tetap'],
        'food' => ['Bahan-bahan Makanan dan Minuman'],
        'uniform' => ['Pakaian Seragam'],
    ];
    public const CODES = ['mystep' => '29000', 'taska' => '42000', 'raw' => '26000', 'office' => '27000', 'maintenance' => '28000', 'transport' => '22000', 'benefit' => '15000', 'personnel' => '11000', 'allowance' => '12000', 'food' => '25000', 'uniform' => '27000'];

    public static function family(RujukanOs $os): ?string
    {
        if ($os->dikecualikan) {
            return null;
        }
        // OS14000 consumes the same median reference, not a second rate table.
        if ($os->kod_objek === '14000' && $os->butiran_perbelanjaan === 'Bayaran Lebih Masa') {
            return 'personnel';
        }

        return self::identify($os->kod_objek, $os->butiran_perbelanjaan);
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
        return match ($family) {
            'mystep' => 'OS29000 MySTEP',
            'taska' => 'OS42000 Subsidi Yuran TASKA',
            'raw' => 'OS26000 Bekalan Bahan Mentah',
            'office' => 'OS27000 Bekalan Alat Pejabat',
            'maintenance' => 'OS28000 Penyelenggaraan',
            'transport' => 'OS22000',
            'benefit' => 'OS15000 Faedah',
            'personnel' => 'Jawatan, Gred, Gaji dan KGT',
            'allowance' => 'OS12000 Elaun/ Imbuhan Tetap',
            'food' => 'OS25000 Bahan Makanan dan Minuman',
            'uniform' => 'OS27000 Pakaian Seragam',
        };
    }

    public function definition(
        string $family, int $year, array $overrides = [], ?int $ptj = null,
        array $branches = ['Bukan Pukal', 'Pukal'], bool $includeProposals = false, array $personnelRates = [],
    ): DefinisiAnggaran {
        return match ($family) {
            'mystep' => new DefinisiMystep($year, $overrides),
            'taska' => new DefinisiTaska($overrides),
            'raw' => new DefinisiBahanMentah($year, $branches, $ptj, $overrides, $includeProposals),
            'office' => new DefinisiAlatPejabat($ptj, $overrides, $includeProposals),
            'maintenance' => new DefinisiPenyelenggaraan($overrides),
            'transport' => new DefinisiPengangkutan($overrides),
            'benefit' => new DefinisiFaedah($overrides, $personnelRates),
            'food' => new DefinisiMakananMinuman($overrides),
            'uniform' => new DefinisiPakaianSeragam($overrides),
        };
    }

    public function forCycle(
        string $family, int $year, ?int $cycleId, ?int $ptj = null, array $branches = ['Bukan Pukal', 'Pukal'],
    ): DefinisiAnggaran {
        // An unsaved bidding context has only the source baseline, never another Kitaran's rates.
        $overrides = $cycleId === null ? [] : $this->overrides($family, $cycleId);

        $personnel = $family === 'benefit' && $cycleId !== null ? $this->overrides('personnel', $cycleId) : [];

        return $this->definition($family, $year, $overrides, $ptj, $branches, true, $personnel);
    }

    public function overrides(string $family, int $cycleId): array
    {
        if ($cycleId === RujukanKadarGlobal::VIRTUAL_CYCLE) {
            return app(RujukanKadarGlobal::class)->familyRows($family)->pluck('kadar', 'padanan')->all();
        }

        return DB::table(self::TABLE)->where('keluarga', $family)->where('kitaran_id', $cycleId)
            ->selectRaw('distinct on (padanan) padanan, kadar')->orderBy('padanan')->orderByDesc('id')
            ->pluck('kadar', 'padanan')->all();
    }

    public function rows(string $family, ?int $cycleId, int $year = 0): array
    {
        if ($family === 'allowance') {
            return (new KiraElaunGaji($cycleId === null ? [] : $this->overrides($family, $cycleId)))->managedRows(true);
        }
        if ($family === 'personnel') {
            return app(RujukanJawatan::class)->administrativeRates($cycleId === null ? [] : $this->overrides($family, $cycleId), $cycleId === null);
        }
        if ($family === 'benefit') {
            $effective = $cycleId === null ? [] : $this->overrides($family, $cycleId);
            $levels=app(RujukanJawatan::class)->sourceLevels();
            $rows = [];
            foreach ((new DefinisiFaedah)->effectiveFixedRows(true) as [$path, $benefit, $detail, $amount]) {
                $key = self::pathKey(...$path);
                $token = hash('sha256', $key);
                $rows[$token] = [
                    'key' => $token, 'sourceKey' => $key,
                    'label' => $benefit.' / '.$detail, 'category' => $benefit,
                    'grade' => null, 'amount' => $effective[$key] ?? $amount, 'unit' => '',
                    'mapped'=>$path[0]==='hpa'||in_array($path[2],$levels,true),
                ];
            }

            return $rows;
        }
        if ($family === 'transport') {
            $effective = $cycleId === null ? [] : $this->overrides($family, $cycleId);
            $levels=app(RujukanJawatan::class)->sourceLevels();
            $rows = [];
            foreach ((new DefinisiPengangkutan)->effectiveFixedRows(true) as [$location, $status, $grade, $claim, $amount]) {
                $key = self::pathKey($location, $status, $grade, $claim);
                $token = hash('sha256', $key);
                $rows[$token] = [
                    'key' => $token, 'sourceKey' => $key,
                    'label' => $claim.' / '.$location.' / '.$status.' / Gred '.$grade,
                    'category' => $status, 'grade' => null, 'mapped'=>in_array($grade,$levels,true),
                    'amount' => $effective[$key] ?? $amount, 'unit' => '',
                ];
            }

            return $rows;
        }
        $effective = $cycleId === null ? [] : $this->overrides($family, $cycleId);
        $base = $this->definition($family, $year, $family === 'raw' ? $effective : [])->references();
        $rows = [];
        foreach ($this->fixedLeaves($base) as [$path, $row]) {
            $key = count($path) === 1 ? $path[0] : self::pathKey(...$path);
            $token = hash('sha256', $key);
            $rows[$token] = [
                'key' => $token, 'sourceKey' => $key,
                'label' => $family === 'taska' ? 'Subsidi Yuran TASKA' : implode(' / ', array_filter($path, fn ($s) => $s !== '')),
                'category' => $family === 'mystep' ? 'Taraf Akademik' : $path[0],
                'grade' => null, 'amount' => $effective[$key] ?? $row['kadar'],
                'unit' => match ($family) {
                    'taska' => 'sebulan / anak',
                    'mystep' => 'sebulan / orang',
                    'raw', 'food' => '/ '.$row['unit'],
                    'uniform' => '/ Pasang',
                    'office', 'maintenance' => '',
                },
            ];
        }

        return $rows;
    }

    private function fixedLeaves(array $tree, array $prefix = []): iterable
    {
        foreach ($tree as $key => $value) {
            $path = [...$prefix, (string) $key];
            if (array_key_exists('kadar', $value)) {
                // A manual blank or an unmapped fuel rate is not a managed reference.
                if (is_string($value['kadar']) && ($value['mode'] ?? null) !== 'USER_INPUT_KADAR') {
                    yield [$path, $value];
                }
            } else {
                yield from $this->fixedLeaves($value, $path);
            }
        }
    }

    public static function pathKey(string ...$path): string
    {
        return hash('sha256', json_encode($path, JSON_THROW_ON_ERROR));
    }

    public static function sourceKey(string $family, object $source): ?string
    {
        $version = $source->definition ?? null;
        $a = $source->kategori1 ?? null;
        $b = $source->kategori2 ?? null;
        $c = $source->kategori3 ?? null;

        return match ($family) {
            'mystep' => in_array($version, [DefinisiMystep::VERSION, DefinisiMystep::LEGACY_VERSION], true) && is_string($b) ? $b : null,
            'taska' => $version === DefinisiTaska::VERSION ? 'TASKA' : null,
            'raw' => $version === DefinisiBahanMentah::VERSION && is_string($a) && is_string($b) && is_string($c) ? self::pathKey($a, $b, $c) : null,
            'office' => $version === DefinisiAlatPejabat::VERSION && is_string($a) && is_string($b) ? self::pathKey($a, $b) : null,
            'personnel', 'allowance' => null,
            'food' => $version === DefinisiAnggaran::VERSION && is_string($a) ? $a : null,
            'uniform' => in_array($version, [DefinisiPakaianSeragam::VERSION, 'os27000.pakaian-seragam.v2'], true) && is_string($a) && is_string($source->jawatan ?? null) ? self::pathKey($a, $source->jawatan) : null,
            'benefit' => $version !== DefinisiFaedah::VERSION || !is_string($a) ? null
                : ($a === DefinisiFaedah::HPA && is_string($b) ? self::pathKey('hpa', $a, $b)
                    : (is_string($source->gred ?? null) && RujukanJawatan::sourceGrade($source->gred) !== null
                        ? self::pathKey('grade', $a, RujukanJawatan::sourceGrade($source->gred)) : null)),
            'transport' => $version === DefinisiPengangkutan::VERSION && $a === DefinisiPengangkutan::TRANSFER
                && is_string($b) && is_string($c) && is_string($source->lokasi ?? null)
                && is_string($source->gred ?? null) && RujukanJawatan::sourceGrade($source->gred) !== null
                ? self::pathKey($source->lokasi, $b, RujukanJawatan::sourceGrade($source->gred), $c) : null,
            'maintenance' => $version === DefinisiPenyelenggaraan::VERSION && is_string($a) && ($b === null || is_string($b))
                ? self::pathKey($a, $b ?? '') : null,
        };
    }
}
