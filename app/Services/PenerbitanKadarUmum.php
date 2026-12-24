<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Kitaran;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PenerbitanKadarUmum
{
    public function __construct(
        private RujukanKadarUmum $references,
        private KawalanPenyediaanKewangan $guard,
        private JejakAudit $audit,
        private KelengkapanAnggaran $completeness,
    ) {}

    public function preview(Kitaran $cycle, string $key, ?string $amount, string $label, bool $allowInactive = false): array
    {
        abort_unless($allowInactive || $cycle->id === RujukanKadarGlobal::VIRTUAL_CYCLE || $this->references->active($cycle->id), 409, 'Kitaran ini tidak mempunyai fasa aktif.');
        $before = $this->references->rows($cycle->id);
        $rate = $before[$key] ?? abort(404);
        abort_if(($rate['amount'] === null) !== ($amount === null), 422, 'Kadar manual ditetapkan dalam Butiran Anggaran.');
        if ($amount === $rate['amount'] && $label === $rate['label']) {
            throw ValidationException::withMessages(['label' => 'Tiada perubahan kepada rujukan.']);
        }

        $after = $before;
        $after[$key]['amount'] = $amount;
        $current = new DefinisiUmumBerkumpulan($cycle->tahun, $before);
        $revised = new DefinisiUmumBerkumpulan($cycle->tahun, $after);
        $oldRefs = $current->references();
        $newRefs = $revised->references();
        $changes = $estimates = $bids = [];
        $query = Anggaran::query()->with(['bidaan.ptj', 'rujukanOs'])
            ->whereHas('rujukanOs', fn ($os) => $os->where('kod_objek', '29000')
                ->where('butiran_perbelanjaan', PilihanOsProgram::IKTISAS))
            ->whereHas('bidaan', fn ($bid) => $bid->where('kitaran_id', $cycle->id));
        if ($amount !== $rate['amount']) {
            foreach ($query->lazyById() as $estimate) {
                $bid = $estimate->bidaan;
                foreach ($estimate->butiran()->lazyById() as $row) {
                    $source = $row->data_sumber;
                    [$old] = $this->completeness->semak($current, $source, $oldRefs);
                    [$new] = $this->completeness->semak($revised, $source, $newRefs);
                    if ($old === null || $new === null || BigDecimal::of($old)->isEqualTo($new)) {
                        continue;
                    }
                    $estimates[$estimate->id] = $estimate->semakan;
                    $bids[$bid->id] = $bid->semakan;
                    $changes[] = [
                        'id' => $row->id, 'revision' => $row->semakan, 'ptj' => $bid->ptj->nama,
                        'os' => $estimate->rujukanOs->butiran_perbelanjaan, 'status' => $bid->status->value,
                        'active' => $estimate->diaktifkan && $bid->diaktifkan, 'old' => $old, 'new' => $new,
                    ];
                }
            }
        }

        $state = [$cycle->id, array_column($before, 'revision'), $rate, $amount, $label, $estimates, $bids, $changes];

        return [
            'rate' => $rate, 'amount' => $amount, 'label' => $label, 'changes' => $changes,
            'estimates' => array_keys($estimates), 'bids' => array_keys($bids),
            'fingerprint' => hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)),
        ];
    }

    public function publish(int $cycleId, array $pending): void
    {
        DB::transaction(function () use ($cycleId, $pending) {
            $actor = $this->guard->actor();
            abort_unless($actor->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            $cycle = $this->guard->prepareLocks($cycleId);
            $result = $this->preview($cycle, $pending['key'], $pending['amount'], $pending['label'], (bool) ($pending['catchup'] ?? false));
            abort_unless($result['fingerprint'] === $pending['fingerprint'], 409,
                'Rujukan atau bidaan telah berubah. Semak impak semula.');

            $this->audit->jalankan(Peranan::Superadmin, function () use ($cycle, $pending, $result) {
                $id = DB::table(RujukanKadarUmum::TABLE)->insertGetId([
                    'global_rate_id' => $pending['global_rate_id'] ?? null,
                    'kitaran_id' => $cycle->id, 'padanan' => $pending['key'], 'kadar' => $pending['amount'],
                    'label' => $pending['label'], 'diterbitkan_pada' => now(),
                ]);
                Anggaran::whereKey($result['estimates'])->increment('semakan');
                Bidaan::whereKey($result['bids'])->increment('semakan');

                return new PeristiwaAudit(
                    'os29000.umum.reference.published', RujukanKadarUmum::TABLE, (string) $id,
                    ['kadar' => $result['rate']['amount'], 'label' => $result['rate']['label']],
                    ['padanan' => $pending['key'], 'kadar' => $pending['amount'], 'label' => $pending['label'],
                        'butiran' => array_map(fn ($r) => ['id' => $r['id'], 'sebelum' => $r['old'], 'selepas' => $r['new']], $result['changes'])],
                    alasan: $pending['reason'], wajibAlasan: true, kitaranId: $cycle->id,
                );
            });
        }, 3);
    }

    /** Project latest submitted inputs using current prices without changing the stored version. */
    public function currentSnapshot(Bidaan $bid, array $snapshot): array
    {
        $hasUmum = collect($snapshot['anggaran'])->contains(fn ($estimate) => $estimate['kod_os'] === '29000'
            && $estimate['tajuk_os'] === PilihanOsProgram::IKTISAS);
        if (! $hasUmum) {
            return $snapshot;
        }
        $rows = $this->references->rows($bid->kitaran_id);
        if (! array_filter(array_column($rows, 'revision'))) {
            return $snapshot;
        }
        $published = array_filter($rows, fn (array $row) => $row['revision'] !== null && $row['amount'] !== null);
        if ($published === []) {
            return $snapshot;
        }
        $definition = new DefinisiUmumBerkumpulan($bid->kitaran->tahun, $rows);
        $refs = $definition->references();
        foreach ($snapshot['anggaran'] as &$estimate) {
            if ($estimate['kod_os'] !== '29000' || $estimate['tajuk_os'] !== PilihanOsProgram::IKTISAS) {
                continue;
            }
            foreach ($estimate['butiran'] as &$row) {
                if ($row['hasil'] === []) {
                    continue;
                }
                $source = json_decode(json_encode($row['data_sumber'], JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
                [$amount] = $this->completeness->semak($definition, $source, $refs);
                if ($amount === null) {
                    continue;
                }
                $results = $definition->hasilRasmi($source, $amount);
                $components = $source->komponen ?? [$source];
                foreach ($row['hasil'] as $i => &$result) {
                    $projected = $results[$i] ?? null;
                    $part = $components[$i] ?? null;
                    if ($part === null || $part->kategori1 === null || $part->kategori2 === null) {
                        continue;
                    }
                    $ref = $definition->rowReference(get_object_vars($part));
                    $key = RujukanKadarUmum::key($part->kategori1, $part->kategori2, $ref['payment_grade'] ?? null);
                    if (isset($published[$key]) && $projected
                        && ($projected['data_output']['komponen_id'] ?? null) === ($result['data_output']['komponen_id'] ?? null)) {
                        $result['amaun'] = $projected['amaun'];
                    }
                }
                unset($result);
            }
            unset($row);
        }
        unset($estimate);

        return $snapshot;
    }
}
