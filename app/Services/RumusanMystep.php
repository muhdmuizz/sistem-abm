<?php

namespace App\Services;

use Brick\Math\BigDecimal;

class RumusanMystep
{
    public function __construct(private KelengkapanAnggaran $completeness) {}

    public function aggregate(DefinisiMystep $definition, iterable $sources, ?callable $official = null): array
    {
        $groups = [];
        $total = BigDecimal::zero();
        $personMonths = BigDecimal::zero();
        $incomplete = 0;

        foreach ($sources as $record) {
            $source = $record->data_sumber;
            [$amount, $issue] = $official ? HasilRumusanSnapshot::amount($official($record)) : $this->completeness->semak($definition, $source, []);
            if ($issue !== null) {
                $incomplete++;
                continue;
            }

            $category = $source->kategori1 ?: 'Belum dikategorikan';
            $qualification = $source->kategori2;
            $quantity = BigDecimal::of($source->bil_unit)->multipliedBy($source->bil_bulan);
            $group = $groups[$category][$qualification] ?? [BigDecimal::zero(), BigDecimal::zero()];
            $groups[$category][$qualification] = [$group[0]->plus($quantity), $group[1]->plus($amount)];
            $personMonths = $personMonths->plus($quantity);
            $total = $total->plus($amount);
        }

        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        $rows = [];
        foreach ($groups as $category => $qualifications) {
            ksort($qualifications, SORT_NATURAL | SORT_FLAG_CASE);
            foreach ($qualifications as $qualification => [$quantity, $amount]) {
                $rows[] = [
                    'category' => $category,
                    'qualification' => $qualification,
                    'person_months' => self::displayQuantity($quantity),
                    'amount' => (string) $amount,
                ];
            }
        }

        return [
            'rows' => $rows,
            'total' => (string) $total,
            'person_months' => self::displayQuantity($personMonths),
            'incomplete' => $incomplete,
        ];
    }

    private static function displayQuantity(BigDecimal $number): string
    {
        $parts = explode('.', (string) $number, 2);
        $integer = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]);
        $fraction = rtrim($parts[1] ?? '', '0');

        return $integer.($fraction === '' ? '' : '.'.$fraction);
    }
}
