<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Kitaran;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PenerbitanKadarOs21000
{
    public function __construct(
        private RujukanKadarPerjalanan $reference,
        private KatalogDefinisiAnggaran $catalogue,
        private KawalanPenyediaanKewangan $guard,
        private JejakAudit $audit,
    ) {}

    public function preview(Kitaran $cycle, string $key, string $amount, bool $allowInactive = false): array
    {
        abort_unless($allowInactive || $cycle->id === RujukanKadarGlobal::VIRTUAL_CYCLE || $this->reference->active($cycle->id), 409, 'Kitaran ini tidak mempunyai fasa aktif.');
        $before = $this->reference->rows($cycle->id);
        $index = array_search($key, array_map(RujukanKadarPerjalanan::key(...), $before), true);
        abort_if($index === false || !RujukanKadarPerjalanan::publishable($before[$index]), 404);
        $rate = $before[$index];
        if ($amount === $rate[3]) {
            throw ValidationException::withMessages(['kadar' => 'Masukkan kadar yang berbeza daripada kadar semasa.']);
        }

        $after = $before;
        $after[$index][3] = $amount;
        $changes = [];
        $estimates = [];
        $bids = [];
        $affectedEstimates = [];
        $affectedBids = [];
        $locked = [];
        $query = Anggaran::query()->with(['bidaan.kitaran', 'bidaan.aktivitiKewangan', 'bidaan.ptj', 'rujukanOs'])
            ->whereHas('rujukanOs', fn ($os) => $os->where('kod_objek', '21000')->where('dikecualikan', false))
            ->whereHas('bidaan', fn ($bid) => $bid->where('kitaran_id', $cycle->id));
        foreach ($query->lazyById() as $estimate) {
            $bid = $estimate->bidaan;
            if (in_array($bid->status, [StatusBidaan::DalamSemakan, StatusBidaan::Muktamad], true)) {
                $locked[$bid->id] = $bid;

                continue;
            }
            $current = $this->catalogue->untuk($estimate->rujukanOs, $bid, $before);
            if ($current === null) {
                continue;
            }
            $revised = $this->catalogue->untuk($estimate->rujukanOs, $bid, $after);
            $estimates[$estimate->id] = $estimate->semakan;
            $bids[$bid->id] = $bid->semakan;
            foreach ($estimate->butiran()->lazyById() as $row) {
                if (!$current->readable($row->data_sumber)) {
                    continue;
                }
                $old = $current->preview($row->data_sumber);
                $new = $revised->preview($row->data_sumber);
                if ($old !== null && $new !== null && !BigDecimal::of($old)->isEqualTo($new)) {
                    $affectedEstimates[$estimate->id] = true;
                    $affectedBids[$bid->id] = true;
                    $changes[] = [
                        'id' => $row->id, 'ptj' => $bid->ptj->nama,
                        'os' => $estimate->rujukanOs->butiran_perbelanjaan,
                        'active' => $estimate->diaktifkan && $bid->diaktifkan, 'status' => $bid->status,
                        'old' => $old, 'new' => $new,
                    ];
                }
            }
        }

        foreach ($locked as $bid) {
            $submission = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->orderByDesc('versi')->first();
            if ($submission === null) {
                continue;
            }

            $snapshot = app(AliranSemakanBidaan::class)->snapshot($submission);
            $pinned = $submission->penerbitan_kadar_os21000_id === null ? null : (int) $submission->penerbitan_kadar_os21000_id;
            $current = $this->currentSnapshot($bid, $pinned, $snapshot);
            $proposed = $this->currentSnapshot($bid, $pinned, $snapshot, ['key' => $key, 'amount' => $amount]);
            $bids[$bid->id] = [$bid->semakan, $bid->status->value, $submission->id];
            foreach ($proposed['anggaran'] as $i => $estimate) {
                if ($estimate['kod_os'] !== '21000') {
                    continue;
                }
                foreach ($estimate['butiran'] as $j => $row) {
                    if (count($row['hasil']) !== 1) {
                        continue;
                    }
                    $old = (string) $current['anggaran'][$i]['butiran'][$j]['hasil'][0]['amaun'];
                    $new = (string) $row['hasil'][0]['amaun'];
                    if (BigDecimal::of($old)->isEqualTo($new)) {
                        continue;
                    }
                    $affectedEstimates[$estimate['id']] = true;
                    $affectedBids[$bid->id] = true;
                    $changes[] = [
                        'id' => $row['id'], 'ptj' => $bid->ptj->nama, 'os' => $estimate['tajuk_os'],
                        'active' => true, 'status' => $bid->status, 'old' => $old, 'new' => $new,
                    ];
                }
            }
        }

        $publicationVersion = DB::table('penerbitan_kadar_os21000')->where('kitaran_id', $cycle->id)->max('id');
        $state = [$cycle->id, $publicationVersion, $key, $rate[3], $amount, $estimates, $bids, $changes];

        return [
            'rate' => $rate, 'amount' => $amount, 'changes' => $changes,
            'estimates' => array_keys($affectedEstimates), 'bids' => array_keys($affectedBids),
            'fingerprint' => hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)),
        ];
    }

    /** Apply only eligible post-submission publications to a copy of the immutable inputs. */
    public function currentSnapshot(Bidaan $bid, ?int $pinned, array $snapshot, ?array $proposed = null): array
    {
        if (! collect($snapshot['anggaran'])->contains('kod_os', '21000')) {
            return $snapshot;
        }
        [$rates, $eligibleIds] = $this->reference->forSubmitted($bid->kitaran_id, $pinned, $proposed);
        if ($eligibleIds === []) {
            return $snapshot;
        }

        $travel = new DefinisiPerjalanan($bid->kitaran->tahun, $rates);
        $transfer = new DefinisiPertukaran($rates);
        foreach ($snapshot['anggaran'] as &$estimate) {
            if ($estimate['kod_os'] !== '21000') {
                continue;
            }
            foreach ($estimate['butiran'] as &$row) {
                if (count($row['hasil']) !== 1) {
                    continue;
                }
                $source = json_decode(json_encode($row['data_sumber'], JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
                $definition = match ($source->definition ?? null) {
                    DefinisiPerjalanan::VERSION, TuntutanPerjalananBerkumpulan::VERSION => $travel,
                    DefinisiPertukaran::VERSION => $transfer,
                    default => null,
                };
                if ($definition === null || ! $definition->readable($source)) {
                    continue;
                }
                $amount = $definition->preview($source);
                if ($amount === null) {
                    continue;
                }
                $result = $definition->hasilRasmi($source, $amount)[0];
                if (in_array($result['data_output']['penerbitan_kadar_id'] ?? null, $eligibleIds, true)) {
                    $row['hasil'][0]['amaun'] = $result['amaun'];
                }
            }
            unset($row);
        }
        unset($estimate);

        return $snapshot;
    }

    public function publish(int $cycleId, array $pending): void
    {
        DB::transaction(function () use ($cycleId, $pending) {
            $actor = $this->guard->actor();
            abort_unless($actor->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            $cycle = $this->guard->prepareLocks($cycleId);
            $result = $this->preview($cycle, $pending['key'], $pending['amount'], (bool) ($pending['catchup'] ?? false));
            abort_unless($result['fingerprint'] === $pending['fingerprint'], 409,
                'Kadar atau bidaan telah berubah. Semak impak semula sebelum menerbitkan kadar.');

            $this->audit->jalankan(Peranan::Superadmin, function () use ($cycle, $pending, $result) {
                $id = DB::table('penerbitan_kadar_os21000')->insertGetId([
                    'global_rate_id' => $pending['global_rate_id'] ?? null,
                    'kitaran_id' => $cycle->id, 'padanan' => $pending['key'], 'kadar' => $pending['amount'],
                    'kemas_kini_bidaan' => true,
                    'diterbitkan_pada' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP'),
                ]);
                // Invalidate open financial editors that still show the previous reference.
                Anggaran::whereKey($result['estimates'])->increment('semakan');
                Bidaan::whereKey($result['bids'])->increment('semakan');

                return new PeristiwaAudit(
                    'os21000.rate.published', 'penerbitan_kadar_os21000', (string) $id,
                    ['kadar' => $result['rate'][3], 'penerbitan' => $result['rate'][4] ?? null],
                    ['padanan' => $pending['key'], 'kadar' => $pending['amount'], 'butiran' => array_map(
                        fn ($row) => ['id' => $row['id'], 'sebelum' => $row['old'], 'selepas' => $row['new']],
                        $result['changes'],
                    )],
                    alasan: $pending['reason'], wajibAlasan: true, kitaranId: $cycle->id,
                );
            });
        }, 3);
    }
}
