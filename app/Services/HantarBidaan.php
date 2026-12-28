<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HantarBidaan
{
    public function __construct(
        private KawalanPenyediaanKewangan $guard,
        private RuangBidaPeruntukan $workspace,
        private KesediaanPenghantaran $readiness,
        private JejakAudit $audit,
        private PakaianSeragamJik $uniform,
    ) {}

    public function requiresJustification(Bidaan $bid, array $projectedResults): bool
    {
        $previous = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->orderByDesc('versi')->first();
        if ($previous === null) {
            return false;
        }

        $payroll = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->first();

        return $this->sameFinancialContent($this->snapshot($bid, $payroll, $projectedResults), $previous);
    }

    public function hantar(int $id, int $revision, int $payrollRevision, ?string $justification = null): int
    {
        return DB::transaction(function () use ($id, $revision, $payrollRevision, $justification) {
            $actor = $this->guard->actor();
            $cycle = Bidaan::findOrFail($id)->kitaran_id;
            $this->guard->prepareLocks($cycle);
            $bid = Bidaan::query()->lockForUpdate()->findOrFail($id);
            $assigned = $actor->penugasanPeranan->contains(fn ($role) =>
                $role->peranan === Peranan::PenyediaBidaan
                && $role->ptj_id === $bid->ptj_id
                && $role->aktiviti_kewangan_id === $bid->aktiviti_kewangan_id);
            abort_unless($assigned, 403);
            $this->guard->current($bid, $revision, [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan]);
            $this->guard->authorise($actor, Peranan::PenyediaBidaan, $cycle, $bid->ptj_id, $bid->aktiviti_kewangan_id, null, null);

            $payroll = DB::table('draf_gaji_emolumen')->where('bidaan_id', $id)->first();
            abort_unless((int) ($payroll->revision ?? 0) === $payrollRevision, 409, 'Draf Gaji & Emolumen telah berubah.');
            $visible = $this->workspace->catalogue($actor, $bid)->pluck('id')->all();
            if (! $this->readiness->semak($bid, $visible, simpanHasil: true)['ready']) {
                throw ValidationException::withMessages(['bidaan' => 'Lengkapkan semua OS aktif sebelum menghantar Bidaan.']);
            }

            $table = DB::table('penghantaran_bidaan');
            $previous = (clone $table)->where('bidaan_id', $id)->orderByDesc('versi')->first();
            $version = (int) ($previous->versi ?? 0) + 1;
            $data = json_decode(json_encode($this->snapshot($bid, $payroll), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
            $unchanged = $previous && $this->sameFinancialContent($data, $previous);
            if ($unchanged && trim($justification ?? '') === '') {
                throw ValidationException::withMessages(['justifikasi' => 'Nyatakan justifikasi bagi penghantaran Tiada Perubahan.']);
            }
            $data['penghantaran'] = ['tiada_perubahan' => $unchanged, 'justifikasi' => $unchanged ? trim($justification) : null];
            // Freeze the display/source context required by the approved workbook for
            // new submissions only. The financial content and prior sealed versions are unchanged.
            try {
                $data['ekstrak'] = app(KonteksEkstrakBidaan::class)->freeze($bid, $data);
            } catch (\Throwable $exception) {
                // Missing historical display detail must never alter a valid bid's financial
                // status. A legacy-safe export will identify what is unavailable.
                \Illuminate\Support\Facades\Log::warning('Konteks ekstrak tidak lengkap.', ['bidaan_id'=>$bid->id,'versi'=>$version]);
            }
            // Preserve verified activity-code metadata for new immutable reporting versions only.
            // It is deliberately outside financialContent(), so a display change isn't a financial change.
            try {
                $data['analisis'] = app(PemetaanAnalisisBidaan::class)->freeze($bid,$data);
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('Konteks analisis tidak lengkap.', ['bidaan_id'=>$bid->id,'versi'=>$version]);
            }
            $snapshot = Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR));
            $this->audit->jalankan(Peranan::PenyediaBidaan, function () use ($table, $actor, $bid, $version, $snapshot, $unchanged, $justification) {
                $table->insert([
                    'bidaan_id' => $bid->id, 'penghantar_id' => $actor->id, 'versi' => $version,
                    'dihantar_pada' => now(), 'snapshot' => $snapshot,
                    'penerbitan_kadar_os21000_id' => DB::table('penerbitan_kadar_os21000')
                        ->where('kitaran_id', $bid->kitaran_id)->max('id'),
                ]);
                $prior = $bid->status->value;
                $bid->status = StatusBidaan::DalamSemakan;
                $bid->semakan++;
                $bid->save();

                return new PeristiwaAudit(
                    'bid.submitted', Bidaan::class, (string) $bid->id,
                    ['status' => $prior], ['status' => $bid->status->value, 'tiada_perubahan' => $unchanged],
                    alasan: $unchanged ? trim($justification) : null,
                    ptjId: $bid->ptj_id, aktivitiId: $bid->aktiviti_kewangan_id,
                    kitaranId: $bid->kitaran_id, versiPenghantaran: $version,
                );
            });

            return $version;
        });
    }

    private function sameFinancialContent(array $data, object $previous): bool
    {
        return self::financialContent(json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))
            === self::financialContent(json_decode(Crypt::decryptString($previous->snapshot), true, flags: JSON_THROW_ON_ERROR));
    }

    private static function financialContent(array $snapshot): array
    {
        $estimates = $snapshot['anggaran'];
        foreach ($estimates as &$estimate) {
            if (isset($estimate['hasil_jik_pakaian'])) {
                $estimate['hasil_jik_pakaian'] = self::orderedOutput($estimate['hasil_jik_pakaian']);
                unset($estimate['semakan_jik_pakaian']);
            }
            foreach ($estimate['butiran'] as &$source) {
                unset($source['semakan']);
                foreach ($source['hasil'] as &$result) {
                    $amount = (string) BigDecimal::of($result['amaun']);
                    $result['amaun'] = str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
                    $result['data_output'] = self::orderedOutput($result['data_output']);
                }
                unset($result);
            }
            unset($source);
        }
        unset($estimate);
        $payroll = $snapshot['gaji'];
        unset($payroll['revision']);

        return [$estimates, $payroll];
    }

    private static function orderedOutput(array $data): array
    {
        // PostgreSQL JSONB may reorder object keys; result lists retain their order.
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = self::orderedOutput($value);
            }
        }

        return $data;
    }

    private function snapshot(Bidaan $bid, ?object $payroll, ?array $projectedResults = null): array
    {
        $estimates = $bid->anggaran()->where('diaktifkan', true)
            ->with(['rujukanOs', 'butiran.hasilPengiraan'])->orderBy('id')->get();
        $payrollAmounts = DB::table('hasil_gaji_anggaran')
            ->whereIn('anggaran_id', $estimates->modelKeys())->get()->keyBy('anggaran_id');
        $activePayroll = $payrollAmounts->isNotEmpty();
        $payrollDraft = null;
        if ($activePayroll && $payroll !== null) {
            $data = json_decode(Crypt::decryptString($payroll->payload), true, flags: JSON_THROW_ON_ERROR);
            $totals = $data['totals'] ?? [];
            $keys = $data['included'] ?? array_keys($totals);
            $allowed = array_intersect_key(array_flip($keys), $totals);
            $payrollDraft = [
                'revision' => (int) $payroll->revision,
                'included' => array_values(array_filter($keys, fn ($key) => isset($allowed[$key]))),
                'workplaces' => array_intersect_key($data, $allowed),
            ];
        }

        return [
            'bidaan' => $bid->only(['id', 'ptj_id', 'aktiviti_kewangan_id', 'kitaran_id', 'semakan']),
            'gaji' => $payrollDraft,
            'anggaran' => $estimates->map(function ($estimate) use ($bid, $payroll, $payrollAmounts, $projectedResults) {
                $derived = $this->uniform->applies($bid, $estimate->rujukanOs);
                $mapping = [];
                foreach (\App\Models\PemetaanOs::with('kodAktiviti')->where('aktiviti_kewangan_id', $bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id', $estimate->rujukan_os_id)->get() as $row) {
                    if (!$row->kodAktiviti) continue;
                    $original = $row->kodAktiviti->kod_aktiviti;
                    $effective = app(RujukanStrukturBerkitaran::class)->mapping($row, $bid->kitaran_id)['kod_aktiviti'];
                    if ($effective !== $original) $mapping[$original] = $effective;
                }
                return [
                'id' => $estimate->id,
                'rujukan_os_id' => $estimate->rujukan_os_id,
                'kod_os' => $estimate->rujukanOs->kod_objek,
                'tajuk_os' => $estimate->rujukanOs->butiran_perbelanjaan,
                'amaun_gaji' => isset($payrollAmounts[$estimate->id]->amaun) ? (string) $payrollAmounts[$estimate->id]->amaun : null,
                // Legacy manual rows remain stored for reference and in older immutable
                // submissions; the new JPNT output must never count them too.
                'butiran' => $derived ? [] : $estimate->butiran->sortBy('id')->values()->map(fn ($source) => [
                    'id' => $source->id,
                    'tempat_bertugas_id' => $source->tempat_bertugas_id,
                    'program_aktiviti_id' => $source->program_aktiviti_id,
                    'semakan' => $source->semakan,
                    'data_sumber' => $source->data_sumber,
                    'hasil' => $projectedResults[$source->id] ?? $source->hasilPengiraan->sortBy('turutan')->values()
                        ->map(fn ($result) => $result->only(['turutan', 'amaun', 'data_output']))->all(),
                ])->all(),
                ] + ($mapping ? ['pemetaan_kod_aktiviti' => $mapping] : []) + ($derived ? [
                    'hasil_jik_pakaian' => $this->uniform->fromDraft($payroll, $this->uniform->ratesFor($bid))['rows'],
                    'semakan_jik_pakaian' => (int) ($payroll->revision ?? 0),
                ] : []);
            })->all(),
        ];
    }
}
