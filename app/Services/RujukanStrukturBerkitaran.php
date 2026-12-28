<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Kitaran;
use App\Models\KodAktiviti;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Current active Kitaran and future defaults; closed cycles are pinned before replacement. */
final class RujukanStrukturBerkitaran
{
    public const TABLE='rujukan_struktur_kitaran';
    private array $cached=[];

    public function __construct(private PembukaanFasa $phases,private KawalanPenyediaanKewangan $guard,
        private JejakAudit $audit,private KiraDrafGaji $calculator,private RujukanKadarBerkongsi $rates) {}

    private function versions(string $kind,int $id): array
    {
        $key=$kind.':'.$id;
        if (!isset($this->cached[$key])) {
            $this->cached[$key]=DB::table(self::TABLE)->where('jenis',$kind)->where('rujukan_id',$id)->get()
                ->mapWithKeys(fn($row)=>[($row->kitaran_id===null?'future':(string)$row->kitaran_id)=>[
                    'data'=>json_decode($row->data,true,flags:JSON_THROW_ON_ERROR),'revision'=>(int)$row->semakan,
                ]])->all();
        }
        return $this->cached[$key];
    }

    private function value(string $kind,int $id,array $baseline,?int $cycle): array
    {
        $versions=$this->versions($kind,$id);
        $data=$versions[$cycle===null?'future':(string)$cycle]['data'] ?? $versions['future']['data'] ?? [];
        return array_replace($baseline,$data);
    }

    public function ptj(Ptj $ptj,?int $cycle=null): array
    {
        return $this->value('ptj',$ptj->id,['kod_ptj'=>$ptj->kod_ptj,'daerah'=>$ptj->daerah,'district_changed'=>false],$cycle);
    }

    /** Never rewrite the original code used by typed calculation eligibility. */
    public function mapping(PemetaanOs $mapping,?int $cycle=null): array
    {
        return $this->value('pemetaan',$mapping->id,['kod_aktiviti'=>$mapping->kodAktiviti?->kod_aktiviti],$cycle);
    }

    public function district(Bidaan $bid): string
    {
        return $bid->ptj->kategori==='JPNT'?'Kuala Terengganu':($this->ptj($bid->ptj,$bid->kitaran_id)['daerah'] ?? '');
    }

    private function cycleScope(): array
    {
        $scope=['active'=>[],'future'=>[],'closed'=>[]];
        $cycles=Kitaran::orderBy('tahun')->get(['id','tahun']);
        foreach ($cycles as $cycle) {
            if ($this->phases->kitaranAktif($cycle->id)) $scope['active'][$cycle->id]=$cycle->tahun;
        }
        $latestActive=$scope['active']===[]?null:max($scope['active']);
        foreach ($cycles as $cycle) {
            if (isset($scope['active'][$cycle->id])) continue;
            // Closing a phase is reversible; a later planning year is still
            // prospective even when it has previously been opened for testing.
            $isFuture=($latestActive!==null && $cycle->tahun>$latestActive)
                || !$cycle->fasa()->where('pernah_dibuka',true)->exists();
            $scope[$isFuture?'future':'closed'][$cycle->id]=$cycle->tahun;
        }
        return $scope;
    }

    private function sum(array $totals,array $included): ?string
    {
        if (!$included) return null;
        $total=BigDecimal::zero();
        foreach ($included as $key) {
            if (($totals[$key]['os12000']??null)===null) return null;
            $total=$total->plus($totals[$key]['os12000']);
        }
        return (string)$total->toScale(2);
    }

    private function recalculate(Bidaan $bid,array $places,string $district): array
    {
        $personnel=$this->rates->overrides('personnel',$bid->kitaran_id);
        $allowance=$this->rates->overrides('allowance',$bid->kitaran_id);$values=[];
        foreach ($places as $key=>$draft) {
            if (is_array($draft)&&isset($draft['jik'],$draft['wizard'])) $values[$key]=$this->calculator->kira($draft,$district,$personnel,$allowance);
        }
        return $values;
    }

    private function moneyChange(?string $before,?string $after): bool
    {
        return $before===null||$after===null ? $before!==$after : !BigDecimal::of($before)->isEqualTo($after);
    }

    private function payrollImpact(Bidaan $bid,string $newDistrict,array &$updates,array &$warnings,array &$blocked): array
    {
        $oldDistrict=$this->district($bid);
        $targets=$bid->anggaran->filter(fn($a)=>$a->rujukanOs->kod_objek==='12000');
        if ($oldDistrict===$newDistrict||$targets->isEmpty()) return ['before'=>null,'after'=>null,'changed'=>false];
        $saved=DB::table('draf_gaji_emolumen')->where('bidaan_id',$bid->id)->first();
        $oldTotal=$newTotal=null;
        if ($saved) {
            $draft=json_decode(Crypt::decryptString($saved->payload),true,flags:JSON_THROW_ON_ERROR);
            $totals=$draft['totals']??[]; $included=$draft['included']??array_keys($totals);
            $places=array_intersect_key($draft,$totals);
            $before=$this->recalculate($bid,$places,$oldDistrict);$after=$this->recalculate($bid,$places,$newDistrict);
            $oldTotal=$this->sum($before,$included);$newTotal=$this->sum($after,$included);
            $changed=false;
            foreach ($after as $key=>$total) {
                $old=$before[$key]['os12000']??null;$new=$total['os12000']??null;
                if (($old===null)!==($new===null)) $blocked[]='Bidaan #'.$bid->id.' mempunyai pengiraan elaun yang tidak dapat diselaraskan secara automatik.';
                if ($this->moneyChange($old,$new)&&$old!==null&&$new!==null) { $totals[$key]['os12000']=$new;$changed=true; }
            }
            if ($changed) $updates[$bid->id]=['revision'=>(int)$saved->revision,'totals'=>$totals,'amount'=>$this->sum($totals,$included),'targets'=>$targets->modelKeys(),'estimates'=>$bid->anggaran->modelKeys()];
        }
        if (in_array($bid->status,[StatusBidaan::DalamSemakan,StatusBidaan::Muktamad],true)) {
            $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->latest('versi')->first();
            if (!$submission) { $blocked[]='Versi penghantaran Bidaan #'.$bid->id.' tidak tersedia.'; }
            else {
                $snapshot=app(AliranSemakanBidaan::class)->snapshot($submission);$payroll=$snapshot['gaji']??null;
                $hasAmount=collect($snapshot['anggaran']??[])->contains(fn($a)=>$a['kod_os']==='12000'&&($a['amaun_gaji']??null)!==null);
                if (isset($payroll['workplaces'],$payroll['included'])) {
                    $oldTotal=$this->sum($this->recalculate($bid,$payroll['workplaces'],$oldDistrict),$payroll['included']);
                    $newTotal=$this->sum($this->recalculate($bid,$payroll['workplaces'],$newDistrict),$payroll['included']);
                    if (($oldTotal===null)!==($newTotal===null)||($hasAmount&&$newTotal===null)) $blocked[]='Elaun dalam penghantaran Bidaan #'.$bid->id.' tidak dapat diselaraskan.';
                } elseif ($hasAmount) $blocked[]='Data pengiraan asal Bidaan #'.$bid->id.' tidak lengkap.';
            }
        }
        if ($this->moneyChange($oldTotal,$newTotal)) $warnings[]='Jumlah OS12000 semasa akan dikira semula; versi penghantaran asal kekal.';
        return ['before'=>$oldTotal,'after'=>$newTotal,'changed'=>$this->moneyChange($oldTotal,$newTotal)];
    }

    public function preview(string $kind,int $id,array $input): array
    {
        abort_unless(in_array($kind,['ptj','pemetaan','tempat-bertugas'],true),404);
        $this->cached=[];$scope=$this->cycleScope();$blocked=[];$warnings=[];$rows=[];$updates=[];$state=[];$estimates=[];$bids=[];
        $record=match($kind){'ptj'=>Ptj::findOrFail($id),'pemetaan'=>PemetaanOs::with(['kodAktiviti','rujukanOs','aktivitiKewangan'])->findOrFail($id),'tempat-bertugas'=>TempatBertugas::findOrFail($id)};
        if ($kind==='ptj') {
            $before=$this->ptj($record);$code=strtoupper(trim($input['kod_ptj']));$district=$input['daerah'];
            $after=['kod_ptj'=>$code,'daerah'=>$district,'district_changed'=>$before['district_changed']||$before['daerah']!==$district];
            if (($record->kategori==='JPNT')!==($district==='JPNT')) $blocked[]='Daerah tidak sepadan dengan kategori PTJ.';
            if (Ptj::whereKeyNot($id)->whereRaw('upper(kod_ptj)=?',[$code])->exists()||DB::table(self::TABLE)->where('jenis','ptj')->where('rujukan_id','<>',$id)->whereRaw("data->>'kod_ptj' = ?",[$code])->exists()) $blocked[]='Kod PTJ telah digunakan oleh identiti lain.';
            if (($input['kategori']??$record->kategori)!==$record->kategori) $blocked[]='Perubahan kategori PTJ boleh mengubah kebenaran pusat dan kelayakan kewangan. Ia memerlukan penyelarasan peranan/pemetaan berasingan.';
            $query=Bidaan::where('ptj_id',$id);
        } elseif ($kind==='pemetaan') {
            if ($record->aktivitiKewangan->skopTerhad()) $blocked[]='Kod Aktiviti Pusat Kokurikulum (010802) dikunci mengikut skop Bidaan terhad.';
            $before=$this->mapping($record);$code=$input['kod_aktiviti'];$after=['kod_aktiviti'=>$code];
            $other=KodAktiviti::where('kod_aktiviti',$code)->first();
            if (!$record->kodAktiviti||$record->rujukanOs->dikecualikan||$record->kodAktiviti->aktiviti_kewangan_id!==$record->aktiviti_kewangan_id) $blocked[]='Pemetaan kanonik OS ini tidak tersedia untuk penggantian automatik.';
            if ($other&&$other->aktiviti_kewangan_id!==$record->aktiviti_kewangan_id) $blocked[]='Kod Aktiviti berada di bawah Aktiviti Kewangan lain.';
            $siblings=PemetaanOs::with('kodAktiviti')->where('aktiviti_kewangan_id',$record->aktiviti_kewangan_id)->where('rujukan_os_id',$record->rujukan_os_id)->whereKeyNot($id)->get();
            foreach ($siblings as $sibling) {
                foreach ([null,...array_keys($scope['active']),...array_keys($scope['future'])] as $cycle) {
                    if ($this->mapping($sibling,$cycle)['kod_aktiviti']===$code) $blocked[]='Kod gantian bertindih dengan pemetaan lain bagi OS ini.';
                }
            }
            $query=Bidaan::whereIn('aktiviti_kewangan_id',\App\Models\AktivitiKewangan::whereKey($record->aktiviti_kewangan_id)->orWhere('kod_aktiviti_induk_id',$record->aktiviti_kewangan_id)->pluck('id'))->whereHas('anggaran',fn($q)=>$q->where('rujukan_os_id',$record->rujukan_os_id));
            $warnings[]='Kod pengiraan kanonik dikekalkan. Kod perakaunan berkuat kuasa berubah tanpa memberikan akses baharu atau menukar formula OS.';
        } else {
            $before=['jenis'=>$record->jenis,'ptj_id'=>$record->ptj_id];$after=['jenis'=>$input['jenis'],'ptj_id'=>(int)$input['ptj_id']];
            $query=Bidaan::where('ptj_id',$record->ptj_id);
            $blocked[]='Perubahan skop Tempat Bertugas berkaitan rekod kewangan/pengguna tidak boleh dipindahkan secara automatik. Tambah rujukan gantian dan semak penugasan serta butiran aktif secara berasingan.';
        }
        if ($before===$after) $blocked[]='Tiada perubahan rujukan.';
        foreach ((clone $query)->whereIn('kitaran_id',array_keys($scope['active']+$scope['future']))->with(['ptj','anggaran.rujukanOs'])->orderBy('id')->get() as $bid) {
            $financial=['before'=>null,'after'=>null,'changed'=>false];
            if ($kind==='ptj'&&$bid->ptj->kategori!=='JPNT') $financial=$this->payrollImpact($bid,$after['daerah']??'', $updates,$warnings,$blocked);
            $rows[]=['cycle'=>$scope['active'][$bid->kitaran_id]??$scope['future'][$bid->kitaran_id],'ptj'=>$bid->ptj->nama,'bid'=>$bid->id,'status'=>$bid->status->value]+$financial;
            $state[$bid->id]=[$bid->semakan,$bid->status->value,$bid->anggaran->mapWithKeys(fn($a)=>[$a->id=>$a->semakan])->all(),$updates[$bid->id]['revision']??null];
            $bids[]=$bid->id;
            foreach ($bid->anggaran as $a) if ($kind!=='pemetaan'||$a->rujukan_os_id===$record->rujukan_os_id) $estimates[]=$a->id;
        }
        $closed=(clone $query)->whereIn('kitaran_id',array_keys($scope['closed']))->count();
        $versions=$kind==='tempat-bertugas'?[]:$this->versions($kind,$id);
        $blocked=array_values(array_unique($blocked));$warnings=array_values(array_unique($warnings));
        $fingerprint=hash('sha256',json_encode([$kind,$id,$before,$after,$scope,$versions,$state,$rows,$updates,$blocked],JSON_THROW_ON_ERROR));
        return compact('kind','id','before','after','scope','rows','closed','warnings','blocked','updates','bids','estimates','fingerprint');
    }

    private function put(string $kind,int $id,?int $cycle,array $data): void
    {
        $query=DB::table(self::TABLE)->where('jenis',$kind)->where('rujukan_id',$id)->where('kitaran_id',$cycle);
        $existing=$query->first(); $values=['data'=>json_encode($data,JSON_THROW_ON_ERROR),'updated_at'=>now()];
        if ($existing) $query->update($values+['semakan'=>(int)$existing->semakan+1]);
        else DB::table(self::TABLE)->insert($values+['jenis'=>$kind,'rujukan_id'=>$id,'kitaran_id'=>$cycle,'created_at'=>now(),'semakan'=>1]);
    }

    public function publish(string $kind,int $id,array $input,string $fingerprint,string $reason): void
    {
        DB::transaction(function () use($kind,$id,$input,$fingerprint,$reason){
            $actor=$this->guard->actor();abort_unless($actor->penugasanPeranan->contains('peranan',Peranan::Superadmin),403);
            DB::select('select pg_advisory_xact_lock(41620101, 8010)');
            Kitaran::orderBy('id')->lockForUpdate()->get();
            $impact=$this->preview($kind,$id,$input);
            abort_unless(hash_equals($impact['fingerprint'],$fingerprint),409,'Impak telah berubah. Semak semula.');
            abort_if($impact['blocked']!==[],409,implode(' ',$impact['blocked']));
            $this->audit->jalankan(Peranan::Superadmin,function()use($kind,$id,$impact,$reason){
                foreach (array_keys($impact['scope']['closed']) as $cycle) {
                    if (isset($this->versions($kind,$id)[(string)$cycle])) continue;
                    $old=$kind==='ptj'?$this->ptj(Ptj::findOrFail($id),$cycle):$this->mapping(PemetaanOs::findOrFail($id),$cycle);
                    $this->put($kind,$id,$cycle,$old);
                }
                if ($kind==='pemetaan') {
                    $mapping=PemetaanOs::findOrFail($id);
                    KodAktiviti::firstOrCreate(['kod_aktiviti'=>$impact['after']['kod_aktiviti']],['aktiviti_kewangan_id'=>$mapping->aktiviti_kewangan_id]);
                }
                $this->put($kind,$id,null,$impact['after']);
                foreach (array_keys($impact['scope']['active']+$impact['scope']['future']) as $cycle) $this->put($kind,$id,$cycle,$impact['after']);
                $this->cached=[];
                app(PenerbitanKadarPersonel::class)->applyDrafts($impact['updates']);
                Anggaran::whereKey(array_unique($impact['estimates']))->increment('semakan');
                Bidaan::whereKey(array_unique($impact['bids']))->increment('semakan');
                return new PeristiwaAudit('reference.structure.published',self::TABLE,$kind.':'.$id,$impact['before'],['values'=>$impact['after'],'active_cycles'=>array_keys($impact['scope']['active']),'future_cycles'=>array_keys($impact['scope']['future']),'impacts'=>$impact['rows']],$reason,true);
            });
        },3);
    }

    /** Current read projection only, including a reversion to the original district. */
    public function currentSnapshot(Bidaan $bid,array $snapshot): array
    {
        $state=$this->ptj($bid->ptj,$bid->kitaran_id);
        if ($state['district_changed']&&isset($snapshot['gaji']['workplaces'],$snapshot['gaji']['included'])) {
            $payroll=$snapshot['gaji'];$amount=$this->sum($this->recalculate($bid,$payroll['workplaces'],$this->district($bid)),$payroll['included']);
            if ($amount!==null) foreach ($snapshot['anggaran'] as &$estimate) {
                if ($estimate['kod_os']==='12000'&&$estimate['amaun_gaji']!==null) $estimate['amaun_gaji']=$amount;
            }
            unset($estimate);
        }
        if (empty($snapshot['anggaran'])) return $snapshot;
        $mappings=PemetaanOs::with('kodAktiviti')->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->whereIn('rujukan_os_id',array_column($snapshot['anggaran']??[],'rujukan_os_id'))->get()->groupBy('rujukan_os_id');
        foreach ($snapshot['anggaran'] as &$estimate) {
            foreach ($mappings->get($estimate['rujukan_os_id']??null,collect()) as $mapping) {
                $effective=$this->mapping($mapping,$bid->kitaran_id)['kod_aktiviti'];
                if (!$mapping->kodAktiviti) continue;
                $canonical=$mapping->kodAktiviti->kod_aktiviti;
                $original=$estimate['pemetaan_kod_aktiviti'][$canonical]??$canonical;
                if ($effective!==$original) $estimate['pemetaan_kod_aktiviti_semasa'][$original]=$effective;
            }
        }
        unset($estimate);
        return $snapshot;
    }
}
