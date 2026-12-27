<?php

namespace App\Services;

use App\Models\Bidaan;
use App\Models\ProgramAktiviti;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Read-side source projection shared by workbook generation and future sealed submission context. */
final class KonteksEkstrakBidaan
{
    public function __construct(private PerbelanjaanColumns $columns,private EkstrakGaji $payroll,
        private KatalogDefinisiAnggaran $catalogue,private KelengkapanAnggaran $completeness,
        private PakaianSeragamJik $uniform,private AliranSemakanBidaan $workflow,private BidaanSemasa $current) {}

    public function programmes(Bidaan $bid,?int $workplace=null): array
    {
        $result=[];
        foreach (ProgramAktiviti::where('bidaan_id',$bid->id)->where('ptj_id',$bid->ptj_id)
            ->when($workplace!==null,fn($query)=>$query->where('tempat_bertugas_id',$workplace))
            ->with(['tempatBertugas','teras','strategi','prakarsa','bilangan'])->orderBy('id')->get() as $p) {
            $head=['jemputan'=>BigDecimal::zero(),'peserta'=>BigDecimal::zero()];
            foreach($p->bilangan as $count) $head[$count->kumpulan]=$head[$count->kumpulan]->plus($count->bilangan);
            $result[(string)$p->id]=['id'=>$p->id,'place_id'=>$p->tempat_bertugas_id,'place'=>$p->tempatBertugas?->nama,
                'nama'=>$p->nama,'jenis'=>$p->jenis,'kategori'=>$p->kategori,'peringkat'=>$p->peringkat,'kaedah'=>$p->kaedah,
                'mula'=>$p->tarikh_mula?->toDateString(),'tamat'=>$p->tarikh_tamat?->toDateString(),
                'teras'=>$p->teras?->tajuk,'strategi'=>$p->strategi?->tajuk,'prakarsa'=>$p->prakarsa?->tajuk,
                'jemputan'=>(string)$head['jemputan'],'peserta'=>(string)$head['peserta'],
                'refs'=>array_map('intval',$p->os_terpilih??[]),'note'=>null];
        }
        return $result;
    }

    private function places(Bidaan $bid): array
    {
        return TempatBertugas::where('ptj_id',$bid->ptj_id)->pluck('nama','id')->all();
    }

    /** Capture only after the genuine submission financial snapshot is constructed.
     *  No modifying a previous sealed version and no change to the financial content hash.
     */
    public function freeze(Bidaan $bid,array $snapshot): array
    {
        $bid->loadMissing(['ptj','aktivitiKewangan','kitaran']);
        $programme=$this->programmes($bid);$places=$this->places($bid);
        $objects=RujukanOs::whereIn('id',array_column($snapshot['anggaran'],'rujukan_os_id'))->get()->keyBy('id');
        $rows=[];$amounts=[];
        foreach($snapshot['anggaran'] as $estimate) {
            $code=(string)$estimate['kod_os'];
            if(in_array($code,EkstrakGaji::CODES,true)) { $amounts[$code]=$estimate['amaun_gaji']??null;continue; }
            $ref=$objects[$estimate['rujukan_os_id']]??null;
            $definition=$ref?$this->catalogue->untuk($ref,$bid):null;
            $rows[(string)$estimate['id']]=$this->estimateRows($bid,$estimate,$places,$programme,$definition);
        }
        return ['version'=>1,'ptj'=>$bid->ptj->nama,'kod_ptj'=>$bid->ptj->kod_ptj,
            'activity'=>$bid->aktivitiKewangan->nama,'programmes'=>$programme,'rows'=>$rows,
            'payroll'=>$this->payroll->capture($bid,$snapshot['gaji']??null,$amounts)];
    }

    /** Project authoritative source amounts with no draft mutation or official-result writes. */
    public function draft(Bidaan $bid,array $refIds,bool $payrollDetail=true,?int $workplace=null,bool $programmesOnly=false): array
    {
        $bid->loadMissing(['ptj','aktivitiKewangan','kitaran']);
        $estimates=$bid->anggaran()->where('diaktifkan',true)->whereIn('rujukan_os_id',$refIds)
            ->with('rujukanOs')->orderBy('id')->get();
        $saved=$programmesOnly?null:DB::table('draf_gaji_emolumen')->where('bidaan_id',$bid->id)->first();
        $payrollAmounts=$programmesOnly?collect():DB::table('hasil_gaji_anggaran')->whereIn('anggaran_id',$estimates->modelKeys())
            ->where('semakan_draf',$saved?->revision)->get()->keyBy('anggaran_id');
        $payrollSource=null;$workplaceAmounts=[];
        if($payrollDetail&&$saved&&$payrollAmounts->isNotEmpty()) {
            $stored=json_decode(Crypt::decryptString($saved->payload),true,flags:JSON_THROW_ON_ERROR);
            $keys=$stored['included']??array_keys($stored['totals']??[]);
            if($workplace!==null) {
                $keys=array_values(array_filter($keys,fn($key)=>(string)$key===(string)$workplace));
                $workplaceAmounts=$stored['totals'][(string)$workplace]??[];
            }
            $payrollSource=['included'=>$keys,'workplaces'=>array_intersect_key($stored,array_flip($keys))];
        }
        $programme=$this->programmes($bid,$workplace);$places=$this->places($bid);
        $results=[];$amounts=[];$notes=[];
        foreach($estimates as $estimate) {
            $code=(string)$estimate->rujukanOs->kod_objek;
            if(in_array($code,EkstrakGaji::CODES,true)) {
                if($programmesOnly)continue;
                $amounts[$code]=$workplace!==null?(isset($payrollAmounts[$estimate->id])?($workplaceAmounts['os'.$code]??null):null):($payrollAmounts[$estimate->id]->amaun??null);
                continue;
            }
            $definition=$this->catalogue->untuk($estimate->rujukanOs,$bid);
            if(!$definition) {
                $notes[]='Definisi OS tidak tersedia: '.$estimate->rujukanOs->butiran_perbelanjaan;
                if($workplace===null)$results[(string)$estimate->id]=[$this->missing($bid,$estimate,'Definisi OS tidak tersedia.')];
                continue;
            }
            $snapshot=['id'=>$estimate->id,'rujukan_os_id'=>$estimate->rujukan_os_id,'kod_os'=>$code,
                'tajuk_os'=>$estimate->rujukanOs->butiran_perbelanjaan,'amaun_gaji'=>null,'butiran'=>[]];
            if($this->uniform->applies($bid,$estimate->rujukanOs)) {
                if($programmesOnly)continue;
                if($workplace!==null) { $notes[]='Hasil JIK seluruh PTJ di luar skop Tempat Bertugas.';continue; }
                $derived=$this->uniform->fromDraft($saved,$this->uniform->ratesFor($bid));
                $snapshot['hasil_jik_pakaian']=$derived['rows'];
                if($derived['issue']!==null) $notes[]='Pakaian seragam: '.$derived['issue'];
            } else {
                $refs=$definition->references();
                foreach($estimate->butiran()->where('ptj_id',$bid->ptj_id)->when($programmesOnly,fn($query)=>$query->whereNotNull('program_aktiviti_id'))->when($workplace!==null,fn($query)=>$query->where('tempat_bertugas_id',$workplace))->lazyById() as $source) {
                    [$amount,$issue]=$this->completeness->semak($definition,$source->data_sumber,$refs);
                    $outputs=$issue!==null?[]:$definition->hasilRasmi($source->data_sumber,$amount);
                    if($issue!==null) $notes[]='Butiran tidak lengkap: OS'.$code.' #'.$source->id;
                    if($issue===null) {
                        $total=BigDecimal::zero();
                        foreach($outputs as $output) $total=$total->plus($output['amaun']);
                        if($outputs===[]||!$total->isEqualTo($amount)) throw new DomainException('Hasil OS'.$code.' tidak dapat dipadankan.');
                    }
                    $snapshot['butiran'][]=['id'=>$source->id,'tempat_bertugas_id'=>$source->tempat_bertugas_id,
                        'program_aktiviti_id'=>$source->program_aktiviti_id,
                        'data_sumber'=>json_decode(json_encode($source->data_sumber,JSON_THROW_ON_ERROR),true,flags:JSON_THROW_ON_ERROR),
                        'hasil'=>$outputs,'incomplete'=>$issue!==null];
                }
            }
            if($snapshot['butiran']===[]&&empty($snapshot['hasil_jik_pakaian'])) $notes[]='Tiada hasil sah OS'.$code.' bagi Anggaran #'.$estimate->id;
            $results[(string)$estimate->id]=$this->estimateRows($bid,$snapshot,$places,$programme,$definition);
            if($workplace===null&&$results[(string)$estimate->id]===[]) {
                $results[(string)$estimate->id]=[$this->missing($bid,$estimate,'Tiada hasil sah. Amaun kosong bukan sifar.')];
            }
        }
        return ['ptj'=>$bid->ptj->nama,'kod_ptj'=>$bid->ptj->kod_ptj,'activity'=>$bid->aktivitiKewangan->nama,
            'rows'=>$results,'programmes'=>$programme,'payroll'=>$programmesOnly?[]:($payrollDetail?$this->payroll->capture($bid,$payrollSource,$amounts):$this->payroll->aggregateOnly($amounts)),
            'notes'=>$notes,'version'=>'Draf '.$bid->semakan,'selectedPayroll'=>array_keys($amounts)];
    }

    /** Original sealed exports are used for final; the same existing read-side repricing projection
     *  used by Analisis is used for submitted current. Legacy missing metadata stays explicitly absent.
     */
    public function submitted(Bidaan $bid,object $submission,array $refIds,bool $original,bool $payrollDetail=true,?int $workplace=null): array
    {
        $bid->loadMissing(['ptj','aktivitiKewangan','kitaran']);
        $sealed=$this->workflow->snapshot($submission);
        $snapshot=$original?$sealed:$this->current->project($bid,$submission,$sealed);
        $expected=$snapshot['bidaan']??[];
        if ((int)($expected['id']??0)!==$bid->id||(int)($expected['kitaran_id']??0)!==$bid->kitaran_id
            ||(int)($expected['ptj_id']??0)!==$bid->ptj_id||(int)($expected['aktiviti_kewangan_id']??0)!==$bid->aktiviti_kewangan_id) {
            throw new DomainException('Identiti penghantaran tidak sah.');
        }
        $context=$sealed['ekstrak']??null;$frozen=is_array($context)&&($context['version']??null)===1;
        $programme=$frozen?$context['programmes']:[];
        if($workplace!==null)$programme=array_filter($programme,fn($p)=>(int)($p['place_id']??0)===$workplace);
        $places=$this->places($bid);$results=[];$amounts=[];$allOriginalAmounts=[];
        $notes=$frozen?[]:['Snapshot lama tidak menyimpan semua perincian eksport; label rujukan semasa ditanda, medan tiada tidak direka.'];
        $objects=RujukanOs::whereIn('id',$refIds)->get()->keyBy('id');
        foreach ($sealed['anggaran']??[] as $e) if(in_array((string)$e['kod_os'],EkstrakGaji::CODES,true)) $allOriginalAmounts[(string)$e['kod_os']]=$e['amaun_gaji']??null;
        foreach($snapshot['anggaran'] as $estimate) {
            if(!in_array((int)$estimate['rujukan_os_id'],$refIds,true))continue;
            $code=(string)$estimate['kod_os'];
            if(in_array($code,EkstrakGaji::CODES,true)) { $amounts[$code]=$estimate['amaun_gaji']??null; continue; }
            $frozenRows=$frozen?($context['rows'][(string)$estimate['id']]??null):null;
            $sealedEstimate=collect($sealed['anggaran'])->firstWhere('id',$estimate['id']);
            // If the current projection is identical to its source, the complete frozen view remains valid.
            if($workplace!==null) {
                $estimate['butiran']=array_values(array_filter($estimate['butiran']??[],fn($s)=>(int)$s['tempat_bertugas_id']===$workplace));
                $estimate['hasil_jik_pakaian']=[];
                if(is_array($frozenRows)) $frozenRows=array_values(array_filter($frozenRows,fn($r)=>(int)($r['place_id']??0)===$workplace));
            }
            if(is_array($frozenRows) && ($original||$sealedEstimate===$estimate)) {
                $results[(string)$estimate['id']]=$frozenRows;
            } else {
                // Do not use current reference rate(s) to populate older immutable records.
                // Changed projected amounts retain authoritative values; unknown derived factors are blank.
                $results[(string)$estimate['id']]=$this->estimateRows($bid,$estimate,$places,$programme,null);
                if (!$original && $sealedEstimate!==$estimate) $notes[]='Unjuran semasa OS'.$code.' menggunakan hasil yang disahkan; kadar terbitan yang tidak dibekukan tidak direka.';
            }
            if(!$frozen) foreach($estimate['butiran']??[] as $source) {
                $id=(string)($source['program_aktiviti_id']??'');
                if($id===''||isset($programme[$id]))continue;
                $fields=$source['data_sumber']??[];
                $programme[$id]=['id'=>(int)$id,'place'=>$places[$source['tempat_bertugas_id']]??null,'nama'=>$fields['tujuan']??null,
                    'mula'=>$fields['tarikh_mula']??null,'tamat'=>$fields['tarikh_tamat']??null,
                    'refs'=>[(int)$estimate['rujukan_os_id']],'note'=>'Maklumat program snapshot lama terhad kepada sumber Butiran Anggaran.'];
            }
        }
        $frozenPay=$frozen&&($original||$amounts===array_intersect_key($allOriginalAmounts,$amounts))?($context['payroll']??null):null;
        if($workplace!==null) {
            $local=$snapshot['gaji']??null;
            if(is_array($local)) {
                $local['included']=array_values(array_filter($local['included']??[],fn($key)=>(string)$key===(string)$workplace));
                $local['workplaces']=array_intersect_key($local['workplaces']??[],array_flip($local['included']));
            }
            if(is_array($frozenPay)) {
                $frozenPay['summary']=array_values(array_filter($frozenPay['summary']??[],fn($row)=>(string)($row['key']??'')===(string)$workplace));
                $frozenPay['detail']=array_values(array_filter($frozenPay['detail']??[],fn($row)=>(string)($row['key']??'')===(string)$workplace));
            }
            // Never use a PTJ-level aggregate to fill a workplace-only export.
            $amounts=array_fill_keys(array_keys($amounts),null);
            $pay=is_array($frozenPay)?$frozenPay:$this->payroll->legacy($bid,$local,$amounts);
        } else $pay=!$payrollDetail?$this->payroll->aggregateOnly($amounts):(is_array($frozenPay)?$frozenPay:($original||$frozen===false?
            $this->payroll->legacy($bid,$snapshot['gaji']??null,$amounts):
            $this->payroll->capture($bid,$snapshot['gaji']??null,$amounts)));
        // A frozen context may include non-selected payroll columns; mask every other OS downstream.
        return ['ptj'=>$context['ptj']??$bid->ptj->nama,'kod_ptj'=>$context['kod_ptj']??$bid->ptj->kod_ptj,
            'activity'=>$context['activity']??$bid->aktivitiKewangan->nama,'rows'=>$results,'programmes'=>$programme,
            'payroll'=>$pay,'notes'=>array_values(array_unique($notes)),
            'version'=>($original?'Muktamad v':'Penghantaran v').$submission->versi,'selectedPayroll'=>array_keys($amounts)];
    }

    private function missing(Bidaan $bid, object $estimate,string $note): array
    {
        // Existing Anggaran identity, not an invented financial row; no amount or quantity.
        $cells=array_fill(0,30,null);
        $cells[0]=(string)$estimate->rujukanOs->kod_objek;$cells[1]=$bid->ptj->nama;
        return ['cells'=>$cells,'source_id'=>null,'program_id'=>null,'ref_id'=>$estimate->rujukan_os_id,
            'variant'=>$estimate->rujukanOs->butiran_perbelanjaan,'note'=>$note];
    }

    /** Every row amount must reconcile to the existing output total for this estimate. */
    private function estimateRows(Bidaan $bid,array $estimate,array $places,array $programme,?DefinisiAnggaran $definition): array
    {
        $rows=[];$code=(string)$estimate['kod_os'];$ptj=$bid->ptj->nama;
        $total=BigDecimal::zero();
        foreach($estimate['butiran']??[] as $source) {
            $recordProgramme=$programme[(string)($source['program_aktiviti_id']??'')]??null;
            $place=$places[$source['tempat_bertugas_id']]??('Tempat Bertugas #'.$source['tempat_bertugas_id']);
            foreach($this->columns->rows($code,$ptj,$place,(array)$source['data_sumber'],$source['hasil'],$definition,$recordProgramme) as $row) {
                if($row[26]!==null)$total=$total->plus($row[26]);
                $component=$source['data_sumber']['komponen']??null;
                $extra=is_string($component)?'Komponen: '.$component.'; padanan: '.($source['data_sumber']['padanan']??'') : null;
                $rows[]=['cells'=>$row,'source_id'=>$source['id'],'place_id'=>$source['tempat_bertugas_id'],'program_id'=>$source['program_aktiviti_id'],
                    'ref_id'=>(int)$estimate['rujukan_os_id'],'variant'=>$estimate['tajuk_os'],
                    'note'=>trim(implode(' ',array_filter([$extra,empty($source['hasil'])?'Butiran belum lengkap; amaun tidak diambil kira.':($definition===null?'Medan sumber dan hasil tersimpan sahaja.':null)])))?:null];
            }
        }
        foreach($estimate['hasil_jik_pakaian']??[] as $result) {
            $row=$this->columns->uniform($ptj,'Pejabat JPNT',$result);$total=$total->plus($row[26]);
            $rows[]=['cells'=>$row,'source_id'=>null,'program_id'=>null,'ref_id'=>(int)$estimate['rujukan_os_id'],'variant'=>$estimate['tajuk_os'],'note'=>'Hasil JIK'];
        }
        if(!$total->isEqualTo($this->workflow->estimateAmount($estimate)))throw new DomainException('Hasil eksport OS'.$code.' tidak dapat dipadankan.');
        return $rows;
    }
}
