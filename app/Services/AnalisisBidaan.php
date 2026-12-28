<?php

namespace App\Services;

use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\Kitaran;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

/** A read-only projection of canonical OS amounts. Never writes, reprices or reconstructs a missing snapshot. */
final class AnalisisBidaan
{
    public function __construct(private AliranSemakanBidaan $workflow, private BidaanSemasa $projector,
        private KatalogDefinisiAnggaran $catalogue, private KelengkapanAnggaran $completeness,
        private PakaianSeragamJik $uniform, private PemetaanAnalisisBidaan $mapping) {}

    // Owner explicitly authorised displaying the validated 2026 preview. Other drafts
    // remain unpublished, and confirmation of 2026 still requires the existing workflow.
    private const PROVISIONAL_YEAR = 2026;

    /** One immutable import identity per displayed year, chosen inside the report read snapshot. */
    public function imports(Kitaran $cycle): array
    {
        $year=now('Asia/Kuala_Lumpur')->year;
        $eligible=DB::table(ImportPerbelanjaanSejarah::IMPORT)->where('bil_ralat',0)
            ->where('bil_baris','>',0)->where('tahun','<',$cycle->tahun);
        $sources=[];
        foreach ((clone $eligible)->where('status','disahkan')->whereNotNull('disahkan_pada')->where('tahun','<',$year)
            ->orderBy('tahun')->get(['id','tahun']) as $import) {
            $sources[(int)$import->tahun]=['id'=>(int)$import->id,'provisional'=>false];
        }
        if (self::PROVISIONAL_YEAR<=$year && !isset($sources[self::PROVISIONAL_YEAR])) {
            $preview=(clone $eligible)->where('tahun',self::PROVISIONAL_YEAR)
                ->where('status','draf')->whereNull('disahkan_pada')->whereNull('menggantikan_id')
                ->orderByDesc('id')->first(['id']);
            if ($preview) $sources[self::PROVISIONAL_YEAR]=['id'=>(int)$preview->id,'provisional'=>true];
        }
        ksort($sources);
        return $sources;
    }

    public function report(Kitaran $cycle, array $pairs, array $codes, array $sources, string $perspective, ?int $compare, array $detailCodes): array
    {
        $years=array_keys($sources);
        $data = ['semasa'=>[], 'muktamad'=>[], 'history'=>[], 'detail'=>[], 'detailRows'=>[], 'incomplete'=>[], 'unavailable'=>['semasa'=>0,'muktamad'=>0]];
        if ($pairs !== [] && $codes !== []) {
            $query = Bidaan::where('kitaran_id',$cycle->id)->with(['ptj','aktivitiKewangan','kitaran']);
            $bidPairs = array_filter($pairs,fn($p)=>$p['activity']->membenarkanPtj($p['ptj']->id));
            $this->restrict($query,$bidPairs,'aktiviti_kewangan_id','ptj_id');
            foreach ($query->lazyById(25) as $bid) {
                $key = $bid->aktiviti_kewangan_id.':'.$bid->ptj_id;
                $pair = $pairs[$key];
                $latest = DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->orderByDesc('versi')->first();
                $final = DB::table('penghantaran_bidaan as s')->where('s.bidaan_id',$bid->id)
                    ->whereExists(fn ($q)=>$q->from('keputusan_bidaan as k')->selectRaw('1')->whereColumn('k.penghantaran_id','s.id')->where('k.tindakan','muktamad'))
                    ->orderByDesc('s.versi')->first();
                // Latest finalised submission remains the final perspective even when a newer draft is reopened.
                if ($final) $this->snapshot($data,$bid,$pair,$final,'muktamad',$codes,$perspective==='muktamad'?$detailCodes:[],false);
                if (!$bid->diaktifkan) continue;
                $working = in_array($bid->status,[StatusBidaan::DalamPenyediaan,StatusBidaan::Dikembalikan],true);
                if ($working && $pair['work']) {
                    $this->draft($data,$bid,$pair,$codes,$perspective==='semasa'?$detailCodes:[]);
                } elseif ($latest && ($pair['review'] || $pair['work'])) {
                    // Review-only users retain the existing submitted-snapshot boundary.
                    $this->snapshot($data,$bid,$pair,$latest,'semasa',$codes,$perspective==='semasa'?$detailCodes:[],true);
                } elseif (!$working) {
                    $data['unavailable']['semasa']++;
                }
            }
            if ($sources !== []) $this->history($data,$pairs,$codes,$sources,$detailCodes);
        }
        $rows = [];
        foreach ($codes as $code) {
            $code=(string)$code;
            $current = $this->total($data['semasa'][$code] ?? []);
            $final = $this->total($data['muktamad'][$code] ?? []);
            $history = [];
            foreach ($years as $year) $history[$year]=$this->total($data['history'][$code][$year] ?? []);
            $selected = $perspective === 'muktamad' ? $final : $current;
            $reference = $compare === null ? null : ($history[$compare] ?? null);
            $unavailable = $data['unavailable'][$perspective] > 0;
            $partial = $perspective==='semasa' && !empty($data['incomplete'][$code]);
            // Owner-approved working comparison: calculate using amounts actually displayed.
            // Missing or unavailable values are not zero; a zero historical denominator is undefined.
            $percent = $selected===null || $reference===null || $reference->isZero() || $unavailable
                ? null : $selected->minus($reference)->multipliedBy(100)->dividedBy($reference,2,RoundingMode::HalfUp);
            $difference=$selected===null || $reference===null || $unavailable ? null : $selected->minus($reference);
            $rows[$code]=['code'=>$code,'history'=>$history,'semasa'=>$current,'muktamad'=>$final,'selected'=>$unavailable?null:$selected,
                'difference'=>$difference,'percent'=>$percent,'partial'=>$partial,'details'=>$data['detail'][$code] ?? [],'detailRows'=>$this->detailRows($data['detailRows'][$code]??[],$years,$perspective,$compare,$unavailable)];
        }
        $sum = fn ($key) => $data['unavailable'][$key] ? null : $this->total(array_filter(array_map(fn ($r)=>$r[$key],$rows),fn($v)=>$v!==null));
        $current=$sum('semasa'); $final=$sum('muktamad');
        $historyTotals=[];
        foreach ($years as $year) $historyTotals[$year]=$this->total(array_filter(array_map(fn($r)=>$r['history'][$year],$rows),fn($v)=>$v!==null));
        $selectedTotal=$perspective==='muktamad'?$final:$current;
        $referenceTotal=$compare===null?null:($historyTotals[$compare]??null);
        $incomplete=array_sum($data['incomplete']);
        $totalDifference=$selectedTotal===null||$referenceTotal===null ? null : $selectedTotal->minus($referenceTotal);
        // Recompute from the displayed totals; never sum or average percentages.
        $totalPercent=$selectedTotal===null||$referenceTotal===null||$referenceTotal->isZero()
            ? null : $selectedTotal->minus($referenceTotal)->multipliedBy(100)->dividedBy($referenceTotal,2,RoundingMode::HalfUp);
        return ['rows'=>$rows,'current'=>$current,'final'=>$final,'incomplete'=>$incomplete,'unavailable'=>$data['unavailable'],
            'total'=>['history'=>$historyTotals,'selected'=>$selectedTotal,'difference'=>$totalDifference,'percent'=>$totalPercent]];
    }

    private function restrict($query,array $pairs,string $activityColumn,string|\Illuminate\Database\Query\Expression $ptjColumn,?string $objectColumn=null): void
    {
        $groups=[];
        foreach ($pairs as $pair) {
            $activity=$pair['activity']->id; $ptj=$pair['ptj']->id;
            $codes=$objectColumn ? $pair['history'] : [];
            if ($objectColumn && $codes===[]) continue;
            sort($codes); $key=$activity.':'.implode(',',$codes);
            $groups[$key]['activity']=$activity; $groups[$key]['codes']=$codes; $groups[$key]['ptjs'][]=$ptj;
        }
        $query->where(function ($q) use ($groups,$activityColumn,$ptjColumn,$objectColumn) {
            if ($groups===[]) { $q->whereRaw('1=0'); return; }
            foreach ($groups as $group) $q->orWhere(function ($g) use ($group,$activityColumn,$ptjColumn,$objectColumn) {
                $g->where($activityColumn,$group['activity'])->whereIn($ptjColumn,$group['ptjs']);
                if ($objectColumn) $g->whereIn($objectColumn,$group['codes']);
            });
        });
    }

    private function history(array &$data,array $pairs,array $codes,array $sources,array $expanded): void
    {
        // imports() has selected exact eligible import IDs in the same repeatable-read snapshot.
        $owner = 'coalesce(rollup.ptj_pelaporan_id,detail.ptj_id)';
        $query=DB::table(ImportPerbelanjaanSejarah::DETAIL.' as detail')
            ->join(ImportPerbelanjaanSejarah::IMPORT.' as sumber','sumber.id','=','detail.import_id')
            ->leftJoin(RujukanIpg::HISTORY_MAP.' as rollup','rollup.ptj_sumber_id','=','detail.ptj_id')
            ->leftJoin('ptjs as source_ptj','source_ptj.id','=','rollup.ptj_sumber_id')
            ->whereIn('sumber.id',array_column($sources,'id'))->whereIn('detail.kod_objek',$codes);
        // One source-to-destination mapping by unique source PTJ. Apply scope
        // at the reporting destination, while leaving the imported source untouched.
        $this->restrict($query,$pairs,'detail.aktiviti_kewangan_id',DB::raw($owner),'detail.kod_objek');
        foreach ((clone $query)->selectRaw('sumber.tahun,detail.kod_objek,detail.aktiviti_kewangan_id,'.$owner.' as ptj_id,sum(detail.belanja_bersih) as amount')
            ->groupBy('sumber.tahun','detail.kod_objek','detail.aktiviti_kewangan_id')->groupByRaw($owner)->cursor() as $row) {
            $data['history'][$row->kod_objek][(int)$row->tahun][$row->aktiviti_kewangan_id.':'.$row->ptj_id]=BigDecimal::of($row->amount);
        }
        if ($expanded!==[]) {
            foreach ($query->whereIn('detail.kod_objek',$expanded)->selectRaw('detail.kod_objek,sumber.tahun,detail.aktiviti_kewangan_id,detail.kod_aktiviti_asal,detail.butiran_asal,source_ptj.kod_ptj as source_code,source_ptj.nama as source_name,sum(detail.belanja_bersih) as amount')
                ->groupBy('detail.kod_objek','sumber.tahun','detail.aktiviti_kewangan_id','detail.kod_aktiviti_asal','detail.butiran_asal','source_ptj.kod_ptj','source_ptj.nama')->orderBy('detail.kod_objek')->orderBy('sumber.tahun')->orderBy('detail.kod_aktiviti_asal')->orderBy('detail.butiran_asal')->orderBy('source_ptj.kod_ptj')->cursor() as $row) {
                $identity=$this->identity((int)$row->aktiviti_kewangan_id,(string)$row->kod_aktiviti_asal,(string)$row->butiran_asal);
                $label=$row->kod_aktiviti_asal.' - '.$row->butiran_asal;
                // Never conflate the rolled-up historical source with the PPD's original records.
                if ($row->source_code !== null) { $identity.='|source:'.$row->source_code; $label.=' · '.$row->source_name.' ('.$row->source_code.')'; }
                $this->detail($data,(string)$row->kod_objek,(string)$row->tahun,$label,$row->amount,$identity);
            }
        }
    }

    private function snapshot(array &$data,Bidaan $bid,array $pair,object $submission,string $kind,array $codes,array $expanded,bool $project): void
    {
        try {
            $snapshot=$this->workflow->snapshot($submission);
            if ($project) $snapshot=$this->projector->project($bid,$submission,$snapshot);
        } catch (DecryptException|JsonException $e) {
            $data['unavailable'][$kind]++;
            Log::warning('Analisis snapshot unavailable.', ['bidaan_id'=>$bid->id,'versi'=>$submission->versi]);
            return;
        }
        foreach ($snapshot['anggaran'] as $estimate) {
            $code=(string)$estimate['kod_os'];
            if (!in_array($code,$codes,true) || (!$pair['review'] && !in_array((int)$estimate['rujukan_os_id'],$pair['refs'],true))) continue;
            $amount=$this->workflow->estimateAmount($estimate);
            $this->add($data,$kind,$code,$bid,$amount);
            if (!in_array($code,$expanded,true)) continue;
            $label=$estimate['tajuk_os'];
            $ref=(int)$estimate['rujukan_os_id'];
            $mapping=$project?$this->mapping->current($bid,$ref):$this->mapping->sealed($bid,$snapshot,$estimate);
            if ($estimate['amaun_gaji']!==null) $this->abmDetail($data,$code,$kind,$bid,$ref,$mapping,$label,$estimate['amaun_gaji']);
            foreach ($estimate['hasil_jik_pakaian'] ?? [] as $row) $this->abmDetail($data,$code,$kind,$bid,$ref,$mapping,$label.' - '.($row['kategori1']??'JIK'),$row['amaun']);
            foreach ($estimate['butiran'] as $source) {
                foreach ($source['hasil'] as $result) $this->abmDetail($data,$code,$kind,$bid,$ref,$mapping,$this->label($label,(array)$source['data_sumber'],(array)$result['data_output']),$result['amaun']);
            }
        }
    }

    private function draft(array &$data,Bidaan $bid,array $pair,array $codes,array $expanded): void
    {
        $estimates=$bid->anggaran()->where('diaktifkan',true)->whereIn('rujukan_os_id',$pair['refs'])->with('rujukanOs')->get();
        $payroll=DB::table('draf_gaji_emolumen')->where('bidaan_id',$bid->id)->first();
        $salary=DB::table('hasil_gaji_anggaran')->whereIn('anggaran_id',$estimates->modelKeys())->where('semakan_draf',$payroll?->revision)->get()->keyBy('anggaran_id');
        foreach ($estimates as $estimate) {
            $os=$estimate->rujukanOs; $code=(string)$os->kod_objek; $label=$os->butiran_perbelanjaan;
            if (!in_array($code,$codes,true)) continue;
            $ref=(int)$os->id;
            $mapping=in_array($code,$expanded,true)?$this->mapping->current($bid,$ref):null;
            if (!in_array($code,$pair['wholeCodes'],true)) $this->incomplete($data,$code);
            if (in_array($code,PengaktifanKewangan::PAYROLL_OS,true)) {
                $amount=$salary[$estimate->id]->amaun ?? null;
                if ($amount===null) { $this->incomplete($data,$code); continue; }
                $this->add($data,'semasa',$code,$bid,$amount);
                if (in_array($code,$expanded,true)) $this->abmDetail($data,$code,'semasa',$bid,$ref,$mapping,$label,$amount);
                continue;
            }
            if ($this->uniform->applies($bid,$os)) {
                try { $uniform=$this->uniform->fromDraft($payroll,$this->uniform->ratesFor($bid)); }
                catch (DecryptException|JsonException $e) { $this->incomplete($data,$code); continue; }
                if ($uniform['issue']!==null || $uniform['total']===null) { $this->incomplete($data,$code); continue; }
                $this->add($data,'semasa',$code,$bid,$uniform['total']);
                if (in_array($code,$expanded,true)) foreach ($uniform['rows'] as $row) $this->abmDetail($data,$code,'semasa',$bid,$ref,$mapping,$label.' - '.$row['kategori1'],$row['amaun']);
                continue;
            }
            $definition=$this->catalogue->untuk($os,$bid);
            if (!$definition) { $this->incomplete($data,$code); continue; }
            $references=$definition->references(); $sources=0;
            foreach ($estimate->butiran()->lazyById() as $source) {
                $sources++;
                [$amount,$issue]=$this->completeness->semak($definition,$source->data_sumber,$references);
                if ($issue!==null) { $this->incomplete($data,$code); continue; }
                $results=$definition->hasilRasmi($source->data_sumber,$amount);
                $total=$this->total(array_map(fn($r)=>BigDecimal::of($r['amaun']),$results));
                if ($total===null || !$total->isEqualTo($amount)) { $this->incomplete($data,$code); continue; }
                $this->add($data,'semasa',$code,$bid,$total);
                if (in_array($code,$expanded,true)) foreach ($results as $result) $this->abmDetail($data,$code,'semasa',$bid,$ref,$mapping,$this->label($label,(array)$source->data_sumber,(array)$result['data_output']),$result['amaun']);
            }
            if ($sources===0) $this->incomplete($data,$code);
        }
    }

    private function label(string $label,array $source,array $output): string
    {
        if (isset($output['komponen_id'])) foreach ($source['komponen'] ?? [] as $component) {
            $component=(array)$component; if (($component['id']??null)===$output['komponen_id']) { $source=$component; break; }
        }
        // Only categorisation, never personal names, identifiers or free-text employee information.
        $parts=[$label]; foreach (['kategori1','kategori2','kategori3'] as $field) if (is_string($source[$field]??null) && trim($source[$field])!=='') $parts[]=$source[$field];
        return implode(' / ',array_unique($parts));
    }

    private function add(array &$data,string $kind,string $code,Bidaan $bid,mixed $amount): void
    {
        $key=$bid->aktiviti_kewangan_id.':'.$bid->ptj_id;
        $data[$kind][$code][$key]=($data[$kind][$code][$key]??BigDecimal::zero())->plus($amount);
    }
    /** Only a code plus exact source reference within the same activity is a compatible identity. */
    private function identity(int $activity,string $code,string $source): string
    {
        return json_encode(['mapping',$activity,$code,$source],JSON_THROW_ON_ERROR);
    }

    private function abmDetail(array &$data,string $os,string $kind,Bidaan $bid,int $ref,?array $mapping,string $label,mixed $amount): void
    {
        $prefix=$mapping['code']??$bid->aktivitiKewangan->nama;
        $display=$prefix.' - '.$label;
        // A granular category is not identical to the historical reference description.
        // An ambiguous code or a legacy snapshot without frozen context is never attributed.
        $same=$mapping!==null && ($mapping['source']??null)===$label;
        $key=$same ? $this->identity((int)$bid->aktiviti_kewangan_id,$mapping['code'],$label)
            : json_encode(['abm',(int)$bid->aktiviti_kewangan_id,$ref,$mapping['code']??null,$label],JSON_THROW_ON_ERROR);
        $this->detail($data,$os,$kind,$display,$amount,$key);
    }

    private function detail(array &$data,string $code,string $kind,string $label,mixed $amount,string $key): void
    {
        $data['detail'][$code][$kind][$label]=($data['detail'][$code][$kind][$label]??BigDecimal::zero())->plus($amount);
        $data['detailRows'][$code][$key]['label']=$label;
        $data['detailRows'][$code][$key]['amounts'][$kind]=($data['detailRows'][$code][$key]['amounts'][$kind]??BigDecimal::zero())->plus($amount);
    }

    private function detailRows(array $rows,array $years,string $perspective,?int $compare,bool $unavailable): array
    {
        $result=[];
        foreach ($rows as $key=>$row) {
            $amounts=$row['amounts'];
            $history=[];foreach ($years as $year) $history[$year]=$amounts[$year]??null;
            $hasHistory=count(array_filter($history,fn($v)=>$v!==null))>0;
            $abm=$unavailable?null:($amounts[$perspective]??null);
            if (!$hasHistory&&$abm===null) continue;
            $base=$compare===null?null:($history[$compare]??null);
            $difference=$abm===null||$base===null?null:$abm->minus($base);
            $percent=$difference===null||$base->isZero()?null:$difference->multipliedBy(100)->dividedBy($base,2,RoundingMode::HalfUp);
            $result[]=['label'=>$row['label'],'history'=>$history,'selected'=>$abm,'difference'=>$difference,'percent'=>$percent,
                'kind'=>$hasHistory?($abm===null?'history':'matched'):'abm'];
        }
        usort($result,fn($a,$b)=>($a['kind']==='abm')<=>($b['kind']==='abm') ?: strnatcasecmp($a['label'],$b['label']));
        return $result;
    }

    private function incomplete(array &$data,string $code): void { $data['incomplete'][$code]=($data['incomplete'][$code]??0)+1; }
    private function total(array $values): ?BigDecimal
    {
        if ($values===[]) return null;
        $total=BigDecimal::zero(); foreach ($values as $amount) $total=$total->plus($amount); return $total;
    }
    /** Display-only Object Sebagai group labels; never substitute for granular reference identities. */
    public static function objectLabel(string $code): string
    {
        return [
            '11000'=>'Gaji dan Upahan',
            '12000'=>'Elaun dan Imbuhan Tetap',
            '13000'=>'Sumbangan Berkanun Untuk Kakitangan',
            '14000'=>'Bayaran Lebih Masa',
            '15000'=>'Faedah-faedah Kewangan Yang Lain',
            '21000'=>'Perjalanan dan Sara Hidup',
            '22000'=>'Tuntutan Perbelanjaan Pertukaran / Penempatan Baharu / Penempatan Semula',
            '23000'=>'Perhubungan dan Utiliti',
            '24000'=>'Sewaan',
            '25000'=>'Bahan-bahan Makanan dan Minuman',
            '26000'=>'Bekalan Bahan Mentah dan Bahan-bahan Untuk Penyelenggaraan dan Pembaikan',
            '27000'=>'Bekalan dan Bahan-bahan Lain',
            '28000'=>'Penyelenggaraan dan Pembaikan Kecil Yang Dibeli',
            '29000'=>'Perkhidmatan Yang Dibeli',
            '42000'=>'Bayaran Bil Utiliti Sekolah Bantuan Kerajaan (SBK) / Subsidi Yuran TASKA',
        ][$code] ?? '';
    }

    /** Render the existing calculated percentage with the approved signed one-decimal display. */
    public static function percentage(?BigDecimal $amount): string
    {
        if ($amount===null) return '—';
        $display=$amount->toScale(1,RoundingMode::HalfUp);
        return ($display->isPositive()?'+':'').(string)$display.'%';
    }

    public static function differenceMoney(?BigDecimal $amount): string
    {
        return ($amount?->isPositive()?'+':'').self::money($amount);
    }

    public static function money(?BigDecimal $amount): string
    {
        if ($amount===null) return '—';
        [$whole,$sen]=explode('.',(string)$amount->toScale(2,RoundingMode::HalfUp));
        return preg_replace('/\B(?=(\d{3})+(?!\d))/',',',$whole).'.'.$sen;
    }
}