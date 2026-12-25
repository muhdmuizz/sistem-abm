<?php

namespace App\Services;

use Brick\Math\BigDecimal;

class RumusanLebihMasa
{
    public function __construct(private KelengkapanAnggaran $completeness) {}

    public function aggregate(DefinisiLebihMasa $definition, iterable $sources, ?callable $official = null): array
    {
        $references = $official ? [] : $definition->references();
        $officers = []; $officersAvailable=true;
        $hours = BigDecimal::zero(); $hoursAvailable=true;
        $total = BigDecimal::zero();
        $incomplete = 0;
        foreach ($sources as $row) {
            $source = $row->data_sumber;
            [$amount, $issue] = $official ? HasilRumusanSnapshot::amount($official($row)) : $this->completeness->semak($definition, $source, $references);
            if ($issue !== null) {
                $incomplete++;
                continue;
            }
            $days = ($official ? $official($row) : $definition->hasilRasmi($source, $amount))[0]['data_output']['bil_hari_sebulan'] ?? null;
            if (!isset($source->nama) || trim($source->nama)==='') $officersAvailable=false;
            else {
                $name = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $source->nama)));
                $officers[$row->tempat_bertugas_id][$name] = true;
            }
            if ($days===null || !isset($source->jam,$source->bil_bulan)) $hoursAvailable=false;
            else $hours = $hours->plus(BigDecimal::of($source->jam)->multipliedBy($days)->multipliedBy($source->bil_bulan));
            $total = $total->plus($amount);
        }
        $text = (string) $hours;
        return [
            'officers' => $officersAvailable ? array_sum(array_map('count', $officers)) : null,
            'hours' => !$hoursAvailable ? null : (str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text),
            'total' => (string) $total,
            'incomplete' => $incomplete,
        ];
    }
}
