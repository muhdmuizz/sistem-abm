<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Kitaran;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PenerbitanKadarBerkongsi
{
    public function __construct(
        private RujukanKadarBerkongsi $reference,
        private PembukaanFasa $phases,
        private KawalanPenyediaanKewangan $guard,
        private JejakAudit $audit,
        private AliranSemakanBidaan $workflow,
    ) {}

    public function preview(Kitaran $cycle, string $family, string $key, string $amount, bool $allowInactive = false): array
    {
        abort_unless($allowInactive || $cycle->id === RujukanKadarGlobal::VIRTUAL_CYCLE || $this->phases->kitaranAktif($cycle->id), 409, 'Kitaran ini tidak mempunyai fasa aktif.');
        $rate = $this->reference->rows($family, $cycle->id, $cycle->tahun)[$key] ?? null;
        // A previously unavailable fuel baseline can be inherited only with an explicit
        // preview; never invent a previous amount for an existing affected source.
        if ($rate === null && $family === 'raw' && $cycle->id !== RujukanKadarGlobal::VIRTUAL_CYCLE) {
            $rate = $this->reference->rows('raw', RujukanKadarGlobal::VIRTUAL_CYCLE, 0)[$key] ?? null;
            if ($rate !== null) { $rate['amount'] = null; }
        }
        abort_unless($rate !== null, 404);
        if ($family === 'allowance') {
            return app(PenerbitanKadarElaun::class)->preview($cycle, $rate, $amount);
        }
        if ($family === 'personnel') {
            return app(PenerbitanKadarPersonel::class)->preview($cycle, $rate, $amount);
        }
        if ($amount === $rate['amount']) {
            throw ValidationException::withMessages(['kadar' => 'Masukkan kadar yang berbeza daripada kadar semasa.']);
        }

        if (array_key_exists('mapped',$rate) && !$rate['mapped']) {
            $revision=DB::table(RujukanKadarBerkongsi::TABLE)->where('kitaran_id',$cycle->id)->where('keluarga',$family)->max('id');
            return ['rate'=>$rate,'amount'=>$amount,'changes'=>[],'estimates'=>[],'bids'=>[],
                'fingerprint'=>hash('sha256',json_encode([$cycle->id,$family,$key,$amount,$revision,'unmapped'],JSON_THROW_ON_ERROR))];
        }
        $overrides = $this->reference->overrides($family, $cycle->id);
        $original = $this->reference->definition($family, $cycle->tahun, $overrides);
        $proposed = $this->reference->definition($family, $cycle->tahun, array_replace($overrides, [$rate['sourceKey'] => $amount]));
        $estimates = $bids = $changes = $state = $submissions = [];
        $append = function ($estimate, $rowId, object $source, bool $active) use (
            &$estimates, &$bids, &$changes, $family, $rate, $original, $proposed
        ) {
            if (RujukanKadarBerkongsi::sourceKey($family, $source) !== $rate['sourceKey'] || ! $proposed->readable($source)) {
                return;
            }
            $old = $original->preview($source);
            $new = $proposed->preview($source);
            if ($family === 'raw' && $rate['amount'] === null && $old === null && $new !== null) {
                throw ValidationException::withMessages(['kadar' => 'Butiran bahan api tidak mempunyai kadar terdahulu. Semak butiran sebelum penyelarasan.']);
            }
            if ($old === null || $new === null || BigDecimal::of($old)->isEqualTo($new)) {
                return;
            }
            $bid = $estimate->bidaan;
            $estimates[$estimate->id] = true;
            $bids[$bid->id] = true;
            $changes[] = ['id' => $rowId, 'ptj' => $bid->ptj->nama, 'status' => $bid->status->value,
                'active' => $active, 'old' => $old, 'new' => $new];
        };
        $appendUniform = function ($estimate, array $rows, bool $active) use (&$estimates, &$bids, &$changes, $rate, $original, $proposed) {
            $before = $original->references();
            $after = $proposed->references();
            foreach ($rows as $row) {
                $kind = $row['kategori1'] ?? null; $job = $row['jawatan'] ?? null;
                if (!is_string($kind) || !is_string($job)
                    || RujukanKadarBerkongsi::pathKey($kind, $job) !== $rate['sourceKey']
                    || !isset($before[$kind][$job]['kadar'], $after[$kind][$job]['kadar'])
                    || !$this->validUniformJikRow($row)) { continue; }
                $old = BigDecimal::of($before[$kind][$job]['kadar'])->multipliedBy($row['bil_unit'])->multipliedBy($row['kekerapan']);
                $new = BigDecimal::of($after[$kind][$job]['kadar'])->multipliedBy($row['bil_unit'])->multipliedBy($row['kekerapan']);
                if ($old->isEqualTo($new)) { continue; }
                $bid = $estimate->bidaan;
                $estimates[$estimate->id] = $bids[$bid->id] = true;
                $changes[] = ['id'=>$bid->id, 'label'=>'OS27000 / JIK / '.$kind.' / '.$job, 'ptj'=>$bid->ptj->nama,
                    'status'=>$bid->status->value,'active'=>$active,'old'=>(string)$old->toScale(2),'new'=>(string)$new->toScale(2)];
            }
        };
        $query = Anggaran::query()->with(['bidaan.ptj', 'rujukanOs'])
            ->whereHas('rujukanOs', fn ($os) => $os->where('kod_objek', RujukanKadarBerkongsi::CODES[$family])
                ->whereIn('butiran_perbelanjaan', RujukanKadarBerkongsi::TITLES[$family])->where('dikecualikan', false))
            ->whereHas('bidaan', fn ($bid) => $bid->where('kitaran_id', $cycle->id));
        foreach ($query->lazyById() as $estimate) {
            $bid = $estimate->bidaan;
            $state[$estimate->id] = [$estimate->semakan, $bid->semakan, $bid->status->value];
            if (in_array($bid->status, [StatusBidaan::DalamSemakan, StatusBidaan::Muktamad], true)) {
                if (! array_key_exists($bid->id, $submissions)) {
                    $submission = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->orderByDesc('versi')->first();
                    $submissions[$bid->id] = $submission ? $this->workflow->snapshot($submission) : null;
                }
                foreach (($submissions[$bid->id]['anggaran'] ?? []) as $entry) {
                    if ($entry['id'] !== $estimate->id) {
                        continue;
                    }
                    if ($family === 'uniform' && isset($entry['hasil_jik_pakaian'])) {
                        $appendUniform($estimate, $entry['hasil_jik_pakaian'], true);
                        $state[$estimate->id][] = $entry['semakan_jik_pakaian'] ?? null;
                        continue;
                    }
                    foreach ($entry['butiran'] as $row) {
                        if (count($row['hasil']) === 1) {
                            $append($estimate, $row['id'], (object) $row['data_sumber'], true);
                        }
                    }
                }
            } else {
                if ($family === 'uniform' && app(PakaianSeragamJik::class)->applies($bid, $estimate->rujukanOs)) {
                    $draft = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->first();
                    $state[$estimate->id][] = $draft?->revision;
                    $appendUniform($estimate, app(PakaianSeragamJik::class)->fromDraft($draft, $overrides)['rows'], $estimate->diaktifkan && $bid->diaktifkan);
                    continue;
                }
                foreach ($estimate->butiran()->lazyById() as $row) {
                    $append($estimate, $row->id, $row->data_sumber, $estimate->diaktifkan && $bid->diaktifkan);
                }
            }
        }

        $revision = DB::table(RujukanKadarBerkongsi::TABLE)->where('kitaran_id', $cycle->id)->where('keluarga', $family)->max('id');

        return [
            'rate' => $rate, 'amount' => $amount, 'changes' => $changes,
            'estimates' => array_keys($estimates), 'bids' => array_keys($bids),
            'fingerprint' => hash('sha256', json_encode([$cycle->id, $family, $key, $amount, $revision, $state, $changes], JSON_THROW_ON_ERROR)),
        ];
    }

    public function publish(int $cycleId, array $pending): void
    {
        DB::transaction(function () use ($cycleId, $pending) {
            $actor = $this->guard->actor();
            abort_unless($actor->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            $cycle = $this->guard->prepareLocks($cycleId);
            $result = $this->preview($cycle, $pending['family'], $pending['key'], $pending['amount'], (bool) ($pending['catchup'] ?? false));
            abort_unless($pending['fingerprint'] === $result['fingerprint'], 409, 'Kadar atau bidaan telah berubah. Semak impak semula.');
            $this->audit->jalankan(Peranan::Superadmin, function () use ($cycle, $pending, $result) {
                $id = DB::table(RujukanKadarBerkongsi::TABLE)->insertGetId([
                    'global_rate_id' => $pending['global_rate_id'] ?? null,
                    'kitaran_id' => $cycle->id, 'keluarga' => $pending['family'],
                    'padanan' => $result['rate']['sourceKey'], 'kadar' => $result['amount'], 'diterbitkan_pada' => now(),
                ]);
                if (in_array($pending['family'], ['personnel', 'allowance'], true)) {
                    app(PenerbitanKadarPersonel::class)->applyDrafts($result['draftUpdates']);
                }
                Anggaran::whereKey($result['estimates'])->increment('semakan');
                Bidaan::whereKey($result['bids'])->increment('semakan');

                return new PeristiwaAudit('shared.rate.published', RujukanKadarBerkongsi::TABLE, (string) $id,
                    ['kadar' => $result['rate']['amount']],
                    ['keluarga' => $pending['family'], 'padanan' => $result['rate']['sourceKey'], 'kadar' => $result['amount'],
                        'butiran' => array_map(fn ($row) => ['id' => $row['id'], 'rujukan' => $row['label'] ?? null, 'sebelum' => $row['old'], 'selepas' => $row['new']], $result['changes'])],
                    alasan: $pending['reason'], wajibAlasan: true, kitaranId: $cycle->id,
                );
            });
        }, 3);
    }

    private function validUniformJikRow(array $row): bool
    {
        $kind = $row['kategori1'] ?? null;
        $pairs = ['Pakaian Seragam'=>3,'Kasut'=>2][$kind] ?? null;
        return $pairs !== null && (string)($row['kekerapan'] ?? '') === (string)$pairs
            && ctype_digit((string)($row['bil_unit'] ?? '')) && (int)$row['bil_unit'] > 0;
    }

    public function currentSnapshot(Bidaan $bid, array $snapshot): array
    {
        $snapshot = app(PenerbitanKadarElaun::class)->currentSnapshot($bid, $snapshot);
        $profiles = [];
        foreach ($snapshot['anggaran'] as &$estimate) {
            $family = RujukanKadarBerkongsi::identify($estimate['kod_os'], $estimate['tajuk_os']);
            if ($family === null || in_array($family, ['personnel','allowance'], true)) {
                continue;
            }
            if (! isset($profiles[$family])) {
                $overrides = $this->reference->overrides($family, $bid->kitaran_id);
                $profiles[$family] = [$overrides, $this->reference->definition($family, $bid->kitaran->tahun, $overrides)];
            }
            [$overrides, $definition] = $profiles[$family];
            if ($family === 'uniform' && isset($estimate['hasil_jik_pakaian'])) {
                foreach ($estimate['hasil_jik_pakaian'] as &$row) {
                    $kind = $row['kategori1'] ?? null; $job = $row['jawatan'] ?? null;
                    if (!is_string($kind) || !is_string($job) || !$this->validUniformJikRow($row)) { continue; }
                    $key = RujukanKadarBerkongsi::pathKey($kind, $job);
                    if (!isset($overrides[$key])) { continue; }
                    $row['kadar'] = $overrides[$key];
                    $row['amaun'] = (string)BigDecimal::of($overrides[$key])->multipliedBy($row['bil_unit'])->multipliedBy($row['kekerapan']);
                }
                unset($row);
                continue;
            }
            foreach ($estimate['butiran'] as &$row) {
                $source = (object) $row['data_sumber'];
                $key = RujukanKadarBerkongsi::sourceKey($family, $source);
                if ($key === null || ! isset($overrides[$key]) || count($row['hasil']) !== 1 || ! $definition->readable($source)) {
                    continue;
                }
                $amount = $definition->preview($source);
                if ($amount !== null) {
                    $row['hasil'][0]['amaun'] = $amount;
                }
            }
            unset($row);
        }
        unset($estimate);

        return $snapshot;
    }
}
