<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\Bidaan;
use App\Models\ButiranAnggaran;
use App\Models\Kitaran;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\User;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Scope and source selection are shared with the existing Excel/report workflow. */
final class RumusanPdf
{
    public function __construct(private SkopEkstrak $scope, private AliranSemakanBidaan $workflow,
        private BidaanSemasa $current, private KatalogDefinisiAnggaran $catalogue, private RuangAnggaran $workspace,
        private KonteksEkstrakBidaan $export) {}

    public function candidates(User $actor, Kitaran $cycle, string $perspective): array
    {
        return collect($this->scope->candidates($actor,$cycle,$perspective))->sort(
            fn ($a,$b)=>($a['bid']->ptj->hierarchyKey()<=>$b['bid']->ptj->hierarchyKey())
                ?:($a['bid']->aktivitiKewangan->nama<=>$b['bid']->aktivitiKewangan->nama)
                ?:($a['bid']->id<=>$b['bid']->id))->all();
    }

    private function sealed(array $candidate): array
    {
        $bid=$candidate['bid'];
        $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)
            ->where('id',$candidate['submission']->id)->first();
        abort_unless($submission,409);
        $snapshot=$this->workflow->snapshot($submission);
        $identity=$snapshot['bidaan']??[];
        foreach (['id','kitaran_id','ptj_id','aktiviti_kewangan_id'] as $field) {
            if ((int)($identity[$field]??0)!==(int)$bid->{$field}) throw new DomainException('Identiti penghantaran tidak sah.');
        }
        return [$submission,$snapshot];
    }

    /** One option per actual active/available summary, MySTEP as its existing combined family. */
    public function options(array $candidate): array
    {
        $bid=$candidate['bid'];
        if ($candidate['draft']) {
            $ids=$bid->anggaran()->where('diaktifkan',true)->whereIn('rujukan_os_id',$candidate['refs'])->pluck('rujukan_os_id')->all();
        } else {
            [, $snapshot]=$this->sealed($candidate);
            $ids=array_intersect($candidate['refs'],array_column($snapshot['anggaran']??[],'rujukan_os_id'));
        }
        $options=[];
        foreach(RujukanOs::whereIn('id',$ids)->orderBy('kod_objek')->orderBy('butiran_perbelanjaan')->get() as $os) {
            $def=$this->catalogue->untuk($os,$bid,null,!$candidate['draft']);
            $code=(string)$os->kod_objek;
            $payroll=in_array($code,EkstrakGaji::CODES,true);
            $uniform=app(PakaianSeragamJik::class)->applies($bid,$os);
            // The JIK summary is whole-PTJ only and cannot be exported to a workplace-only scope.
            if ($uniform && $candidate['place']!==null) continue;
            if (!$payroll && !$uniform && !$def instanceof DefinisiMystep && !$def instanceof DefinisiLebihMasa
                && !app(RumusanSewaan::class)->supports($def) && app(RumusanPerbelanjaan::class)->specification($def)===null) continue;
            $key=$def instanceof DefinisiMystep?'mystep':(string)$os->id;
            $label=$key==='mystep'?'OS29000 · MySTEP':'OS'.$code.' · '.$os->label();
            if (!isset($options[$key])) $options[$key]=['label'=>$label,'refs'=>[],'payroll'=>$payroll];
            $options[$key]['refs'][]=$os->id;
        }
        return $options;
    }

    public function generate(User $actor, array $candidate, string $perspective, array $keys, string $reason): array
    {
        $bid=$candidate['bid'];
        $options=$this->options($candidate);
        abort_if(array_diff($keys,array_keys($options))!==[],403);
        $selected=array_intersect_key($options,array_flip($keys));
        $refs=collect($selected)->flatMap(fn($o)=>$o['refs'])->unique()->values()->all();
        $payroll=collect($selected)->contains('payroll',true);
        if ($candidate['draft'] && $candidate['payrollDetail'] && $payroll && $candidate['role']===Peranan::Superadmin && trim($reason)==='') {
            throw ValidationException::withMessages(['alasan'=>'Nyatakan alasan akses Superadmin bagi draf Gaji & Emolumen.']);
        }
        $objects=RujukanOs::whereIn('id',$refs)->get()->keyBy('id');
        $snap=null; $sealed=null; $submission=null;
        if (!$candidate['draft']) {
            [$submission,$sealed]=$this->sealed($candidate);
            $snap=$perspective==='muktamad'?$sealed:$this->current->project($bid,$submission,$sealed);
        }
        $sourceEstimates=$candidate['draft']?$bid->anggaran()->where('diaktifkan',true)->whereIn('rujukan_os_id',$refs)->get()->keyBy('rujukan_os_id'):
            collect($snap['anggaran'])->whereIn('rujukan_os_id',$refs)->keyBy('rujukan_os_id');
        $sections=[];
        if ($payroll) {
            $payRefs=collect($selected)->where('payroll',true)->flatMap(fn($o)=>$o['refs'])->values()->all();
            $result=$candidate['draft']?$this->export->draft($bid,$payRefs,$candidate['payrollDetail'],$candidate['place']):
                $this->export->submitted($bid,$submission,$payRefs,$perspective==='muktamad',$candidate['payrollDetail'],$candidate['place']);
            $sections[]=['title'=>'Gaji & Emolumen','kind'=>'payroll','summary'=>$result['payroll']['summary'],
                'codes'=>$result['selectedPayroll']];
        }
        foreach ($selected as $key=>$option) {
            if($option['payroll'])continue;
            $first=$objects[$option['refs'][0]];
            $definition=$this->catalogue->untuk($first,$bid,null,!$candidate['draft']);
            $uniform=app(PakaianSeragamJik::class);
            $expected=null;
            if ($uniform->applies($bid,$first)) {
                if ($candidate['draft']) {
                    abort_unless($candidate['place']===null && $uniform->canSeeHeadcount($actor,$bid),403);
                    $summary=$uniform->forBid($bid);
                } else {
                    $estimate=$sourceEstimates[$first->id];
                    $rows=$estimate['hasil_jik_pakaian']??[];
                    $summary=['rows'=>$rows,'total'=>$rows===[]?null:(string)$this->workflow->estimateAmount($estimate),'issue'=>$rows===[]?'Tiada hasil sah.':null];
                }
                $sections[]=['title'=>$option['label'],'kind'=>'uniform','summary'=>$summary];continue;
            }
            $sources=[];
            if ($candidate['draft']) {
                $sources=(function() use($actor,$bid,$option,$sourceEstimates) {
                    foreach($option['refs'] as $id) {
                        $estimate=$sourceEstimates[$id];
                        yield from $this->workspace->sources($actor,$bid,$estimate)->addSelect(['data_sumber','program_aktiviti_id'])->lazyById();
                    }
                })();
                $official=null;
            } else {
                $expected=BigDecimal::zero();
                foreach ($option['refs'] as $id) {
                    $estimate=$sourceEstimates[$id];
                    $frozen=collect($sealed['ekstrak']['rows'][(string)$estimate['id']]??[])->keyBy('source_id');
                    foreach($estimate['butiran']??[] as $row) {
                        $place=(int)$row['tempat_bertugas_id'];
                        if ($candidate['place']!==null && $place!==$candidate['place']) continue;
                        if ($bid->aktivitiKewangan->skopTerhad() && $place!==$bid->aktivitiKewangan->tempat_bertugas_terhad_id) continue;
                        $model=new ButiranAnggaran;
                        $model->forceFill(['tempat_bertugas_id'=>$place,'program_aktiviti_id'=>$row['program_aktiviti_id']??null,'data_sumber'=>(object)$row['data_sumber']]);
                        $outputs=$row['hasil']??[];
                        [$amount]=HasilRumusanSnapshot::amount($outputs);
                        if($amount!==null)$expected=$expected->plus($amount);
                        $model->setRelation('pdf_hasil',$outputs);
                        $label=$frozen[$row['id']]['cells'][2]??('Tempat Bertugas #'.$place);
                        $model->setRelation('tempatBertugas',(new TempatBertugas)->forceFill(['nama'=>$label]));
                        $sources[]=$model;
                    }
                }
                $official=fn($row)=>$row->getRelation('pdf_hasil');
            }
            if ($definition instanceof DefinisiMystep) {
                $kind='mystep';$summary=app(RumusanMystep::class)->aggregate($definition,$sources,$official);
            } elseif ($definition instanceof DefinisiLebihMasa) {
                $kind='overtime';$summary=app(RumusanLebihMasa::class)->aggregate($definition,$sources,$official);
            } elseif (app(RumusanSewaan::class)->supports($definition)) {
                $kind='grouped';$summary=app(RumusanSewaan::class)->aggregate($definition,$sources,$official);
            } else {
                $kind='grouped';$summary=app(RumusanPerbelanjaan::class)->aggregate($definition,$sources,$official);
            }
            if ($expected!==null && !$expected->isEqualTo($summary['total'])) throw new DomainException('Rumusan snapshot tidak dapat dipadankan.');
            $sections[]=['title'=>$option['label'],'kind'=>$kind,'summary'=>$summary];
        }
        return ['bid'=>$bid,'sections'=>$sections,'perspective'=>$perspective,
            'place'=>$candidate['place']===null?null:TempatBertugas::whereKey($candidate['place'])->where('ptj_id',$bid->ptj_id)->value('nama')];
    }
}
