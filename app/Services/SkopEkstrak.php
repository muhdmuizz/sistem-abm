<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Bidaan;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Authorise before reading any financial payload, including workplace-only preparation. */
final class SkopEkstrak
{
    public function __construct(private SkopAnalisis $analysis,private RuangBidaPeruntukan $workspace,
        private SkopPeranan $roles,private AliranSemakanBidaan $review) {}

    public function canUse(User $actor): bool { return $this->analysis->canUse($actor); }

    public function canExportAll(User $actor): bool
    {
        return $this->canUse($actor) && $actor->penugasanPeranan()->where('peranan',Peranan::Superadmin)->exists();
    }

    public function candidates(User $actor,Kitaran $cycle,string $perspective): array
    {
        abort_unless($this->canUse($actor),403);
        $pairs=$this->analysis->pairs($actor,null);
        $assignments=$actor->penugasanPeranan()->get();
        foreach($assignments as $assignment) {
            if($assignment->peranan!==Peranan::PenyediaAnggaran||$assignment->tempat_bertugas_id===null
                ||$assignment->tempat_bertugas_id!==$actor->tempat_bertugas_id) continue;
            $key=$assignment->aktiviti_kewangan_id.':'.$assignment->ptj_id;
            if(($pairs[$key]['work']??false)||!$this->workspace->canView($actor,$assignment->ptj_id,$assignment->aktiviti_kewangan_id)
                ||!TempatBertugas::whereKey($assignment->tempat_bertugas_id)->where('ptj_id',$assignment->ptj_id)->exists())continue;
            $ptj=Ptj::find($assignment->ptj_id);$activity=AktivitiKewangan::find($assignment->aktiviti_kewangan_id);
            if(!$ptj||!$activity)continue;
            $pairs[$key]=['ptj'=>$ptj,'activity'=>$activity,'work'=>true,'review'=>$pairs[$key]['review']??false,
                'refs'=>[],'workplace'=>$assignment->tempat_bertugas_id];
        }
        if($pairs===[])return [];
        $query=Bidaan::where('kitaran_id',$cycle->id)->with(['ptj','aktivitiKewangan','kitaran']);
        $query->where(function($where) use($pairs) {
            $grouped=collect($pairs)->groupBy(fn($p)=>$p['activity']->id);
            foreach($grouped as $activity=>$group)$where->orWhere(fn($q)=>$q->where('aktiviti_kewangan_id',$activity)
                ->whereIn('ptj_id',$group->pluck('ptj.id')->all()));
        });
        $allRefs=RujukanOs::untukPelaksanaan()->pluck('id')->map(fn($v)=>(int)$v)->all();
        $admin=$assignments->contains('peranan',Peranan::Superadmin);$result=[];
        foreach($query->orderBy('id')->get() as $bid) {
            if (!$bid->aktivitiKewangan->membenarkanPtj($bid->ptj_id)) continue;
            $pair=$pairs[$bid->aktiviti_kewangan_id.':'.$bid->ptj_id];
            $place=$pair['workplace']??null;
            $draft=$perspective==='semasa'&&$bid->diaktifkan&&$pair['work']&&in_array($bid->status,[StatusBidaan::DalamPenyediaan,StatusBidaan::Dikembalikan],true);
            if($perspective==='semasa'&&!$bid->diaktifkan)continue;
            $submission=null;
            if(!$draft) {
                $submitted=DB::table('penghantaran_bidaan as s')->where('s.bidaan_id',$bid->id)->orderByDesc('s.versi');
                if($perspective==='muktamad')$submitted->whereExists(fn($q)=>$q->from('keputusan_bidaan as k')->selectRaw('1')->whereColumn('k.penghantaran_id','s.id')->where('k.tindakan','muktamad'));
                $submission=$submitted->first(['s.id','s.versi']);
                if(!$submission)continue;
            }
            if(!$draft&&$pair['review']) { $refs=$bid->aktivitiKewangan->skopTerhad()
                    ? \App\Models\PemetaanOs::untukPelaksanaan()->where('aktiviti_kewangan_id',$bid->aktiviti_kewangan_id)->whereHas('rujukanOs',fn($q)=>$q->whereIn('kod_objek',RujukanPusatKokurikulum::OBJECTS))->pluck('rujukan_os_id')->unique()->values()->all() : $allRefs;$place=null; }
            elseif($place!==null) $refs=$this->workspace->catalogue($actor,$bid)->pluck('id')->map(fn($v)=>(int)$v)->all();
            else $refs=array_values(array_intersect($pair['refs'],$allRefs));
            if ($bid->ptj->kategori === 'IPG') $refs=array_values(array_intersect($refs,RujukanIpg::filterCatalogue(RujukanOs::untukPelaksanaan(),$bid->aktivitiKewangan)->pluck('id')->all()));
            if($refs===[])continue;
            $payrollDetail=$admin||(!$draft&&$pair['review'])||$this->roles->meliputi($actor->id,Peranan::PenyediaAnggaran,
                $bid->ptj_id,$bid->aktiviti_kewangan_id,$place,false);
            $role=$admin?Peranan::Superadmin:(!$draft&&$pair['review']?$this->review->reviewer($actor,$bid):null);
            if(!$role) foreach([Peranan::PenyediaAnggaran,Peranan::PenyediaBidaan,Peranan::PemantauBidaan] as $candidate) {
                if($this->roles->meliputi($actor->id,$candidate,$bid->ptj_id,$bid->aktiviti_kewangan_id,$place,false)){$role=$candidate;break;}
            }
            if(!$role) continue;
            $result[$bid->id]=compact('bid','refs','draft','submission','payrollDetail','place','role');
        }
        return $result;
    }
}
