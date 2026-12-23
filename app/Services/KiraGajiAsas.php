<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Calculates OS11000 from a draft row using the server's personnel references. */
class KiraGajiAsas
{
    private ?array $rates = null;

    public function __construct(private RujukanJawatan $references, private array $publishedRates = []) {}

    public function kira(string $jawatan, ?string $gred, bool $kosong, ?string $tpg, ?string $gajiAsal): ?string
    {
        $grades = $this->grades($jawatan);
        if ($kosong) {
            $gred = $this->lowestGrade(array_keys($grades));
            $median = $grades[$gred]['median'] ?? null;

            return $median === null ? null : (string) BigDecimal::of($median)->multipliedBy(3)->toScale(2);
        }

        $rate = $grades[$gred] ?? null;
        if ($rate === null || ! in_array($tpg, ['1', '4', '7', '10'], true)
            || $gajiAsal === null || ! preg_match('/^\d+(?:\.\d{1,2})?$/D', $gajiAsal)) {
            return null;
        }

        $salary = BigDecimal::of($gajiAsal);
        if ($salary->isZero()) {
            return null;
        }
        if ($gred === 'VU7') {
            $increment = $this->vu7Increment($salary);
        } elseif ($rate['kgt'] !== null) {
            $increment = BigDecimal::of($rate['kgt']);
        } else {
            return null;
        }

        $monthsBefore = (int) $tpg - 1;
        $before = $salary->multipliedBy($monthsBefore);
        $after = $salary->plus($increment)->multipliedBy(12 - $monthsBefore);

        return (string) $before->plus($after)->toScale(2);
    }

    public function gred(string $jawatan, ?string $gred, bool $kosong): ?string
    {
        $grades = $this->grades($jawatan);
        $resolved = $kosong ? $this->lowestGrade(array_keys($grades)) : $gred;

        return isset($grades[$resolved]) ? $resolved : null;
    }

    private function grades(string $jawatan): array
    {
        $this->rates ??= $this->references->salaryRates($this->publishedRates);

        return $this->rates[$jawatan] ?? [];
    }

    private function lowestGrade(array $grades): string
    {
        $lowest = '';
        $lowestRank = PHP_INT_MAX;
        foreach ($grades as $grade) {
            if (! preg_match('/^([A-Z]+)(\d+)$/D', $grade, $parts)) {
                continue;
            }
            $number = (int) $parts[2];
            $rank = in_array($parts[1], ['VU', 'VK'], true) ? 100 - $number : $number;
            if ($rank < $lowestRank) {
                $lowest = $grade;
                $lowestRank = $rank;
            }
        }

        return $lowest;
    }

    private function vu7Increment(BigDecimal $salary): BigDecimal
    {
        $policy=RujukanJawatan::vu7Policy($this->publishedRates);
        $ordinary = $salary->multipliedBy($policy['percent'])->dividedBy(100,2,RoundingMode::HalfUp);
        $gap = BigDecimal::of($policy['maximum'])->minus($salary);
        if ($gap->compareTo($ordinary) >= 0) {
            return $ordinary;
        }

        return $gap->compareTo($policy['kgm']) > 0 ? $gap : BigDecimal::of($policy['kgm']);
    }
}
