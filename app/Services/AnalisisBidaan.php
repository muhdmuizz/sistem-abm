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
        private PakaianSeragamJik $uniform) {}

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

    public function report(Kitaran $cycle, array $pairs, array $codes, array $sources, string $perspective, ?int $compare, array $expanded): array
    {
        $years=array_keys($sources);
        $data = ['semasa'=>[], 'muktamad'=>[], 'history'=>[], 'detail'=>[], 'incomplete'=>[], 'unavailable'=>['semasa'=>0,'muktamad'=>0]];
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
                if ($final) $this->snapshot($data,$bid,$pair,$final,'muktamad',$codes,$expanded,false);
                if (!$bid->diaktifkan) continue;
                $working = in_array($bid->status,[StatusBidaan::DalamPenyediaan,StatusBidaan::Dikembalikan],true);
                if ($working && $pair['work']) {
                    $this->draft($data,$bid,$pair,$codes,$expanded);
                } elseif ($latest && ($pair['review'] || $pair['work'])) {
                    // Review-only users retain the existing submitted-snapshot boundary.
                    $this->snapshot($data,$bid,$pair,$latest,'semasa',$codes,$expanded,true);
                } elseif (!$working) {
                    $data['unavailable']['semasa']++;
                }
            }
            if ($sources !== []) $this->history($data,$pairs,$codes,$sources,$expanded);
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
                'difference'=>$difference,'percent'=>$percent,'partial'=>$partial,'details'=>$data['detail'][$code] ?? []];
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

    private function restrict($query,array $pairs,string $activityColumn,string $ptjColumn,?string $objectColumn=null): void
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
        $query=DB::table(ImportPerbelanjaanSejarah::DETAIL.' as detail')
            ->join(ImportPerbelanjaanSejarah::IMPORT.' as sumber','sumber.id','=','detail.import_id')
            ->whereIn('sumber.id',array_column($sources,'id'))->whereIn('detail.kod_objek',$codes);
        $this->restrict($query,$pairs,'detail.aktiviti_kewangan_id','detail.ptj_id','detail.kod_objek');
        foreach ((clone $query)->selectRaw('sumber.tahun,detail.kod_objek,detail.aktiviti_kewangan_id,detail.ptj_id,sum(detail.belanja_bersih) as amount')
            ->groupBy('sumber.tahun','detail.kod_objek','detail.aktiviti_kewangan_id','detail.ptj_id')->cursor() as $row) {
            $data['history'][$row->kod_objek][(int)$row->tahun][$row->aktiviti_kewangan_id.':'.$row->ptj_id]=BigDecimal::of($row->amount);
        }
        if ($expanded!==[]) {
            foreach ($query->whereIn('detail.kod_objek',$expanded)->selectRaw('detail.kod_objek,sumber.tahun,detail.kod_aktiviti_asal,detail.butiran_asal,sum(detail.belanja_bersih) as amount')
                ->groupBy('detail.kod_objek','sumber.tahun','detail.kod_aktiviti_asal','detail.butiran_asal')->orderBy('detail.kod_objek')->orderBy('sumber.tahun')->orderBy('detail.kod_aktiviti_asal')->orderBy('detail.butiran_asal')->cursor() as $row) {
                $this->detail($data,(string)$row->kod_objek,(string)$row->tahun,$row->kod_aktiviti_asal.' - '.$row->butiran_asal,$row->amount);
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
            if ($estimate['amaun_gaji']!==null) $this->detail($data,$code,$kind,$label,$estimate['amaun_gaji']);
            foreach ($estimate['hasil_jik_pakaian'] ?? [] as $row) $this->detail($data,$code,$kind,$label.' - '.($row['kategori1']??'JIK'),$row['amaun']);
            foreach ($estimate['butiran'] as $source) {
                foreach ($source['hasil'] as $result) $this->detail($data,$code,$kind,$this->label($label,(array)$source['data_sumber'],(array)$result['data_output']),$result['amaun']);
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
            if (!in_array($code,$pair['wholeCodes'],true)) $this->incomplete($data,$code);
            if (in_array($code,PengaktifanKewangan::PAYROLL_OS,true)) {
                $amount=$salary[$estimate->id]->amaun ?? null;
                if ($amount===null) { $this->incomplete($data,$code); continue; }
                $this->add($data,'semasa',$code,$bid,$amount);
                if (in_array($code,$expanded,true)) $this->detail($data,$code,'semasa',$label,$amount);
                continue;
            }
            if ($this->uniform->applies($bid,$os)) {
                try { $uniform=$this->uniform->fromDraft($payroll,$this->uniform->ratesFor($bid)); }
                catch (DecryptException|JsonException $e) { $this->incomplete($data,$code); continue; }
                if ($uniform['issue']!==null || $uniform['total']===null) { $this->incomplete($data,$code); continue; }
                $this->add($data,'semasa',$code,$bid,$uniform['total']);
                if (in_array($code,$expanded,true)) foreach ($uniform['rows'] as $row) $this->detail($data,$code,'semasa',$label.' - '.$row['kategori1'],$row['amaun']);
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
                if (in_array($code,$expanded,true)) foreach ($results as $result) $this->detail($data,$code,'semasa',$this->label($label,(array)$source->data_sumber,(array)$result['data_output']),$result['amaun']);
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
    private function detail(array &$data,string $code,string $kind,string $label,mixed $amount): void
    {
        $data['detail'][$code][$kind][$label]=($data['detail'][$code][$kind][$label]??BigDecimal::zero())->plus($amount);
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