<?php

namespace App\Services;

use Brick\Math\BigDecimal;

/** Scoped display totals only, using the editor's existing completeness and pricing rules. */
class RumusanSewaan
{
    public function __construct(private KelengkapanAnggaran $completeness) {}

    public function supports(?DefinisiAnggaran $definition): bool
    {
        return $definition instanceof DefinisiSewaanUmum || $definition instanceof DefinisiBacaanMeter;
    }

    public function aggregate(DefinisiAnggaran $definition, iterable $sources, ?callable $official = null): array
    {
        $general = $definition instanceof DefinisiSewaanUmum;
        $references = $official ? [] : $definition->references();
        $groups = [];
        $total = BigDecimal::zero();
        $complete = 0;
        $incomplete = 0;
        foreach ($sources as $row) {
            $source = $row->data_sumber;
            [$amount, $issue] = $official ? HasilRumusanSnapshot::amount($official($row)) : $this->completeness->semak($definition, $source, $references);
            if ($issue !== null) {
                $incomplete++;
                continue;
            }

            if ($general) {
                $first = $source->kategori1;
                $firstKey = $first;
                $second = $source->kategori2;
            } else {
                $first = $row->tempatBertugas?->nama ?? 'Tempat Bertugas tidak tersedia';
                $firstKey = $row->tempat_bertugas_id;
                $second = $source->kategori1;
            }
            $group = $groups[$firstKey][$second] ?? [
                'first' => $first, 'second' => $second, 'count' => 0, 'amount' => BigDecimal::zero(),
            ];
            $group['count']++;
            $group['amount'] = $group['amount']->plus($amount);
            $groups[$firstKey][$second] = $group;
            $total = $total->plus($amount);
            $complete++;
        }

        $rows = [];
        foreach ($groups as $children) {
            foreach ($children as $group) {
                $group['amount'] = (string) $group['amount'];
                $rows[] = $group;
            }
        }
        usort($rows, static fn ($left, $right) =>
            strnatcasecmp($left['first'], $right['first']) ?: strnatcasecmp($left['second'], $right['second']));

        return [
            'first_label' => $general ? 'Kategori Sewaan' : 'Tempat Bertugas',
            'second_label' => $general ? 'Kategori Peralatan' : 'Jenis Cetakan',
            'rows' => $rows, 'total' => (string) $total, 'complete' => $complete, 'incomplete' => $incomplete,
        ];
    }
}
