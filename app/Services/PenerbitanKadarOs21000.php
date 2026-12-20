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

    public function preview(Kitaran $cycle, string $key, string $amount): array
    {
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
        $query = Anggaran::query()->with(['bidaan.kitaran', 'bidaan.aktivitiKewangan', 'bidaan.ptj', 'rujukanOs'])
            ->whereHas('rujukanOs', fn ($os) => $os->where('kod_objek', '21000')->where('dikecualikan', false))
            ->whereHas('bidaan', fn ($bid) => $bid->where('kitaran_id', $cycle->id)
                ->whereIn('status', [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan]));
        foreach ($query->lazyById() as $estimate) {
            $bid = $estimate->bidaan;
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
                        'active' => $estimate->diaktifkan && $bid->diaktifkan,
                        'old' => $old, 'new' => $new,
                    ];
                }
            }
        }

        $state = [$cycle->id, $key, $rate[3], $rate[4] ?? null, $amount, $estimates, $bids, $changes];

        return [
            'rate' => $rate, 'amount' => $amount, 'changes' => $changes,
            'estimates' => array_keys($affectedEstimates), 'bids' => array_keys($affectedBids),
            'fingerprint' => hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)),
        ];
    }

    public function publish(int $cycleId, array $pending): void
    {
        DB::transaction(function () use ($cycleId, $pending) {
            $actor = $this->guard->actor();
            abort_unless($actor->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            $cycle = $this->guard->prepareLocks($cycleId);
            $result = $this->preview($cycle, $pending['key'], $pending['amount']);
            abort_unless($result['fingerprint'] === $pending['fingerprint'], 409,
                'Kadar atau draf telah berubah. Semak impak semula sebelum menerbitkan kadar.');

            $this->audit->jalankan(Peranan::Superadmin, function () use ($cycle, $pending, $result) {
                $id = DB::table('penerbitan_kadar_os21000')->insertGetId([
                    'kitaran_id' => $cycle->id, 'padanan' => $pending['key'], 'kadar' => $pending['amount'],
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
