<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\Kitaran;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** One canonical publication, atomically projected through the existing financial calculators. */
final class PenerbitanKadarGlobal
{
    public function __construct(
        private RujukanKadarGlobal $global,
        private KawalanPenyediaanKewangan $guard,
        private JejakAudit $audit,
        private PenerbitanKadarOs21000 $travel,
        private PenerbitanKadarUmum $umum,
        private PenerbitanKadarBerkongsi $shared,
    ) {}

    private function previewOne(Kitaran $cycle, string $family, string $key, ?string $amount, ?string $label): array
    {
        return match ($family) {
            'travel' => $this->travel->preview($cycle, $key, $amount, true),
            'umum' => $this->umum->preview($cycle, $key, $amount, $label, true),
            default => $this->shared->preview($cycle, $family, $key, $amount, true),
        };
    }

    private function matches(Kitaran $cycle, string $family, string $key, ?string $amount, ?string $label): bool
    {
        if ($family === 'travel') {
            $r = collect(app(RujukanKadarPerjalanan::class)->rows($cycle->id))
                ->first(fn ($r) => RujukanKadarPerjalanan::key($r) === $key);
            abort_unless($r && RujukanKadarPerjalanan::publishable($r), 404);
            return $r[3] === $amount;
        }
        $r = $family === 'umum'
            ? (app(RujukanKadarUmum::class)->rows($cycle->id)[$key] ?? abort(404))
            : (app(RujukanKadarBerkongsi::class)->rows($family, $cycle->id, $cycle->tahun)[$key] ?? null);
        if ($r === null && $family === 'raw') { return false; }
        abort_unless($r !== null, 404);

        return $r['amount'] === $amount && ($family !== 'umum' || $r['label'] === $label);
    }

    private function applyOne(Kitaran $cycle, array $pending, array $result, int $globalId): void
    {
        $p = array_replace($pending, ['fingerprint' => $result['fingerprint'], 'global_rate_id' => $globalId, 'catchup' => true]);
        match ($p['family']) {
            'travel' => $this->travel->publish($cycle->id, $p),
            'umum' => $this->umum->publish($cycle->id, $p),
            default => $this->shared->publish($cycle->id, $p),
        };
    }

    private function amountTotals(array $changes): array
    {
        $old = BigDecimal::zero();
        $new = BigDecimal::zero();
        foreach ($changes as $row) {
            $old = $old->plus($row['old']);
            $new = $new->plus($row['new']);
        }
        return ['old' => (string) $old->toScale(2), 'new' => (string) $new->toScale(2),
            'delta' => (string) $new->minus($old)->toScale(2)];
    }

    public function preview(string $family, string $key, ?string $amount, ?string $label = null): array
    {
        $canonical = $this->previewOne(RujukanKadarGlobal::context(), $family, $key, $amount, $label);
        $changes = $bids = $estimates = $summaries = $applications = $fingerprints = [];
        $cycles = $this->global->participatingCycles();
        $active = app(PembukaanFasa::class);
        foreach ($cycles as $cycle) {
            if ($this->matches($cycle, $family, $key, $amount, $label)) {
                $fingerprints[$cycle->id] = ['same', $cycle->tahun];
                $summaries[] = ['tahun' => $cycle->tahun, 'active' => $active->kitaranAktif($cycle->id),
                    'count' => 0, 'bids' => 0] + $this->amountTotals([]);
                continue;
            }
            $r = $this->previewOne($cycle, $family, $key, $amount, $label);
            $applications[$cycle->id] = $r;
            $fingerprints[$cycle->id] = [$cycle->tahun, $r['fingerprint']];
            foreach ($r['changes'] as $row) { $changes[] = ['tahun' => $cycle->tahun] + $row; }
            $bids = array_merge($bids, $r['bids']);
            $estimates = array_merge($estimates, $r['estimates']);
            $summaries[] = ['tahun' => $cycle->tahun, 'active' => $active->kitaranAktif($cycle->id),
                'count' => count($r['changes']), 'bids' => count($r['bids'])] + $this->amountTotals($r['changes']);
        }
        $future = array_map(fn ($c) => $c->id, $this->global->futureEmptyCycles());
        $fingerprint = hash('sha256', json_encode([
            $family, $key, $amount, $label, DB::table(RujukanKadarGlobal::TABLE)->max('id'),
            $canonical['rate'], $fingerprints, $summaries, $future,
        ], JSON_THROW_ON_ERROR));
        return array_replace($canonical, [
            'changes' => $changes, 'bids' => $bids, 'estimates' => $estimates, 'cycles' => $summaries,
            'applications' => $applications, 'future' => $future, 'totals' => $this->amountTotals($changes),
            'fingerprint' => $fingerprint,
        ]);
    }

    public function publish(int $selectedCycle, array $pending): void
    {
        DB::transaction(function () use ($selectedCycle, $pending) {
            $actor = $this->guard->actor();
            abort_unless($actor->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            $this->global->lock();
            if ($selectedCycle !== RujukanKadarGlobal::VIRTUAL_CYCLE) {
                abort_unless(app(PembukaanFasa::class)->kitaranAktif($selectedCycle), 409, 'Kitaran ini tidak mempunyai fasa aktif.');
            }

            // All cycle and phase mutations take the same transaction-wide lock.
            $cycles = Kitaran::orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $result = $this->preview($pending['family'], $pending['key'], $pending['amount'], $pending['label'] ?? null);
            abort_unless(hash_equals($result['fingerprint'], $pending['fingerprint']), 409,
                'Kadar, Kitaran atau bidaan telah berubah. Semak impak semula.');
            $this->audit->jalankan(Peranan::Superadmin, function () use ($pending, $result, $cycles) {
                $family = $pending['family'];
                $key = in_array($family, ['travel','umum'], true) ? $pending['key'] : $result['rate']['sourceKey'];
                $prior = $this->global->familyRows($family)->get($key);
                $id = DB::table(RujukanKadarGlobal::TABLE)->insertGetId([
                    'keluarga' => $family, 'padanan' => $key, 'kadar' => $pending['amount'],
                    'label' => $pending['label'] ?? null, 'sebelum_id' => $prior?->id,
                    'diterbitkan_pada' => now(),
                ]);
                foreach ($result['applications'] as $cycleId => $r) {
                    // The global fingerprint was verified; each existing service rechecks its own cycle under lock.
                    $this->applyOne($cycles[$cycleId], array_diff_key($pending, ['fingerprint' => true]), $r, $id);
                }
                $inherited = [];
                foreach ($result['future'] as $cycleId) {
                    $versions = $this->global->inheritEmpty($cycles[$cycleId]);
                    if ($versions) { $inherited[$cycleId] = $versions; }
                }

                return new PeristiwaAudit('global.rate.published', RujukanKadarGlobal::TABLE, (string) $id,
                    ['id' => $prior?->id, 'kadar' => $family === 'travel' ? $result['rate'][3] : $result['rate']['amount']],
                    ['keluarga' => $family, 'padanan' => $key, 'kadar' => $pending['amount'],
                        'label' => $pending['label'] ?? null, 'kitaran' => array_keys($result['applications']),
                        'warisan' => $inherited, 'impak' => $result['cycles']],
                    alasan: $pending['reason'], wajibAlasan: true);
            });
        }, 3);
    }

    private function inputForVersion(object $version, string $reason): array
    {
        $family = $version->keluarga;
        return ['family' => $family,
            'key' => in_array($family, ['travel','umum'], true) ? $version->padanan : hash('sha256', $version->padanan),
            'amount' => $version->kadar, 'label' => $version->label, 'reason' => $reason];
    }

    /** Catch-up is reviewed before reopening; dry run rolls back all projections, audit and draft updates. */
    private function catchUpSequence(Kitaran $cycle, string $reason): array
    {
        $steps = $changes = [];
        foreach ($this->global->pendingForCycle($cycle->id) as $version) {
            $p = $this->inputForVersion($version, $reason);
            if ($this->matches($cycle, $p['family'], $p['key'], $p['amount'], $p['label'])) {
                continue;
            }
            $r = $this->previewOne($cycle, $p['family'], $p['key'], $p['amount'], $p['label']);
            $steps[] = ['id' => $version->id, 'family' => $version->keluarga,
                'label' => $p['family'] === 'travel' ? implode(' / ', array_slice($r['rate'], 0, 3)) : $r['rate']['label'],
                'count' => count($r['changes'])] + $this->amountTotals($r['changes']);
            array_push($changes, ...$r['changes']);
            $this->applyOne($cycle, $p, $r, $version->id);
            // A projected revision is required for read paths to reflect previously-approved rates.
        }
        return ['steps' => $steps, 'totals' => $this->amountTotals($changes), 'changes' => $changes];
    }

    public function catchUpPreview(Kitaran $cycle): array
    {
        if (!$cycle->bidaan()->exists() || $this->global->pendingForCycle($cycle->id) === []) {
            return ['steps' => [], 'fingerprint' => null, 'totals' => $this->amountTotals([])];
        }
        // A nested PostgreSQL savepoint keeps underlying publication and financial state unchanged.
        // No external work is performed by the reused publication services.
        return DB::transaction(function () use ($cycle) {
            $actor = $this->guard->actor();
            abort_unless($actor->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            $this->global->lock();
            Kitaran::whereKey($cycle->id)->lockForUpdate()->firstOrFail();
            $baseline = [
                DB::table(RujukanKadarGlobal::TABLE)->max('id'),
                $cycle->bidaan()->orderBy('id')->get(['id','semakan','status'])->toArray(),
                ...array_map(fn ($table) => DB::table($table)->where('kitaran_id', $cycle->id)->max('id'),
                    ['penerbitan_kadar_os21000', RujukanKadarUmum::TABLE, RujukanKadarBerkongsi::TABLE]),
            ];
            DB::beginTransaction();
            try {
                $result = $this->catchUpSequence($cycle, 'Pratonton penyelarasan Rujukan global (tidak diterbitkan).');
            } finally {
                DB::rollBack();
            }
            $fingerprint = hash('sha256', json_encode([$baseline, $result['steps'], $result['changes']], JSON_THROW_ON_ERROR));
            return $result + ['fingerprint' => $fingerprint];
        });
    }

    public function catchUp(Kitaran $cycle, ?string $fingerprint, string $reason): void
    {
        if (!$cycle->bidaan()->exists()) {
            $this->global->inheritEmpty($cycle);
            return;
        }
        $preview = $this->catchUpPreview($cycle);
        if ($preview['fingerprint'] === null) { return; }
        abort_unless($fingerprint !== null && hash_equals($preview['fingerprint'], $fingerprint), 409,
            'Rujukan global telah berubah. Semak impak penyelarasan sebelum membuka Fasa.');
        $this->catchUpSequence($cycle, 'Penyelarasan Rujukan global semasa pembukaan Fasa: '.mb_substr($reason,0,930));
    }
}
