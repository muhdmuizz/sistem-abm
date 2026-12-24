<?php

namespace App\Services;

use App\Models\Bidaan;
use App\Models\TempatBertugas;
use Brick\Math\BigDecimal;

/** Export-only view of the native Rumusan and Terperinci, never a competing financial store. */
final class EkstrakGaji
{
    public const CODES = ['11000','12000','13000'];

    public function __construct(private KiraDrafGaji $calculator) {}

    /** Input is the exact saved payroll payload or submission's saved input. */
    public function capture(Bidaan $bid, ?array $payroll, array $amounts): array
    {
        if ($amounts === []) return ['summary'=>[], 'detail'=>[], 'note'=>null];
        if (!$payroll) return $this->aggregateOnly($amounts,'Sumber perincian gaji tidak tersedia.');
        $personnel = app(RujukanKadarBerkongsi::class)->overrides('personnel', $bid->kitaran_id);
        $allowance = app(RujukanKadarBerkongsi::class)->overrides('allowance', $bid->kitaran_id);
        $district = app(RujukanStrukturBerkitaran::class)->district($bid);
        $salary = new KiraGajiAsas(app(RujukanJawatan::class), $personnel);
        $elaun = new KiraElaunGaji($allowance);
        $summary = []; $detail = []; $verified = [];
        foreach ($payroll['included'] ?? [] as $key) {
            $draft = $payroll['workplaces'][$key] ?? null;
            if (!is_array($draft) || !isset($draft['jik'],$draft['wizard'])) continue;
            $place = $this->place($bid,$key);
            $total = $this->calculator->kira($draft,$district,$personnel,$allowance);
            $counts = $this->counts($draft);
            $summary[] = ['place'=>$place,'key'=>(string)$key,'counts'=>$counts,'amounts'=>$total,'aggregate'=>false];
            $verified[(string)$key] = array_map(fn($v)=>$v===null?null:BigDecimal::zero(),$total);
            foreach ($draft['wizard'] as $row) {
                $vacant=(bool)($row['vacant']??false);
                [$name,$base,$grade,$tpg,$housing,,$monthly,$living] = array_pad($row['fields']??[],8,null);
                $resolved = $salary->gred($row['position'], $grade, $vacant);
                $gaji = $resolved===null?null:$salary->perincian($row['position'],$resolved,$vacant,$tpg,$base);
                $fixed = $resolved===null?null:$elaun->perincianOs12000($resolved,$district,$vacant,$housing,$living,$row['other']??[]);
                $contribution = $elaun->os13000($monthly,$vacant);
                $values=['os11000'=>$gaji['jumlah']??null,'os12000'=>$fixed['jumlah']??null,'os13000'=>$contribution];
                foreach($values as $os=>$value) {
                    if ($verified[(string)$key][$os]!==null) {
                        $verified[(string)$key][$os]=$value===null?null:$verified[(string)$key][$os]->plus($value);
                    }
                }
                $detail[] = ['key'=>(string)$key,'place'=>$place,'jawatan'=>$row['position'],'nama'=>$vacant?'Kosong':$name,
                    'gred'=>$resolved??$grade,'status'=>$vacant?'Kosong':'Isi','tpg'=>$vacant?null:$tpg,
                    'housing'=>$vacant?'ITP':$housing,'living'=>$vacant?'BISH':$living,
                    'gaji'=>$gaji,'elaun'=>$fixed,'sumbangan_bulan'=>$monthly,'sumbangan_tahun'=>$contribution,
                    'amounts'=>$values];
            }
        }
        // A detailed export is available only for an OS whose full workplace sums equal the
        // canonical revision-matched output. Never infer an old rate from a new total.
        $unavailable=[];
        foreach (self::CODES as $code) {
            $os='os'.$code;
            if (!array_key_exists($code,$amounts)) continue;
            $amount=$amounts[$code];
            $sum=BigDecimal::zero(); $complete=$summary!==[] && $amount!==null
                && count($summary)===count($payroll['included']??[]);
            foreach ($summary as $entry) {
                $value=$entry['amounts'][$os]??null;
                $actual=$verified[$entry['key']][$os]??null;
                if ($value===null || $actual===null || !$actual->isEqualTo($value)) { $complete=false; continue; }
                $sum=$sum->plus($value);
            }
            if (!$complete || !$sum->isEqualTo($amount)) $unavailable[]=$code;
        }
        return $this->maskAndReconcile($summary,$detail,$amounts,$unavailable,
            $unavailable? 'Pecahan gaji tidak dapat dipadankan dengan hasil sah bagi OS tertentu. Amaun agregat sah sahaja dipaparkan.':null);
    }

    public function aggregateOnly(array $amounts, string $note='Perincian gaji tidak dibenarkan dalam skop akses ini.'): array
    {
        return $this->maskAndReconcile([],[],$amounts,array_keys($amounts),$note);
    }

    /** Older snapshots deliberately lack calculated per-person/workplace results. */
    public function legacy(Bidaan $bid, ?array $payroll, array $amounts): array
    {
        $summary=[];$detail=[];
        foreach ($payroll['included']??[] as $key) {
            $draft=$payroll['workplaces'][$key]??null;
            if (!is_array($draft)) continue;
            $place=$this->place($bid,$key);
            $summary[]=['place'=>$place,'key'=>(string)$key,'counts'=>$this->counts($draft),'amounts'=>[],'aggregate'=>false];
            foreach ($draft['wizard']??[] as $row) {
                $vacant=(bool)($row['vacant']??false);
                [$name,,$grade,$tpg,$housing,,$monthly,$living]=array_pad($row['fields']??[],8,null);
                $detail[]=['place'=>$place,'key'=>(string)$key,'jawatan'=>$row['position']??null,'nama'=>$vacant?'Kosong':$name,
                    'gred'=>$grade,'status'=>$vacant?'Kosong':'Isi','tpg'=>$vacant?null:$tpg,'housing'=>$housing,'living'=>$living,
                    'gaji'=>null,'elaun'=>null,'sumbangan_bulan'=>$monthly,'sumbangan_tahun'=>null,'amounts'=>[]];
            }
        }
        return $this->maskAndReconcile($summary,$detail,$amounts,array_keys($amounts),
            $amounts===[]?null:'Snapshot lama: pecahan hasil gaji tidak dibekukan. Amaun agregat asal dikekalkan; medan butiran pengiraan tidak tersedia.');
    }

    private function maskAndReconcile(array $summary,array $detail,array $amounts,array $unavailable,?string $note): array
    {
        $unavailable=array_map('strval',$unavailable);
        $aggregate=[];
        foreach (self::CODES as $code) {
            $os='os'.$code;
            $hidden=!array_key_exists($code,$amounts)||in_array($code,$unavailable,true);
            if (!$hidden) continue;
            foreach ($summary as &$entry) $entry['amounts'][$os]=null;
            unset($entry);
            foreach ($detail as &$entry) {
                $entry['amounts'][$os]=null;
                if ($code==='11000') $entry['gaji']=null;
                if ($code==='12000') { $entry['elaun']=null; if(!array_key_exists($code,$amounts)) {$entry['housing']=null;$entry['living']=null;} }
                if ($code==='13000') { $entry['sumbangan_tahun']=null; if(!array_key_exists($code,$amounts)) $entry['sumbangan_bulan']=null; }
            }
            unset($entry);
            if (array_key_exists($code,$amounts) && $amounts[$code]!==null) $aggregate[$os]=(string)$amounts[$code];
        }
        if ($aggregate!==[]) $summary[]=['place'=>'Jumlah snapshot/hasil sah PTJ (pecahan tidak tersedia)','key'=>null,
            'counts'=>[null,null,null],'amounts'=>$aggregate,'aggregate'=>true];
        return compact('summary','detail','note');
    }

    private function counts(array $draft): array
    {
        $posts=0;$filled=0;
        foreach ($draft['jik']??[] as $row) {
            if(!isset($row[1],$row[2])) return [null,null,null];
            $posts+=(int)$row[1];$filled+=(int)$row[2];
        }
        return [$posts,$filled,$posts-$filled];
    }

    private function place(Bidaan $bid,string|int $key): string
    {
        if ($key==='office') return 'Pejabat PPD';
        if ($key==='default' && $bid->aktivitiKewangan->skopTerhad()) return TempatBertugas::find($bid->aktivitiKewangan->tempat_bertugas_terhad_id)?->nama ?? RujukanPusatKokurikulum::WORKPLACE;
        if ($key==='default') return $bid->ptj->kategori==='JPNT'?'Pejabat JPNT':$bid->ptj->nama;
        return TempatBertugas::where('ptj_id',$bid->ptj_id)->whereKey($key)->value('nama')??'Tempat Bertugas #'.$key;
    }
}
