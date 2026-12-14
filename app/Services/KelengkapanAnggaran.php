<?php

namespace App\Services;

use Brick\Math\BigDecimal;

class KelengkapanAnggaran
{
    public function ringkasan(
        DefinisiAnggaran $definition,
        iterable $sources,
        array $references,
        array $visibleIds,
    ): array {
        $total = BigDecimal::zero();
        $count = 0;
        $incomplete = 0;
        $issues = [];
        $visible = array_fill_keys($visibleIds, true);

        foreach ($sources as $source) {
            $count++;
            [$amount, $issue] = $this->semak($definition, $source->data_sumber, $references);
            if ($issue !== null) {
                $incomplete++;
                if (isset($visible[$source->id])) {
                    $issues[$source->id] = $issue;
                }
                continue;
            }

            $total = $total->plus($amount);
        }

        $amount = (string) $total;

        return [
            'status' => match (true) {
                $count === 0 => 'Belum Mula',
                $incomplete > 0 => 'Belum Lengkap',
                default => 'Lengkap',
            },
            'total' => str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount,
            'incomplete' => $incomplete,
            'issues' => $issues,
        ];
    }

    public function semak(
        DefinisiAnggaran $definition,
        mixed $source,
        array $references,
    ): array {
        if (!($definition instanceof DefinisiBahanMentah || $definition instanceof DefinisiAlatPejabat)) {
            if (!$definition->readable($source)) return [null,'Semak butiran tersimpan dan pilihan rujukan.'];
            $project = $definition->project($source);
            if ($definition instanceof DefinisiSewaanUmum && ($source->kategori1 ?? null) === 'Berkontrak'
                && (empty($source->tarikh_mula) || empty($source->tarikh_tamat))) {
                return [null,'Lengkapkan tarikh kontrak.'];
            }
            if ($definition instanceof DefinisiUmumBerkumpulan) {
                foreach ($project['komponen'] ?? [] as $component) {
                    if (in_array($component['kategori2'] ?? null,['Bayaran Penceramah','Bayaran Fasilitator','Bayaran Yuran'],true)
                        && trim($component['nama'] ?? '') === '') return [null,'Isi Nama Pegawai bagi perkhidmatan berkaitan.'];
                }
            }
            $amount = $definition->preview($source);
            return $amount === null ? [null,'Lengkapkan input khusus OS dan kadar berkaitan.'] : [$amount,null];
        }
        if (! $definition->readable($source, $references)) {
            return [null, 'Semak butiran tersimpan dan pilihan rujukan.'];
        }

        $reference = $references[$source->kategori1 ?? ''][$source->kategori2 ?? ''] ?? [];
        if ($definition instanceof DefinisiBahanMentah) {
            $reference = $reference[$source->kategori3 ?? ''] ?? [];
        }

        if ($reference['rejected'] ?? false) {
            return [null, 'Gantikan item yang ditolak atau ditarik balik.'];
        }
        if ($reference['provisional'] ?? false) {
            return [null, 'Cadangan item masih menunggu keputusan.'];
        }
        if ($reference === []) {
            return [null, 'Lengkapkan pilihan kategori dan item.'];
        }
        if (($reference['kadar'] ?? null) === null) {
            return [null, 'Kadar rujukan belum tersedia.'];
        }
        if ($definition instanceof DefinisiBahanMentah && trim($source->tujuan ?? '') === '') {
            return [null, 'Isi Nama Program/ Aktiviti/ Tujuan.'];
        }

        $amount = $definition->preview($source, $references);

        return $amount === null
            ? [null, ($source->kategori1 ?? null) === 'Pukal' && $definition instanceof DefinisiBahanMentah
                ? 'Lengkapkan kuantiti, kekerapan dan bilangan bulan.' : 'Isi Bil. Unit.']
            : [$amount, null];
    }
}
