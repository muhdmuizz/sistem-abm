<?php

namespace App\Services;

use Brick\Math\BigDecimal;

/** Derives workplace totals from validated JIK and Terperinci input. */
class KiraDrafGaji
{
    public function __construct(
        private KiraGajiAsas $salary,
        private KiraElaunGaji $allowances,
    ) {}

    /** @return array{os11000: ?string, os12000: ?string, os13000: ?string} */
    public function kira(array $draft, string $district, array $publishedRates = [], array $allowanceRates = []): array
    {
        $salaryCalculator = $publishedRates === [] ? $this->salary : new KiraGajiAsas(app(RujukanJawatan::class), $publishedRates);
        $allowanceCalculator = $allowanceRates === [] ? $this->allowances : new KiraElaunGaji($allowanceRates);
        $result = ['os11000' => null, 'os12000' => null, 'os13000' => null];
        $expected = [];
        foreach ($draft['jik'] as [$position, $posts, $filled, $id]) {
            if (trim($position ?? '') === '' || $posts === null || $filled === null) {
                return $result;
            }
            $expected[strtolower($id)] = [$position, (int) $filled, (int) $posts - (int) $filled];
        }

        $totals = array_fill_keys(array_keys($result), BigDecimal::zero());
        $complete = array_fill_keys(array_keys($result), true);
        foreach ($draft['wizard'] as $row) {
            $id = strtolower($row['jikId']);
            $vacant = (bool) $row['vacant'];
            $status = $vacant ? 2 : 1;
            if (! isset($expected[$id]) || $expected[$id][0] !== $row['position'] || $expected[$id][$status] <= 0) {
                return $result;
            }
            $expected[$id][$status]--;

            [$name, $salary, $grade, $tpg, $housing, , $contributions, $living] = $row['fields'];
            $resolved = $salaryCalculator->gred($row['position'], $grade, $vacant);
            if ($resolved === null || (! $vacant && trim($name ?? '') === '')) {
                return $result;
            }
            $amounts = [
                'os11000' => $salaryCalculator->kira($row['position'], $resolved, $vacant, $tpg, $salary),
                'os12000' => $allowanceCalculator->os12000($resolved, $district, $vacant, $housing, $living, $row['other']),
                'os13000' => $this->allowances->os13000($contributions, $vacant),
            ];
            foreach ($amounts as $os => $amount) {
                if ($amount === null) {
                    $complete[$os] = false;
                } else {
                    $totals[$os] = $totals[$os]->plus($amount);
                }
            }
        }

        foreach ($expected as [, $filled, $vacant]) {
            if ($filled !== 0 || $vacant !== 0) {
                return $result;
            }
        }
        if ($draft['wizard'] === []) {
            return $result;
        }

        foreach ($totals as $os => $total) {
            if ($complete[$os]) {
                $result[$os] = (string) $total->toScale(2);
            }
        }

        return $result;
    }
}
