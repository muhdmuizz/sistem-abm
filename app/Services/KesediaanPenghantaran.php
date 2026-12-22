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
        private PakaianSeragamJik $uniform,
    ) {}

    public function semak(Bidaan $bid, array $visibleOsIds, bool $simpanHasil = false, bool $pratontonHasil = false): array
    {
        $estimates = $bid->anggaran()->where('diaktifkan', true)->with('rujukanOs')->get();
        $payrollDraft = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->first();
        $revision = $payrollDraft->revision ?? null;
        $payroll = DB::table('hasil_gaji_anggaran')->whereIn('anggaran_id', $estimates->modelKeys())
            ->where('semakan_draf', $revision)->get()->keyBy('anggaran_id');

        $rows = [];
        $projected = $pratontonHasil ? [] : null;
        foreach ($estimates as $estimate) {
            if (! in_array($estimate->rujukan_os_id, $visibleOsIds, true)) {
                $rows[] = ['label' => 'OS aktif di luar katalog tersedia', 'issue' => 'Semak pemetaan dan kebenaran OS.'];
                continue;
            }
            $os = $estimate->rujukanOs;
            $issue = in_array($os->kod_objek, PengaktifanKewangan::PAYROLL_OS, true)
                ? (($payroll[$estimate->id]->amaun ?? null) === null ? 'Lengkapkan draf Gaji & Emolumen dan semak hasil pengiraan.' : null)
                : ($this->uniform->applies($bid, $os)
                    ? $this->uniform->fromDraft($payrollDraft, $this->uniform->ratesFor($bid))['issue']
                    : $this->semakButiran($bid, $estimate, $simpanHasil, $projected));
            $rows[] = ['label' => $os->kod_objek.' — '.$os->butiran_perbelanjaan, 'issue' => $issue, 'estimate_id' => $estimate->id];
        }

        return [
            'payroll_revision' => (int) ($revision ?? 0),
            'ready' => $bid->diaktifkan && $rows !== [] && array_column($rows, 'issue') === array_fill(0, count($rows), null),
            'rows' => $rows,
            'projected_results' => $projected,
        ];
    }

    private function semakButiran(Bidaan $bid, Anggaran $estimate, bool $simpanHasil, ?array &$projected): ?string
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
            $results = $definition->hasilRasmi($source->data_sumber, $amount);
            $total = BigDecimal::zero();
            foreach ($results as $result) {
                $total = $total->plus($result['amaun']);
            }
            if ($results === [] || ! $total->isEqualTo($amount)) {
                return 'Hasil pengiraan rasmi tidak sepadan dengan jumlah butiran.';
            }

            if ($projected !== null) {
                $projected[$source->id] = [];
                foreach ($results as $index => $result) {
                    $projected[$source->id][] = [
                        'turutan' => $index + 1,
                        'amaun' => (string) $result['amaun'],
                        'data_output' => (object) $result['data_output'],
                    ];
                }
            }

            if ($simpanHasil) {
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
