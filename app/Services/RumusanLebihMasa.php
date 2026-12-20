<?php

namespace App\Services;

use Brick\Math\BigDecimal;

class RumusanLebihMasa
{
    public function __construct(private KelengkapanAnggaran $completeness) {}

    public function aggregate(DefinisiLebihMasa $definition, iterable $sources): array
    {
        $references = $definition->references();
        $officers = [];
        $hours = BigDecimal::zero();
        $total = BigDecimal::zero();
        $incomplete = 0;
        foreach ($sources as $row) {
            $source = $row->data_sumber;
            [$amount, $issue] = $this->completeness->semak($definition, $source, $references);
            if ($issue !== null) {
                $incomplete++;
                continue;
            }
            $days = $definition->hasilRasmi($source, $amount)[0]['data_output']['bil_hari_sebulan'];
            $name = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $source->nama)));
            $officers[$row->tempat_bertugas_id][$name] = true;
            $hours = $hours->plus(BigDecimal::of($source->jam)->multipliedBy($days)->multipliedBy($source->bil_bulan));
            $total = $total->plus($amount);
        }
        $text = (string) $hours;
        return [
            'officers' => array_sum(array_map('count', $officers)),
            'hours' => str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text,
            'total' => (string) $total,
            'incomplete' => $incomplete,
        ];
    }
}
