<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use RuntimeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Shared personnel references from Reference 07. */
class RujukanJawatan
{
    public function __construct(private bool $managed = false) {}

    private ?array $registry = null;

    public function registry(): array
    {
        return $this->registry ??= DB::table(UrusRujukanPersonel::TABLE)->orderBy('jawatan')->orderBy('id')->get()->all();
    }

    public function resetRegistry(): void { $this->registry = null; }

    public function activeGrades(): array
    {
        $rows = [];
        foreach ($this->registry() as $row) {
            if ($row->nyahaktif_pada === null) { $rows[$row->jawatan][] = $row->gred; }
        }
        return $rows;
    }

    public function labels(): array
    {
        $jobs = []; $grades = [];
        foreach ($this->registry() as $row) {
            $jobs[$row->jawatan] = $row->nama_jawatan;
            $grades[$row->jawatan][$row->gred] = $row->nama_gred;
        }
        return ['jobs' => $jobs, 'grades' => $grades];
    }

    public function validateSelection(mixed $job, mixed $grade, mixed $oldJob = null, mixed $oldGrade = null): void
    {
        if ($job === $oldJob && $grade === $oldGrade) { return; }
        if (($job !== null && !is_string($job)) || ($grade !== null && !is_string($grade))) {
            throw ValidationException::withMessages(['rekod' => 'Jawatan dan Gred tidak sah.']);
        }
        if ($job === null || $job === '') { return; }
        // Read current lifecycle status under the same lock as administrative changes. Retained identities remain valid.
        DB::select('select pg_advisory_xact_lock_shared(41620101, 8070)');
        $query = DB::table(UrusRujukanPersonel::TABLE)->where('jawatan', $job)->whereNull('nyahaktif_pada');
        if ($grade !== null && $grade !== '') { $query->where('gred', $grade); }
        if (!$query->exists()) {
            throw ValidationException::withMessages(['rekod' => 'Pilih Jawatan dan Gred aktif untuk penggunaan baharu.']);
        }
    }

    public function validatePayload(\stdClass $next, ?\stdClass $previous = null): void
    {
        if (!in_array($next->definition ?? null, [DefinisiLebihMasa::VERSION, DefinisiFaedah::VERSION, DefinisiPerubatan::VERSION,
            DefinisiPengangkutan::VERSION, DefinisiPerjalanan::VERSION, DefinisiPertukaran::VERSION, DefinisiUmum::VERSION,
            DefinisiUmumBerkumpulan::GROUP_VERSION, DefinisiPakaianSeragam::VERSION], true)) { return; }
        if (property_exists($next, 'jawatan')) {
            $this->validateSelection($next->jawatan ?? null, $next->gred ?? null, $previous?->jawatan ?? null, $previous?->gred ?? null);
        }
        if (is_array($next->komponen ?? null)) {
            $old = [];
            if (is_array($previous?->komponen ?? null)) {
                foreach ($previous->komponen as $component) { $old[$component->id] = $component; }
            } elseif ($previous && property_exists($previous, 'jawatan')) {
                $old['00000000-0000-4000-8000-000000000001'] = $previous;
            }
            foreach ($next->komponen as $component) {
                if (property_exists($component, 'jawatan')) {
                    $prior = $old[$component->id] ?? null;
                    $this->validateSelection($component->jawatan ?? null, $component->gred ?? null, $prior?->jawatan ?? null, $prior?->gred ?? null);
                }
            }
        }
    }

    public function validatePayroll(array $before, array $after): void
    {
        $oldJik = [];
        foreach ($before['jik'] ?? [] as $row) { $oldJik[strtolower($row[3])] = $row; }
        foreach ($after['jik'] as [$job, $posts, $filled, $id]) {
            $old = $oldJik[strtolower($id)] ?? null;
            if (!$old || $old[0] !== $job || (int)$posts > (int)$old[1]) {
                $this->validateSelection($job, null);
            }
        }
        $signature = static fn (array $row): string => json_encode([strtolower($row['jikId']), $row['position'], (bool)$row['vacant'], $row['fields'][2] ?? null], JSON_THROW_ON_ERROR);
        $retained = [];
        foreach ($before['wizard'] ?? [] as $row) {
            $key = $signature($row); $retained[$key] = ($retained[$key] ?? 0) + 1;
        }
        foreach ($after['wizard'] as $row) {
            $key = $signature($row);
            if (($retained[$key] ?? 0) > 0) { $retained[$key]--; continue; }
            $grade = $row['vacant'] ? app(KiraGajiAsas::class)->gred($row['position'], null, true) : ($row['fields'][2] ?? null);
            $this->validateSelection($row['position'], $grade);
        }
    }

    public function decorateColumns(array $columns): array
    {
        if (!array_intersect(['jawatan','gred'], array_column($columns, 'key'))) { return $columns; }
        $active = $this->activeGrades();
        $labels = $this->labels();
        foreach ($columns as &$column) {
            if ($column['key'] === 'jawatan') {
                $column['activeValues'] = array_keys($active);
                $column['optionLabels'] = $labels['jobs'];
            } elseif ($column['key'] === 'gred') {
                $column['activeValuesByParent'] = $active;
                $column['optionLabelsByParent'] = $labels['grades'];
            }
        }
        return $columns;
    }
    public static function sourceGrade(string $grade): ?string
    {
        return $grade !== 'VU7' && preg_match('/^[A-Z]+([1-9]|1[0-5])$/D', $grade, $matches) ? $matches[1] : null;
    }

    public function sourceLevels(): array
    {
        return array_unique(array_filter(array_map(self::sourceGrade(...), array_unique(array_merge(...array_values($this->grades()))))));
    }

    public function effectiveRates(?int $cycleId): array
    {
        $overrides = $cycleId === null ? [] : app(RujukanKadarBerkongsi::class)->overrides('personnel', $cycleId);

        return $this->salaryRates($overrides);
    }

    public static function rateKey(string $field, string $job, string $grade): string
    {
        return RujukanKadarBerkongsi::pathKey($field, $job, $grade);
    }

    public function managedRows(array $overrides = [], bool $sourceOnly = false): array
    {
        $rows = [];
        foreach (($sourceOnly ? $this->sourceSalaryRates() : $this->salaryRates()) as $job => $grades) {
            foreach ($grades as $grade => $rates) {
                foreach (['median' => 'Gaji Median', 'kgt' => 'KGT'] as $field => $label) {
                    if ($rates[$field] === null) {
                        continue;
                    }
                    $key = self::rateKey($field, $job, $grade);
                    $token = hash('sha256', $key);
                    $rows[$token] = [
                        'key' => $token, 'sourceKey' => $key, 'field' => $field,
                        'label' => $label.' / '.$job.' / '.$grade, 'category' => $label, 'grade' => null,
                        'amount' => (string) BigDecimal::of($overrides[$key] ?? $rates[$field])->toScale(2),
                        'unit' => '', 'job' => $job, 'sourceGrade' => $grade,
                    ];
                }
            }
        }

        return $rows;
    }

    public const VU7_JOB = 'PENGARAH PENDIDIKAN NEGERI';

    /** Existing approved VU7 percentage and ceiling/KGM policy; no fixed RM KGT is invented. */
    public static function vu7Policy(array $overrides = []): array
    {
        return [
            'percent'=>$overrides[self::rateKey('vu7_percent',self::VU7_JOB,'VU7')] ?? '9.00',
            'maximum'=>$overrides[self::rateKey('maximum',self::VU7_JOB,'VU7')] ?? '22040.00',
            'kgm'=>$overrides[self::rateKey('vu7_kgm',self::VU7_JOB,'VU7')] ?? '437.63',
        ];
    }

    public function bounds(string $job,string $grade,array $overrides=[]): ?array
    {
        foreach ($this->registry() as $row) {
            if ($row->jawatan!==$job || $row->gred!==$grade) { continue; }
            return [
                'minimum'=>$overrides[self::rateKey('minimum',$job,$grade)] ?? (string)$row->gaji_minimum,
                'maximum'=>$overrides[self::rateKey('maximum',$job,$grade)] ?? (string)$row->gaji_maksimum,
                'median'=>$overrides[self::rateKey('median',$job,$grade)] ?? (string)$row->gaji_median,
            ];
        }
        return null;
    }

    public function administrativeRates(array $overrides=[],bool $sourceOnly=false): array
    {
        $rows=$this->managedRows($overrides,$sourceOnly);
        foreach ($this->registry() as $row) {
            if ($sourceOnly && !$row->sumber_asal) { continue; }
            foreach (['minimum'=>'Gaji Minimum','maximum'=>'Gaji Maksimum'] as $field=>$label) {
                $sourceKey=self::rateKey($field,$row->jawatan,$row->gred); $token=hash('sha256',$sourceKey);
                $rows[$token]=['key'=>$token,'sourceKey'=>$sourceKey,'field'=>$field,'label'=>$label.' / '.$row->jawatan.' / '.$row->gred,
                    'category'=>$label,'grade'=>null,'amount'=>(string)BigDecimal::of($overrides[$sourceKey] ?? $row->{$field==='maximum'?'gaji_maksimum':'gaji_minimum'})->toScale(2),'unit'=>'','job'=>$row->jawatan,'sourceGrade'=>$row->gred];
            }
        }
        foreach (['vu7_percent'=>['KGT VU7 (peratus)','9.00','%'],'vu7_kgm'=>['KGM VU7','437.63','']] as $field=>[$label,$amount,$unit]) {
            $sourceKey=self::rateKey($field,self::VU7_JOB,'VU7'); $token=hash('sha256',$sourceKey);
            $rows[$token]=['key'=>$token,'sourceKey'=>$sourceKey,'field'=>$field,'label'=>$label,'category'=>'Dasar VU7','grade'=>null,
                'amount'=>(string)BigDecimal::of($overrides[$sourceKey] ?? $amount)->toScale(2),'unit'=>$unit,'job'=>self::VU7_JOB,'sourceGrade'=>'VU7'];
        }
        return $rows;
    }

    public function names(): array
    {
        return array_keys($this->grades());
    }

    public function grades(): array
    {
        return array_map('array_keys', $this->salaryRates());
    }

    public function salaryRates(array $overrides = []): array
    {
        if (!$this->managed) { return $this->sourceSalaryRates($overrides); }
        $rates = $this->sourceSalaryRates($overrides);
        foreach ($this->registry() as $row) {
            if ($row->sumber_asal) { continue; }
            $rates[$row->jawatan][$row->gred] = [
                'median' => $overrides[self::rateKey('median', $row->jawatan, $row->gred)] ?? (string)$row->gaji_median,
                'kgt' => $row->kgt === null ? null : ($overrides[self::rateKey('kgt', $row->jawatan, $row->gred)] ?? (string)$row->kgt),
            ];
        }
        return $rates;
    }

    private function sourceSalaryRates(array $overrides = []): array
    {
        $handle = fopen(base_path('docs/references/jawatan-gred-gaji-kgt.csv'), 'rb');
        if ($handle === false) {
            throw new RuntimeException('Rujukan Jawatan tidak tersedia.');
        }

        try {
            if (fgetcsv($handle, 0, ',', '"', '') !== ['KLASIFIKASI PERKHIDMATAN', 'SKIM PERKHIDMATAN/ JAWATAN', 'SSPA', 'GAJI MINIMUM', 'GAJI MAKSIMUM', 'GAJI MEDIAN', 'KGT']) {
                throw new RuntimeException('Struktur rujukan Jawatan tidak sah.');
            }

            $rates = [];
            $count = 0;
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if (count($row) !== 7 || $row[1] === '' || $row[2] === '' || isset($rates[$row[1]][$row[2]])
                    || ! preg_match('/^\d+(?:\.\d{1,2})?$/D', $row[5])
                    || ($row[6] !== '' && ! preg_match('/^\d+(?:\.\d{1,2})?$/D', $row[6]))) {
                    throw new RuntimeException('Rekod Jawatan tidak sah.');
                }

                $rates[$row[1]][$row[2]] = [
                    'median' => $overrides[self::rateKey('median', $row[1], $row[2])] ?? $row[5],
                    'kgt' => $row[6] === '' ? null : ($overrides[self::rateKey('kgt', $row[1], $row[2])] ?? $row[6]),
                ];
                $count++;
            }

            if ($count !== 131) {
                throw new RuntimeException('Rujukan Jawatan tidak lengkap.');
            }

            ksort($rates, SORT_STRING);

            return $rates;
        } finally {
            fclose($handle);
        }
    }
}
