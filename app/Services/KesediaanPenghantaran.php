<?php

namespace App\Services;

use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\HasilPengiraan;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Check full Bidaan readiness and generate results only during locked submission. */
class KesediaanPenghantaran
{
    public function __construct(
        private KatalogDefinisiAnggaran $catalogue,
        private KelengkapanAnggaran $completeness,
    ) {}

    public function semak(Bidaan $bid, array $visibleOsIds, bool $simpanHasil = false): array
    {
        $estimates = $bid->anggaran()->where('diaktifkan', true)->with('rujukanOs')->get();
        $revision = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->value('revision');
        $payroll = DB::table('hasil_gaji_anggaran')->whereIn('anggaran_id', $estimates->modelKeys())
            ->where('semakan_draf', $revision)->get()->keyBy('anggaran_id');

        $rows = [];
        foreach ($estimates as $estimate) {
            if (! in_array($estimate->rujukan_os_id, $visibleOsIds, true)) {
                $rows[] = ['label' => 'OS aktif di luar katalog tersedia', 'issue' => 'Semak pemetaan dan kebenaran OS.'];
                continue;
            }
            $os = $estimate->rujukanOs;
            $issue = in_array($os->kod_objek, PengaktifanKewangan::PAYROLL_OS, true)
                ? (($payroll[$estimate->id]->amaun ?? null) === null ? 'Lengkapkan draf Gaji & Emolumen dan semak hasil pengiraan.' : null)
                : $this->semakButiran($bid, $estimate, $simpanHasil);
            $rows[] = ['label' => $os->kod_objek.' — '.$os->butiran_perbelanjaan, 'issue' => $issue];
        }

        return [
            'payroll_revision' => (int) ($revision ?? 0),
            'ready' => $bid->diaktifkan && $rows !== [] && array_column($rows, 'issue') === array_fill(0, count($rows), null),
            'rows' => $rows,
        ];
    }

    private function semakButiran(Bidaan $bid, Anggaran $estimate, bool $simpanHasil): ?string
    {
        $definition = $this->catalogue->untuk($estimate->rujukanOs, $bid);
        if ($definition === null) {
            return 'Pengesahan bagi OS ini belum tersedia.';
        }
        $references = $definition->references();
        $hasSources = false;
        foreach ($estimate->butiran()->lazyById() as $source) {
            $hasSources = true;
            [$amount, $issue] = $this->completeness->semak($definition, $source->data_sumber, $references);
            if ($issue !== null) {
                return $issue;
            }
            if ($simpanHasil) {
                $results = $definition->hasilRasmi($source->data_sumber, $amount);
                $total = BigDecimal::zero();
                foreach ($results as $result) {
                    $total = $total->plus($result['amaun']);
                }
                if ($results === [] || ! $total->isEqualTo($amount)) {
                    return 'Hasil pengiraan rasmi tidak sepadan dengan jumlah butiran.';
                }

                $source->hasilPengiraan()->delete();
                foreach ($results as $index => $result) {
                    HasilPengiraan::forceCreate([
                        'butiran_anggaran_id' => $source->id,
                        'semakan_sumber' => $source->semakan,
                        'turutan' => $index + 1,
                        'amaun' => $result['amaun'],
                        'data_output' => (object) $result['data_output'],
                    ]);
                }
            }
        }

        return $hasSources ? null : 'Sediakan Butiran Anggaran.';
    }
}
