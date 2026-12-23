<?php

namespace App\Services;

use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\Kitaran;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Active-cycle fixed OS12000 allowances. OS13000 and Elaun Lain remain manual. */
final class PenerbitanKadarElaun
{
    public function __construct(private RujukanKadarBerkongsi $reference, private KiraDrafGaji $calculator,
        private AliranSemakanBidaan $workflow) {}

    private function district(Bidaan $bid): string
    {
        return $bid->ptj->kategori === 'JPNT' ? 'Kuala Terengganu' : ($bid->ptj->daerah ?? '');
    }

    private function sum(array $totals, array $included): ?string
    {
        if ($included === []) { return null; }
        $amount = BigDecimal::zero();
        foreach ($included as $place) {
            if (($totals[$place]['os12000'] ?? null) === null) { return null; }
            $amount = $amount->plus($totals[$place]['os12000']);
        }
        return (string) $amount->toScale(2);
    }

    private function totals(Bidaan $bid, array $places, array $prior, array $next): array
    {
        $before = $after = $changes = [];
        $personnel = $this->reference->overrides('personnel', $bid->kitaran_id);
        foreach ($places as $id => $draft) {
            if (!is_array($draft) || !isset($draft['jik'], $draft['wizard'])) { continue; }
            $before[$id] = $this->calculator->kira($draft, $this->district($bid), $personnel, $prior);
            $after[$id] = $this->calculator->kira($draft, $this->district($bid), $personnel, $next);
            $old = $before[$id]['os12000']; $new = $after[$id]['os12000'];
            if ($old !== null && $new !== null && !BigDecimal::of($old)->isEqualTo($new)) {
                $changes[$id] = ['old'=>$old,'new'=>$new];
            }
        }
        return [$after, $changes];
    }

    public function preview(Kitaran $cycle, array $rate, string $amount): array
    {
        if ($rate['amount'] === $amount) {
            throw ValidationException::withMessages(['kadar'=>'Masukkan kadar yang berbeza daripada kadar semasa.']);
        }
        // Source-only rows are editable reference values, not new payroll entitlements.
        // A changed mapping/grade roster will change this branch and invalidate a stale preview.
        if (array_key_exists('mapped',$rate) && !$rate['mapped']) {
            $revision=DB::table(RujukanKadarBerkongsi::TABLE)->where('kitaran_id',$cycle->id)->where('keluarga','allowance')->max('id');
            return ['rate'=>$rate,'amount'=>$amount,'changes'=>[],'estimates'=>[],'bids'=>[],'draftUpdates'=>[],
                'fingerprint'=>hash('sha256',json_encode([$cycle->id,$rate['sourceKey'],$amount,$revision,'unmapped'],JSON_THROW_ON_ERROR))];
        }
        $prior = $this->reference->overrides('allowance', $cycle->id);
        $next = array_replace($prior, [$rate['sourceKey'] => $amount]);
        $bids = $estimates = $changes = $state = $draftUpdates = [];
        foreach (Bidaan::where('kitaran_id', $cycle->id)->with(['ptj','anggaran.rujukanOs'])->lazyById() as $bid) {
            $allowances = $bid->anggaran->filter(fn ($estimate) => RujukanKadarBerkongsi::family($estimate->rujukanOs) === 'allowance');
            if ($allowances->isEmpty()) { continue; }
            $saved = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->first();
            $state[$bid->id] = [$bid->semakan, $bid->status->value, $saved?->revision,
                $allowances->mapWithKeys(fn ($estimate) => [$estimate->id=>$estimate->semakan])->all()];
            $locked = in_array($bid->status, [StatusBidaan::DalamSemakan, StatusBidaan::Muktamad], true);
            $submission = $locked ? DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->orderByDesc('versi')->first() : null;
            $snapshot = $submission ? $this->workflow->snapshot($submission) : null;
            $state[$bid->id][] = $submission?->versi;
            if ($saved) {
                $draft = json_decode(Crypt::decryptString($saved->payload), true, flags: JSON_THROW_ON_ERROR);
                $totals = $draft['totals'] ?? [];
                $included = $draft['included'] ?? array_keys($totals);
                [, $workplaceChanges] = $this->totals($bid, array_intersect_key($draft, $totals), $prior, $next);
                if ($workplaceChanges !== []) {
                    foreach ($workplaceChanges as $place => $change) { $totals[$place]['os12000'] = $change['new']; }
                    $draftUpdates[$bid->id] = ['revision'=>(int)$saved->revision,'totals'=>$totals,
                        'amount'=>$this->sum($totals, $included),'targets'=>$allowances->modelKeys(),'estimates'=>$bid->anggaran->modelKeys()];
                    $bids[$bid->id] = true;
                    foreach ($allowances as $estimate) { $estimates[$estimate->id] = true; }
                }
                if (!$locked) {
                    foreach ($workplaceChanges as $place => $change) {
                        $changes[] = $change + ['id'=>$bid->id, 'label'=>'OS12000 / Bidaan #'.$bid->id.' / '.$place,
                            'ptj'=>$bid->ptj->nama,'status'=>$bid->status->value,
                            'active'=>$bid->diaktifkan && $allowances->contains('diaktifkan',true) && in_array((string)$place,array_map('strval',$included),true)];
                    }
                }
            }
            if ($locked && isset($snapshot['gaji']['workplaces'])) {
                $payroll = $snapshot['gaji'];
                [, $workplaceChanges] = $this->totals($bid, $payroll['workplaces'], $prior, $next);
                foreach ($workplaceChanges as $place => $change) {
                    if (!in_array((string)$place,array_map('strval',$payroll['included']),true)) { continue; }
                    $changes[] = $change + ['id'=>$bid->id,'label'=>'OS12000 / Bidaan #'.$bid->id.' / '.$place,
                        'ptj'=>$bid->ptj->nama,'status'=>$bid->status->value,'active'=>true];
                    $bids[$bid->id] = true;
                    foreach ($allowances as $estimate) { $estimates[$estimate->id] = true; }
                }
            }
        }
        $revision = DB::table(RujukanKadarBerkongsi::TABLE)->where('kitaran_id',$cycle->id)->where('keluarga','allowance')->max('id');
        return ['rate'=>$rate,'amount'=>$amount,'changes'=>$changes,'estimates'=>array_keys($estimates),'bids'=>array_keys($bids),
            'draftUpdates'=>$draftUpdates,'fingerprint'=>hash('sha256',json_encode([$cycle->id,$rate['sourceKey'],$amount,$revision,$state,$changes,$draftUpdates],JSON_THROW_ON_ERROR))];
    }

    public function currentSnapshot(Bidaan $bid, array $snapshot): array
    {
        $overrides = $this->reference->overrides('allowance', $bid->kitaran_id);
        $payroll = $snapshot['gaji'] ?? null;
        if ($overrides === [] || !isset($payroll['workplaces'],$payroll['included'])) { return $snapshot; }
        $salary = new KiraGajiAsas(app(RujukanJawatan::class));
        $allowance = new KiraElaunGaji;
        $matched = false;
        foreach (array_intersect_key($payroll['workplaces'], array_flip($payroll['included'])) as $draft) {
            foreach ($draft['wizard'] ?? [] as $row) {
                $vacant = (bool)$row['vacant'];
                $grade = $salary->gred($row['position'], $row['fields'][2] ?? null, $vacant);
                if ($grade === null) { continue; }
                $keys = $allowance->referenceKeys($grade,$this->district($bid),$vacant,$row['fields'][4] ?? null,$row['fields'][7] ?? null);
                if (array_intersect($keys,array_keys($overrides))) { $matched = true; }
            }
        }
        if (!$matched) { return $snapshot; }
        [$after] = $this->totals($bid,$payroll['workplaces'],[],$overrides);
        $amount = $this->sum($after,$payroll['included']);
        if ($amount === null) { return $snapshot; }
        foreach ($snapshot['anggaran'] as &$estimate) {
            if ($estimate['kod_os'] === '12000' && $estimate['amaun_gaji'] !== null) { $estimate['amaun_gaji'] = $amount; }
        }
        unset($estimate);
        return $snapshot;
    }
}
