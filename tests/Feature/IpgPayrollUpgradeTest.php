<?php

namespace Tests\Feature;

use App\Models\AktivitiKewangan;
use App\Models\KodAktiviti;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TetapanAksesPtj;
use App\Services\RujukanIpg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class IpgPayrollUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_upgrade_preexisting_reference_inventory_adds_only_ipg_and_preserves_original_settings(): void
    {
        $hq=Ptj::forceCreate(['kod_ptj'=>'41620101','nama'=>'JPNT','nama_kanonik'=>'JPNT','kategori'=>'JPNT','daerah'=>'JPNT']);
        foreach(['Pengurusan Pentadbiran Negeri','Pendidikan Awal','Pendidikan Rendah','Pendidikan Menengah','Pengurusan Asrama'] as $name) {
            $a=AktivitiKewangan::forceCreate(['nama'=>$name,'nama_kanonik'=>$name]);
            TetapanAksesPtj::create(['kategori_ptj'=>'JPNT','aktiviti_kewangan_id'=>$a->id,'rujukan_os_id'=>null,'dibenarkan'=>false]);
        }
        $early=AktivitiKewangan::where('nama_kanonik','Pendidikan Awal')->sole();
        $code=KodAktiviti::create(['aktiviti_kewangan_id'=>$early->id,'kod_aktiviti'=>'030101']);
        foreach(RujukanIpg::OBJECTS as $object) {
            $os=RujukanOs::create(['kod_objek'=>$object,'butiran_perbelanjaan'=>'Ujian '.$object]);
            PemetaanOs::create(['aktiviti_kewangan_id'=>$early->id,'kod_aktiviti_id'=>$code->id,'rujukan_os_id'=>$os->id,'singkatan_sumber'=>'Pendidikan Awal','butiran_asal'=>'Ujian '.$object,'status_sumber'=>'Eligible reference']);
        }
        $before=DB::table('tetapan_akses_ptj')->get()->toJson();
        $this->assertDatabaseMissing('ptjs',['kod_ptj'=>RujukanIpg::CODE]);
        RujukanIpg::upgradeExisting();
        $ipg=Ptj::where('kod_ptj',RujukanIpg::CODE)->sole();
        $this->assertDatabaseCount('ptjs',2);
        $this->assertSame('IPG',$ipg->kategori);
        $this->assertDatabaseCount('tempat_bertugas',1);
        $this->assertSame($before,DB::table('tetapan_akses_ptj')->where('kategori_ptj','JPNT')->get()->toJson());
        $this->assertSame(8, TetapanAksesPtj::where('kategori_ptj','IPG')->count());
        $this->assertDatabaseCount('bidaan',0);
        $this->assertDatabaseCount('penugasan_peranan',0);
        RujukanIpg::upgradeExisting();
        $this->assertSame($ipg->id,Ptj::where('kod_ptj',RujukanIpg::CODE)->sole()->id);
        $this->assertSame($hq->id,Ptj::where('kod_ptj','41620101')->sole()->id);
    }
}
