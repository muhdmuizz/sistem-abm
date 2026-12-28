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
    public function test_operational_relocation_preserves_original_historical_source_records_and_blocks_legacy_bidding(): void
    {
        $this->seed([\Database\Seeders\OrganisationalReferenceSeeder::class,\Database\Seeders\OsReferenceSeeder::class,\Database\Seeders\AktivitiPermissionDefaultSeeder::class]);
        RujukanIpg::upgradeExisting();
        $source=Ptj::where('kod_ptj',RujukanIpg::CODE)->sole();
        $parent=Ptj::where('kod_ptj',RujukanIpg::PARENT_PPD_CODE)->sole();
        $hq=Ptj::where('kategori','JPNT')->sole();
        $early=AktivitiKewangan::where('nama_kanonik','Pendidikan Awal')->sole();
        $admin=\App\Models\User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'migration-fixture']);
        $import=DB::table('import_perbelanjaan_sejarah')->insertGetId(['tahun'=>2025,'nama_fail'=>'synthetic.xlsx','helaian'=>'2025',
            'sha256'=>hash('sha256','ipg-upgrade'),'cap_data'=>hash('sha256','ipg-source'),'status'=>'draf','bil_baris'=>1,
            'bil_bukan_disember'=>0,'bil_ralat'=>0,'ralat'=>'[]','jumlah_belanja'=>'123.45','diimport_oleh'=>$admin->id,
            'catatan_sumber'=>'Synthetic historical IPG','created_at'=>now(),'updated_at'=>now()]);
        DB::table('butiran_perbelanjaan_sejarah')->insert(['import_id'=>$import,'aktiviti_kewangan_id'=>$early->id,
            'ptj_id'=>$source->id,'program_asal'=>'Pendidikan Awal','kod_ptj_asal'=>RujukanIpg::CODE,'nama_ptj_asal'=>RujukanIpg::NAME,
            'kod_aktiviti_asal'=>'030101','kod_objek'=>'11000','butiran_asal'=>'Gaji Ujian','baris_sumber'=>2,'belanja_bersih'=>'123.45']);
        $before=DB::table('butiran_perbelanjaan_sejarah')->get()->toJson();
        $beforeSettings=DB::table('tetapan_akses_ptj')->orderBy('id')->get()->toJson();
        RujukanIpg::relocateOperationalWorkplace();
        $this->assertSame($before,DB::table('butiran_perbelanjaan_sejarah')->get()->toJson());
        $this->assertSame($beforeSettings,DB::table('tetapan_akses_ptj')->orderBy('id')->get()->toJson());
        $this->assertNotNull($source->fresh()->nyahaktif_pada);
        $this->assertFalse(Ptj::untukBidaan()->whereKey($source->id)->exists());
        $this->assertTrue(Ptj::untukBidaan()->whereKey($parent->id)->exists());
        $this->assertSame(1,$parent->tempatBertugas()->where('jenis','ipg')->count());
        $this->assertDatabaseCount('pemetaan_ptj_sejarah',1);
        $this->assertDatabaseCount('penugasan_peranan',0);
        $this->assertDatabaseCount('bidaan',0);
        RujukanIpg::relocateOperationalWorkplace();
        $this->assertDatabaseCount('pemetaan_ptj_sejarah',1);
        $this->assertSame($before,DB::table('butiran_perbelanjaan_sejarah')->get()->toJson());
    }

    public function test_relocation_refuses_to_reassign_an_existing_ipg_user(): void
    {
        $this->seed([\Database\Seeders\OrganisationalReferenceSeeder::class,\Database\Seeders\OsReferenceSeeder::class,\Database\Seeders\AktivitiPermissionDefaultSeeder::class]);
        RujukanIpg::upgradeExisting();
        $source=Ptj::where('kod_ptj',RujukanIpg::CODE)->sole();
        $place=$source->tempatBertugas()->sole();
        \App\Models\User::factory()->create(['is_active'=>true,'ptj_id'=>$source->id,'tempat_bertugas_id'=>$place->id,'google_subject'=>'ipg-existing-user']);
        try {
            RujukanIpg::relocateOperationalWorkplace();
            $this->fail('An existing IPG user must not be moved implicitly.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('penyelarasan manual',$e->getMessage());
        }
        $this->assertDatabaseCount('pemetaan_ptj_sejarah',0);
        $this->assertNull($source->fresh()->nyahaktif_pada);
        $this->assertNull($place->fresh()->nyahaktif_pada);
    }

}
