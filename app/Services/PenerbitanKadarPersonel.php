<?php

namespace App\Services;

use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\Kitaran;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One KGT source for salary and BIPs; original submissions are never modified. */
final class PenerbitanKadarPersonel
{
    public function __construct(private RujukanKadarBerkongsi $reference, private KiraDrafGaji $calculator,
        private AliranSemakanBidaan $workflow) {}

    private function district(Bidaan $bid): string
    {
        return app(RujukanStrukturBerkitaran::class)->district($bid);
    }

    private function sum(array $totals, array $included): ?string
    {
        if ($included === []) {
            return null;
        }
        $amount = BigDecimal::zero();
        foreach ($included as $place) {
            if (($totals[$place]['os11000'] ?? null) === null) {
                return null;
            }
            $amount = $amount->plus($totals[$place]['os11000']);
        }

        return (string) $amount->toScale(2);
    }

    private function salaryChanges(Bidaan $bid, array $workplaces, array $prior, array $next): array
    {
        $before = $after = $changed = [];
        foreach ($workplaces as $id => $draft) {
            if (! is_array($draft) || ! isset($draft['jik'], $draft['wizard'])) {
                continue;
            }
            $before[$id] = $this->calculator->kira($draft, $this->district($bid), $prior);
            $after[$id] = $this->calculator->kira($draft, $this->district($bid), $next);
            // A partial workplace has no official amount and must remain incomplete.
            $old = $before[$id]['os11000'];
            $new = $after[$id]['os11000'];
            if ($old !== null && $new !== null && ! BigDecimal::of($old)->isEqualTo($new)) {
                $changed[$id] = ['old' => $old, 'new' => $new];
            }
        }

        return [$before, $after, $changed];
    }

    private function benefits(Bidaan $bid, array $prior, array $next): array
    {
        $direct = $this->reference->overrides('benefit', $bid->kitaran_id);

        return [new DefinisiFaedah($direct, $prior), new DefinisiFaedah($direct, $next)];
    }

    private function bipsKey(object $source): ?string
    {
        return ($source->definition ?? null) === DefinisiFaedah::VERSION && ($source->kategori1 ?? null) === DefinisiFaedah::BIPS
            && is_string($source->jawatan ?? null) && is_string($source->gred ?? null)
            ? RujukanJawatan::rateKey('kgt', $source->jawatan, $source->gred) : null;
    }

    private function overtimeKey(object $source): ?string
    {
        return ($source->definition ?? null) === DefinisiLebihMasa::VERSION && is_string($source->jawatan ?? null)
            && is_string($source->gred ?? null) ? RujukanJawatan::rateKey('median', $source->jawatan, $source->gred) : null;
    }

    private function overtimeDefinition(Bidaan $bid, array $row, array $rates): DefinisiLebihMasa
    {
        $source = (object) $row['data_sumber'];
        $programme = (int) ($row['program_aktiviti_id'] ?? 0);
        // A saved programme's exact source label and link are preserved in the
        // original snapshot; do not resolve a historical name from live records.
        $programmes = $programme > 0 && is_string($source->tujuan ?? null)
            && str_starts_with($source->tujuan, 'Program #'.$programme.' — ')
            ? [$source->tujuan => ['place' => (int) $row['tempat_bertugas_id']]] : [];

        return new DefinisiLebihMasa($bid->kitaran->tahun, $programmes, $rates);
    }

    public function preview(Kitaran $cycle, array $rate, string $amount): array
    {
        if ($rate['amount'] === $amount) {
            throw ValidationException::withMessages(['kadar' => 'Masukkan kadar yang berbeza daripada kadar semasa.']);
        }
        if ($rate['field'] === 'median' && BigDecimal::of($amount)->isZero()) {
            throw ValidationException::withMessages(['kadar' => 'Gaji median mesti melebihi RM0.00.']);
        }
        $prior = $this->reference->overrides('personnel', $cycle->id);
        $next = array_replace($prior, [$rate['sourceKey'] => $amount]);
        if ($rate['field']==='vu7_percent' && (BigDecimal::of($amount)->isZero() || BigDecimal::of($amount)->compareTo(100)>0)) {
            throw ValidationException::withMessages(['kadar'=>'Peratus KGT mesti lebih daripada 0 dan tidak melebihi 100.']);
        }
        if ($rate['field']==='vu7_kgm' && BigDecimal::of($amount)->isZero()) {
            throw ValidationException::withMessages(['kadar'=>'KGM mesti melebihi RM0.00.']);
        }
        if (in_array($rate['field'],['minimum','maximum','median'],true)) {
            $bounds=app(RujukanJawatan::class)->bounds($rate['job'],$rate['sourceGrade'],$next);
            if (!$bounds || BigDecimal::of($bounds['minimum'])->isZero() || BigDecimal::of($bounds['minimum'])->compareTo($bounds['median'])>0 || BigDecimal::of($bounds['median'])->compareTo($bounds['maximum'])>0) {
                throw ValidationException::withMessages(['kadar'=>'Gaji minimum, median dan maksimum mesti mengikut julat yang sah.']);
            }
        }

        $bids = $estimates = $changes = $state = $draftUpdates = [];
        foreach (Bidaan::where('kitaran_id', $cycle->id)->with(['ptj', 'anggaran.rujukanOs'])->lazyById() as $bid) {
            $salary = $bid->anggaran->filter(fn ($estimate) => $estimate->rujukanOs->kod_objek === '11000');
            $benefits = $bid->anggaran->filter(fn ($estimate) => RujukanKadarBerkongsi::identify(
                $estimate->rujukanOs->kod_objek, $estimate->rujukanOs->butiran_perbelanjaan) === 'benefit');
            $overtime = $bid->anggaran->filter(fn ($estimate) => (new DefinisiLebihMasa($bid->kitaran->tahun))->supports($estimate->rujukanOs));
            if ($salary->isEmpty() && $benefits->isEmpty() && $overtime->isEmpty()) {
                continue;
            }

            $saved = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->first();
            $state[$bid->id] = [$bid->semakan, $bid->status->value, $saved?->revision,
                $salary->merge($benefits)->merge($overtime)->mapWithKeys(fn ($estimate) => [$estimate->id => $estimate->semakan])->all()];
            $locked = in_array($bid->status, [StatusBidaan::DalamSemakan, StatusBidaan::Muktamad], true);
            $submission = $locked ? DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->orderByDesc('versi')->first() : null;
            $snapshot = $submission ? $this->workflow->snapshot($submission) : null;
            $state[$bid->id][] = $submission?->versi;

            if ($saved && $salary->isNotEmpty()) {
                $draft = json_decode(Crypt::decryptString($saved->payload), true, flags: JSON_THROW_ON_ERROR);
                $totals = $draft['totals'] ?? [];
                $workplaces = array_intersect_key($draft, $totals);
                [$before, $after, $workplaceChanges] = $this->salaryChanges($bid, $workplaces, $prior, $next);
                $included = $draft['included'] ?? array_keys($totals);
                if ($workplaceChanges !== []) {
                    foreach ($workplaceChanges as $place => $change) {
                        // Only update the already-calculated salary component.
                        $totals[$place]['os11000'] = $change['new'];
                    }
                    $draftUpdates[$bid->id] = ['revision' => (int) $saved->revision,
                        'totals' => $totals, 'amount' => $this->sum($totals, $included),
                        'targets' => $salary->modelKeys(), 'estimates' => $bid->anggaran->modelKeys()];
                    $bids[$bid->id] = true;
                    foreach ($salary as $estimate) {
                        $estimates[$estimate->id] = true;
                    }
                }
                if (! $locked) {
                    foreach ($workplaceChanges as $place => $change) {
                        $changes[] = $change + ['id' => $bid->id, 'label' => 'OS11000 / Bidaan #'.$bid->id.' / '.$place,
                            'ptj' => $bid->ptj->nama, 'status' => $bid->status->value,
                            'active' => $bid->diaktifkan && $salary->contains('diaktifkan', true) && in_array((string) $place, array_map('strval', $included), true)];
                    }
                }
            }

            if ($locked && $salary->isNotEmpty() && isset($snapshot['gaji']['workplaces'])) {
                $payroll = $snapshot['gaji'];
                [, , $workplaceChanges] = $this->salaryChanges($bid, $payroll['workplaces'], $prior, $next);
                foreach ($workplaceChanges as $place => $change) {
                    if (! in_array((string) $place, array_map('strval', $payroll['included']), true)) {
                        continue;
                    }
                    $changes[] = $change + ['id' => $bid->id, 'label' => 'OS11000 / Bidaan #'.$bid->id.' / '.$place,
                        'ptj' => $bid->ptj->nama, 'status' => $bid->status->value, 'active' => true];
                    $bids[$bid->id] = true;
                    foreach ($salary as $estimate) {
                        $estimates[$estimate->id] = true;
                    }
                }
            }

            if ($rate['field'] === 'median') {
                foreach ($overtime as $estimate) {
                    $rows = $locked
                        ? collect($snapshot['anggaran'] ?? [])->firstWhere('id', $estimate->id)['butiran'] ?? []
                        : $estimate->butiran()->get()->map(fn ($row) => ['id' => $row->id, 'data_sumber' => $row->data_sumber,
                            'tempat_bertugas_id' => $row->tempat_bertugas_id, 'program_aktiviti_id' => $row->program_aktiviti_id])->all();
                    foreach ($rows as $row) {
                        $source = (object) $row['data_sumber'];
                        if ($this->overtimeKey($source) !== $rate['sourceKey'] || ($locked && count($row['hasil']) !== 1)) {
                            continue;
                        }
                        $original = $this->overtimeDefinition($bid, $row, $prior);
                        $proposed = $this->overtimeDefinition($bid, $row, $next);
                        if (! $proposed->readable($source)) {
                            continue;
                        }
                        $old = $original->preview($source);
                        $new = $proposed->preview($source);
                        if ($old === null || $new === null || BigDecimal::of($old)->isEqualTo($new)) {
                            continue;
                        }
                        $changes[] = ['id' => $row['id'], 'label' => 'OS14000 / Butiran #'.$row['id'], 'ptj' => $bid->ptj->nama,
                            'status' => $bid->status->value, 'active' => $locked || ($bid->diaktifkan && $estimate->diaktifkan),
                            'old' => $old, 'new' => $new];
                        $estimates[$estimate->id] = $bids[$bid->id] = true;
                    }
                }
            }
            if ($rate['field'] !== 'kgt' || $benefits->isEmpty()) {
                continue;
            }
            [$original, $proposed] = $this->benefits($bid, $prior, $next);
            foreach ($benefits as $estimate) {
                $rows = $locked
                    ? collect($snapshot['anggaran'] ?? [])->firstWhere('id', $estimate->id)['butiran'] ?? []
                    : $estimate->butiran()->get()->map(fn ($row) => ['id' => $row->id, 'data_sumber' => $row->data_sumber])->all();
                foreach ($rows as $row) {
                    $source = (object) $row['data_sumber'];
                    if ($this->bipsKey($source) !== $rate['sourceKey'] || ! $proposed->readable($source)
                        || ($locked && count($row['hasil']) !== 1)) {
                        continue;
                    }
                    $old = $original->preview($source);
                    $new = $proposed->preview($source);
                    if ($old === null || $new === null || BigDecimal::of($old)->isEqualTo($new)) {
                        continue;
                    }
                    $changes[] = ['id' => $row['id'], 'label' => 'OS15000 / Butiran #'.$row['id'], 'ptj' => $bid->ptj->nama,
                        'status' => $bid->status->value, 'active' => $locked || ($bid->diaktifkan && $estimate->diaktifkan),
                        'old' => $old, 'new' => $new];
                    $estimates[$estimate->id] = $bids[$bid->id] = true;
                }
            }
        }

        $revision = DB::table(RujukanKadarBerkongsi::TABLE)->where('kitaran_id', $cycle->id)->where('keluarga', 'personnel')->max('id');

        return ['rate' => $rate, 'amount' => $amount, 'changes' => $changes,
            'estimates' => array_keys($estimates), 'bids' => array_keys($bids), 'draftUpdates' => $draftUpdates,
            'fingerprint' => hash('sha256', json_encode([$cycle->id, $rate['sourceKey'], $amount, $revision, $state, $changes, $draftUpdates], JSON_THROW_ON_ERROR))];
    }

    /** Called under the existing cycle lock, inside the publication audit transaction. */
    public function applyDrafts(array $updates): void
    {
        foreach ($updates as $bidId => $update) {
            $row = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bidId)->lockForUpdate()->first();
            abort_unless($row && (int) $row->revision === $update['revision'], 409);
            $draft = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
            $draft['totals'] = $update['totals'];
            $revision = $update['revision'] + 1;
            DB::table('draf_gaji_emolumen')->where('bidaan_id', $bidId)->update([
                'revision' => $revision, 'payload' => Crypt::encryptString(json_encode($draft, JSON_THROW_ON_ERROR)),
                'updated_at' => now(),
            ]);
            DB::table('hasil_gaji_anggaran')->whereIn('anggaran_id', $update['estimates'])
                ->where('semakan_draf', $update['revision'])->update(['semakan_draf' => $revision]);
            DB::table('hasil_gaji_anggaran')->whereIn('anggaran_id', $update['targets'])
                ->where('semakan_draf', $revision)->update(['amaun' => $update['amount']]);
        }
    }

    public function currentSnapshot(Bidaan $bid, array $snapshot): array
    {
        $overrides = $this->reference->overrides('personnel', $bid->kitaran_id);
        if ($overrides === []) {
            return $snapshot;
        }
        $payroll = $snapshot['gaji'] ?? null;
        $salaryAmount = null;
        if (isset($payroll['workplaces'], $payroll['included'])) {
            [, $after] = $this->salaryChanges($bid, $payroll['workplaces'], [], $overrides);
            // Reverting a published rate to its source value must update newer
            // snapshots as well; compare applicability, not only baseline delta.
            $salary = new KiraGajiAsas(app(RujukanJawatan::class));
            $matched = false;
            foreach (array_intersect_key($payroll['workplaces'], array_flip($payroll['included'])) as $draft) {
                foreach ($draft['wizard'] ?? [] as $row) {
                    $grade = $salary->gred($row['position'], $row['fields'][2] ?? null, (bool) $row['vacant']);
                    if ($grade === null) {
                        continue;
                    }
                    if (! $row['vacant'] && $grade === 'VU7') {
                        foreach (['vu7_percent', 'maximum', 'vu7_kgm'] as $field) {
                            if (isset($overrides[RujukanJawatan::rateKey($field, RujukanJawatan::VU7_JOB, 'VU7')])) {
                                $matched = true;
                                break;
                            }
                        }
                    } elseif (isset($overrides[RujukanJawatan::rateKey($row['vacant'] ? 'median' : 'kgt', $row['position'], $grade)])) {
                        $matched = true;
                    }
                }
            }
            if ($matched) {
                $salaryAmount = $this->sum($after, $payroll['included']);
            }
        }
        [, $effective] = $this->benefits($bid, [], $overrides);
        foreach ($snapshot['anggaran'] as &$estimate) {
            if ($estimate['kod_os'] === '11000' && $estimate['amaun_gaji'] !== null && $salaryAmount !== null) {
                $estimate['amaun_gaji'] = $salaryAmount;
            }
            if ($estimate['kod_os'] === '14000' && $estimate['tajuk_os'] === 'Bayaran Lebih Masa') {
                foreach ($estimate['butiran'] as &$row) {
                    $source = (object) $row['data_sumber'];
                    $key = $this->overtimeKey($source);
                    if ($key !== null && isset($overrides[$key]) && count($row['hasil']) === 1) {
                        $definition = $this->overtimeDefinition($bid, $row, $overrides);
                        if ($definition->readable($source) && ($amount = $definition->preview($source)) !== null) {
                            $row['hasil'][0]['amaun'] = $amount;
                        }
                    }
                }
                unset($row);
                continue;
            }
            if (RujukanKadarBerkongsi::identify($estimate['kod_os'], $estimate['tajuk_os']) !== 'benefit') {
                continue;
            }
            foreach ($estimate['butiran'] as &$row) {
                $source = (object) $row['data_sumber'];
                $key = $this->bipsKey($source);
                if ($key !== null && isset($overrides[$key]) && count($row['hasil']) === 1 && $effective->readable($source)) {
                    $amount = $effective->preview($source);
                    if ($amount !== null) {
                        $row['hasil'][0]['amaun'] = $amount;
                    }
                }
            }
            unset($row);
        }
        unset($estimate);

        return $snapshot;
    }
}
