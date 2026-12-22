<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use RuntimeException;

/** Shared personnel references from Reference 07. */
class RujukanJawatan
{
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

    public function managedRows(array $overrides = []): array
    {
        $rows = [];
        foreach ($this->salaryRates() as $job => $grades) {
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
