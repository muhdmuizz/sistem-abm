<?php

namespace App\Services;

use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\PemetaanOs;
use App\Models\RujukanOs;
use Illuminate\Support\Facades\DB;

/** Definition selection is context-aware; it never grants financial access. */
class KatalogDefinisiAnggaran
{
    public function untuk(RujukanOs $os, Bidaan $bid, ?array $travelRates = null, bool $snapshotSummary=false): ?DefinisiAnggaran
    {
        if ($os->kod_objek === '21000' && $travelRates === null) {
            $locked = in_array($bid->status, [StatusBidaan::DalamSemakan, StatusBidaan::Muktamad], true);
            $submitted = $locked ? DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)
                ->orderByDesc('versi')->value('penerbitan_kadar_os21000_id') : null;
            $travelRates = app(RujukanKadarPerjalanan::class)->rows(
                $locked && $submitted === null ? null : $bid->kitaran_id, $submitted === null ? null : (int) $submitted,
            );
        }
        if ($bid->aktivitiKewangan->skopTerhad()) {
            if (!in_array($os->kod_objek, RujukanPusatKokurikulum::OBJECTS,true)
                || !PemetaanOs::untukPelaksanaan()->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())
                    ->where('rujukan_os_id',$os->id)->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti', RujukanPusatKokurikulum::CODE))->exists()) return null;
            return match ($os->kod_objek) {
                '21000' => new DefinisiPerjalanan($bid->kitaran->tahun,$travelRates),
                '26000' => app(RujukanKadarBerkongsi::class)->forCycle('raw',$bid->kitaran->tahun,$bid->kitaran_id,$bid->ptj_id,['Bukan Pukal']),
                '27000' => app(RujukanKadarBerkongsi::class)->forCycle('office',$bid->kitaran->tahun,$bid->kitaran_id,$bid->ptj_id),
                '28000' => app(RujukanKadarBerkongsi::class)->forCycle('maintenance',$bid->kitaran->tahun,$bid->kitaran_id),
                '29000' => new DefinisiUmumBerkumpulan($bid->kitaran->tahun,app(RujukanKadarUmum::class)->rows($bid->kitaran_id)),
                default => null, // Payroll remains handled by the shared JIK workflow.
            };
        }
        $travel=new DefinisiPerjalanan($bid->kitaran->tahun, $travelRates);
        if($travel->supports($os)){
            if($bid->aktivitiKewangan->namaKanonikPemetaan()!=='Pengurusan Pentadbiran Negeri')return null;
            $code=$os->butiran_perbelanjaan==='Perjalanan Sara Hidup (Umum)'?'010801':'010803';
            return PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists()?$travel:null;
        }

        $overtime=new DefinisiLebihMasa($bid->kitaran->tahun);
        if($overtime->supports($os)){
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>'010801','Pendidikan Rendah'=>'030219','Pendidikan Menengah'=>'030301','Pengurusan Asrama'=>'030313',default=>null};
            if($code===null)return null;
            if(!PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists())return null;
            if ($snapshotSummary) return new DefinisiLebihMasa($bid->kitaran->tahun);
            $programmes=[];$actor=auth()->user();
            $programmeQuery=app(RuangBidaPeruntukan::class)->admin($actor)
                ?\App\Models\ProgramAktiviti::where('bidaan_id',$bid->id)->where('ptj_id',$bid->ptj_id)
                :app(RuangProgramAktiviti::class)->query($actor,$bid);
            foreach($programmeQuery->orderBy('id')->get(['id','nama','tempat_bertugas_id']) as $p)if(trim($p->nama??'')!=='')$programmes['Program #'.$p->id.' — '.$p->nama]=['place'=>$p->tempat_bertugas_id];
            return new DefinisiLebihMasa($bid->kitaran->tahun,$programmes, $bid->kitaran_id === null ? [] : app(RujukanKadarBerkongsi::class)->overrides('personnel', $bid->kitaran_id));
        }

        $benefit=new DefinisiFaedah;
        if($benefit->supports($os)){
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>'010801','Pendidikan Menengah'=>'030301','Pengurusan Asrama'=>'030313',default=>null};
            if($code===null)return null;
            return PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists() ? app(RujukanKadarBerkongsi::class)->forCycle('benefit', $bid->kitaran->tahun, $bid->kitaran_id) : null;
        }

        $medical=new DefinisiPerubatan($bid->kitaran->tahun);
        if($medical->supports($os)){
            if($bid->aktivitiKewangan->namaKanonikPemetaan()!=='Pengurusan Pentadbiran Negeri')return null;
            return PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti','010804')->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists()?$medical:null;
        }

        $office=new DefinisiAlatPejabat($bid->ptj_id);
        if($office->supports($os)){
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>'010801','Pendidikan Rendah'=>'030219','Pendidikan Awal'=>'030101','Pendidikan Menengah'=>'030301','Pengurusan Asrama'=>'030313',default=>null};
            if($code===null)return null;
            return PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists()
                ? app(RujukanKadarBerkongsi::class)->forCycle('office', $bid->kitaran->tahun, $bid->kitaran_id, $bid->ptj_id) : null;
        }

        $raw=new DefinisiBahanMentah($bid->kitaran->tahun);
        if($raw->supports($os)){
            $codes=match($bid->aktivitiKewangan->namaKanonikPemetaan()){
                'Pengurusan Pentadbiran Negeri'=>['Bukan Pukal'=>'010801','Pukal'=>'010809'],
                'Pendidikan Rendah'=>['Bukan Pukal'=>'030219','Pukal'=>'030222'],
                'Pendidikan Awal'=>['Bukan Pukal'=>'030101'],
                'Pendidikan Menengah'=>['Bukan Pukal'=>'030301','Pukal'=>'030304'],
                'Pengurusan Asrama'=>['Bukan Pukal'=>'030313','Pukal'=>'030316'],default=>[],
            };
            $allowed=[];
            foreach($codes as $path=>$code)if(PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists())$allowed[]=$path;
            return $allowed
                ? app(RujukanKadarBerkongsi::class)->forCycle('raw', $bid->kitaran->tahun, $bid->kitaran_id, $bid->ptj_id, $allowed) : null;
        }

        $goods=new DefinisiPengangkutan;
        if($goods->supports($os)){
            $codes=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>['010801'],'Pendidikan Rendah'=>['030220'],'Pendidikan Awal'=>['030102'],'Pendidikan Menengah'=>['030301','030302'],'Pengurusan Asrama'=>['030313','030314'],default=>[]};
            if(!$codes)return null;
            return PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)->whereHas('kodAktiviti',fn($q)=>$q->whereIn('kod_aktiviti',$codes)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists() ? app(RujukanKadarBerkongsi::class)->forCycle('transport', $bid->kitaran->tahun, $bid->kitaran_id) : null;
        }

        $transfer=new DefinisiPertukaran($travelRates);
        if($transfer->supports($os)){
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>'010805','Pendidikan Rendah'=>'030220','Pendidikan Awal'=>'030102','Pendidikan Menengah'=>'030302','Pengurusan Asrama'=>'030314',default=>null};
            if($code===null)return null;
            return PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists()?$transfer:null;
        }

        $mystep=new DefinisiMystep($bid->kitaran->tahun);
        if($mystep->supports($os)) {
            $codes=match($bid->aktivitiKewangan->namaKanonikPemetaan()){
                'Pengurusan Pentadbiran Negeri'=>['MySTEP'=>'010812'],
                'Pendidikan Rendah'=>['MySTEP - Guru Ganti'=>'030223','MySTEP - Pembantu Pengurusan Murid (PPM) Ganti'=>'030226'],
                'Pendidikan Awal'=>['MySTEP - Guru Ganti'=>'030106','MySTEP - Pembantu Pengurusan Murid (PPM) Ganti'=>'030105'],
                'Pendidikan Menengah'=>['MySTEP - Guru Ganti'=>'030305','MySTEP - Pembantu Pengurusan Murid (PPM) Ganti'=>'030309'],default=>[],
            };
            $code=$codes[$os->butiran_perbelanjaan] ?? null;if($code===null)return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($query)=>$query->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped ? app(RujukanKadarBerkongsi::class)->forCycle('mystep', $bid->kitaran->tahun, $bid->kitaran_id) : null;
        }

        $pakej=new DefinisiPakejBerkumpulan($bid->kitaran->tahun);
        if($pakej->supports($os)) {
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){
                'Pengurusan Pentadbiran Negeri'=>'010810','Pendidikan Rendah'=>'030225','Pendidikan Awal'=>'030104',
                'Pendidikan Menengah'=>'030307','Pengurusan Asrama'=>'030317',default=>null,
            };
            if($code===null)return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($query)=>$query->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped?$pakej:null;
        }

        if(RujukanKadarUmum::supports($os)){
            $umum=new DefinisiUmumBerkumpulan($bid->kitaran->tahun, app(RujukanKadarUmum::class)->rows($bid->kitaran_id));
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>'010801','Pendidikan Rendah'=>'030219','Pendidikan Awal'=>'030101','Pendidikan Menengah'=>'030301','Pengurusan Asrama'=>'030313',default=>null};
            if($code===null)return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped?$umum:null;
        }

        $photocopier=new DefinisiSewaanFotostat($bid->kitaran->tahun);
        if($photocopier->supports($os)){
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>'010807','Pendidikan Rendah'=>'030221','Pendidikan Menengah'=>'030303','Pengurusan Asrama'=>'030315',default=>null};
            if($code===null)return null;
            return PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists()?$photocopier:null;
        }

        $meter=new DefinisiBacaanMeter($bid->kitaran->tahun);
        if($meter->supports($os)) {
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){
                'Pengurusan Pentadbiran Negeri'=>'010807','Pendidikan Rendah'=>'030221',
                'Pendidikan Menengah'=>'030303','Pengurusan Asrama'=>'030315',default=>null,
            };
            if($code===null)return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped?$meter:null;
        }

        $rental=new DefinisiSewaanUmum($bid->kitaran->tahun);
        if($rental->supports($os)){
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){'Pengurusan Pentadbiran Negeri'=>'010801','Pendidikan Rendah'=>'030219','Pendidikan Awal'=>'030101','Pendidikan Menengah'=>'030301','Pengurusan Asrama'=>'030313',default=>null};
            if($code===null)return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($q)=>$q->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped?$rental:null;
        }

        $food = app(DefinisiAnggaran::class);
        if ($food->supports($os)) { return app(RujukanKadarBerkongsi::class)->forCycle('food', $bid->kitaran->tahun, $bid->kitaran_id); }

        $maintenance=app(DefinisiPenyelenggaraan::class);
        if ($maintenance->supports($os)) {
            return app(RujukanKadarBerkongsi::class)->forCycle('maintenance', $bid->kitaran->tahun, $bid->kitaran_id);
        }

        $utilities=app(DefinisiPerhubunganUtiliti::class);
        if($utilities->supports($os)) {
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){
                'Pengurusan Pentadbiran Negeri'=>'010801','Pendidikan Rendah'=>'030219','Pendidikan Awal'=>'030101',
                'Pendidikan Menengah'=>'030301','Pengurusan Asrama'=>'030313',default=>null,
            };
            if($code===null)return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($query)=>$query->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped?$utilities:null;
        }

        $uniform=app(DefinisiPakaianSeragam::class);
        if($uniform->supports($os)) {
            if($bid->aktivitiKewangan->namaKanonikPemetaan()!=='Pengurusan Pentadbiran Negeri')return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($query)=>$query->where('kod_aktiviti','010808')->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped ? app(RujukanKadarBerkongsi::class)->forCycle('uniform', $bid->kitaran->tahun, $bid->kitaran_id) : null;
        }

        $touch=app(DefinisiTouchNgo::class);
        if($touch->supports($os)) {
            $code=match($bid->aktivitiKewangan->namaKanonikPemetaan()){
                'Pengurusan Pentadbiran Negeri'=>'010809','Pendidikan Menengah'=>'030304','Pengurusan Asrama'=>'030316',default=>null,
            };
            if($code===null)return null;
            $mapped=PemetaanOs::where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan())->where('rujukan_os_id',$os->id)
                ->whereHas('kodAktiviti',fn($query)=>$query->where('kod_aktiviti',$code)->where('aktiviti_kewangan_id',$bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped?$touch:null;
        }

        $taska = app(DefinisiTaska::class);
        if ($taska->supports($os)) {
            if ($bid->aktivitiKewangan->namaKanonikPemetaan() !== 'Pengurusan Pentadbiran Negeri') { return null; }
            $mapped = PemetaanOs::where('aktiviti_kewangan_id', $bid->aktivitiKewangan->idPemetaan())
                ->where('rujukan_os_id', $os->id)
                ->whereHas('kodAktiviti', fn ($query) => $query->where('kod_aktiviti', '010102')
                    ->where('aktiviti_kewangan_id', $bid->aktivitiKewangan->idPemetaan()))->exists();
            return $mapped ? app(RujukanKadarBerkongsi::class)->forCycle('taska', $bid->kitaran->tahun, $bid->kitaran_id) : null;
        }

        $sbk = app(DefinisiUtilitiSbk::class);
        if (! $sbk->supports($os)) { return null; }
        $code = match ($bid->aktivitiKewangan->namaKanonikPemetaan()) {
            'Pendidikan Rendah' => '030228',
            'Pendidikan Menengah' => '030310',
            default => null,
        };
        if ($code === null) { return null; }
        $mapped = PemetaanOs::where('aktiviti_kewangan_id', $bid->aktivitiKewangan->idPemetaan())
            ->where('rujukan_os_id', $os->id)
            ->whereHas('kodAktiviti', fn ($query) => $query->where('kod_aktiviti', $code)
                ->where('aktiviti_kewangan_id', $bid->aktivitiKewangan->idPemetaan()))->exists();
        return $mapped ? $sbk : null;
    }
}
