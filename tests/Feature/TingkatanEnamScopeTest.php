<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\{AktivitiKewangan,Bidaan,Kitaran,KodAktiviti,PemetaanOs,Ptj,RujukanOs,TetapanAksesPtj,User};
use App\Services\{AksesPeruntukan,KatalogDefinisiAnggaran,PautanFotostat,PemetaanAnalisisBidaan,RuangBidaPeruntukan,RujukanTingkatanEnam,SkopAnalisis,SkopPeranan};
use Database\Seeders\{AktivitiPermissionDefaultSeeder,OrganisationalReferenceSeeder,OsReferenceSeeder,TempatBertugasReferenceSeeder};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TingkatanEnamScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_catalogue_with_separate_scope_and_no_historical_attribution(): void
    {
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class]);
        $parent = AktivitiKewangan::where('nama_kanonik',RujukanTingkatanEnam::PARENT)->sole();
        $school = Ptj::where('kategori','SMK PTJ')->firstOrFail();
        $otherSchool = Ptj::where('kategori','SMK PTJ')->whereKeyNot($school->id)->firstOrFail();
        $refs = PemetaanOs::untukPelaksanaan()->where('aktiviti_kewangan_id',$parent->id)->pluck('rujukan_os_id')->unique()->sort()->values();
        $codeCount = KodAktiviti::count();
        $mappingCount = PemetaanOs::count();
        TetapanAksesPtj::create(['ptj_id'=>$school->id,'aktiviti_kewangan_id'=>$parent->id,'dibenarkan'=>false]);
        foreach ($refs as $id) foreach (['JPNT','PPD','SMK PTJ'] as $category) {
            TetapanAksesPtj::create(['kategori_ptj'=>$category,'aktiviti_kewangan_id'=>$parent->id,'rujukan_os_id'=>$id,'dibenarkan'=>true]);
        }
        $this->seed(AktivitiPermissionDefaultSeeder::class);
        $child = AktivitiKewangan::where('nama_kanonik',RujukanTingkatanEnam::NAME)->sole();
        $this->assertNotSame($parent->id,$child->id);
        $this->assertSame($parent->id,$child->idPemetaan());
        $this->assertSame($codeCount,KodAktiviti::count());
        $this->assertSame($mappingCount,PemetaanOs::count());
        $this->assertDatabaseCount('bidaan',0);
        $this->assertDatabaseCount('penugasan_peranan',0);
        $access = app(AksesPeruntukan::class);
        $this->assertFalse($access->bolehAksesAktiviti($school->id,$child->id));
        $this->assertTrue($access->bolehAksesAktiviti($otherSchool->id,$child->id));
        $this->assertFalse($access->bolehAksesAktiviti(Ptj::where('kategori','IPG')->sole()->id,$child->id));
        foreach (['JPNT','PPD','SMK PTJ'] as $category) {
            $ptj = $category==='SMK PTJ' ? $otherSchool : Ptj::where('kategori',$category)->firstOrFail();
            foreach (RujukanOs::all() as $os) {
                $this->assertSame($access->bolehAksesOs($ptj->id,$parent->id,$os->id),$access->bolehAksesOs($ptj->id,$child->id,$os->id));
            }
        }
        $ptj=Ptj::where('kategori','JPNT')->sole();
        $actor=User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'tempat_bertugas_id'=>$ptj->tempatBertugas()->firstOrFail()->id,'google_subject'=>'t6-scope-test']);
        $actor->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$parent->id]);
        $this->assertFalse(app(SkopPeranan::class)->meliputi($actor->id,Peranan::PenyediaBidaan,$ptj->id,$child->id));
        $actor->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$child->id]);
        $cycle=Kitaran::create(['tahun'=>2028]);
        $a=Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$parent->id]);
        $b=Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$child->id]);
        $this->actingAs($actor);
        $workspace=app(RuangBidaPeruntukan::class);
        $this->assertSame($refs->all(),$workspace->catalogue($actor,$b)->pluck('id')->sort()->values()->all());
        foreach ($workspace->catalogue($actor,$b) as $os) {
            $one=app(KatalogDefinisiAnggaran::class)->untuk($os,$a,[]);
            $two=app(KatalogDefinisiAnggaran::class)->untuk($os,$b,[]);
            $this->assertSame($one ? get_class($one) : null, $two ? get_class($two) : null);
            $this->assertSame(app(PemetaanAnalisisBidaan::class)->current($a,$os->id),app(PemetaanAnalisisBidaan::class)->current($b,$os->id));
        }
        $this->assertSame(array_map(fn($r)=>$r->id,app(PautanFotostat::class)->pair($a)),array_map(fn($r)=>$r->id,app(PautanFotostat::class)->pair($b)));
        $pairs=app(SkopAnalisis::class)->pairs($actor,null,'analisis');
        $this->assertSame([],$pairs[$child->id.':'.$ptj->id]['history']);
        $this->assertNotEmpty($pairs[$parent->id.':'.$ptj->id]['history']);
        $this->assertNotSame($a->id,$b->id);
        $this->seed(AktivitiPermissionDefaultSeeder::class);
        $this->assertSame($child->id,AktivitiKewangan::where('nama_kanonik',RujukanTingkatanEnam::NAME)->sole()->id);
    }

    public function test_upgrade_preserves_existing_financial_records_and_historical_totals(): void
    {
        $migration = require database_path('migrations/2026_12_28_040000_add_tingkatan_enam_shared_activity_codes.php');
        $migration->down();
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $parent=AktivitiKewangan::where('nama_kanonik',RujukanTingkatanEnam::PARENT)->sole();
        $ptj=Ptj::where('kategori','JPNT')->sole();
        $actor=User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'tempat_bertugas_id'=>$ptj->tempatBertugas()->firstOrFail()->id,'google_subject'=>'t6-upgrade-test']);
        $actor->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$parent->id]);
        $cycle=Kitaran::create(['tahun'=>2028]);
        $bid=Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$parent->id]);
        $ref=PemetaanOs::untukPelaksanaan()->where('aktiviti_kewangan_id',$parent->id)->whereHas('rujukanOs',fn($q)=>$q->where('kod_objek','11000'))->firstOrFail()->rujukan_os_id;
        TetapanAksesPtj::create(['kategori_ptj'=>'JPNT','aktiviti_kewangan_id'=>$parent->id,'rujukan_os_id'=>$ref,'dibenarkan'=>true]);
        $id=DB::table('import_perbelanjaan_sejarah')->insertGetId([
            'tahun'=>2025,'nama_fail'=>'synthetic.xlsx','helaian'=>'Disember','sha256'=>str_repeat('a',64),'cap_data'=>str_repeat('b',64),
            'status'=>'disahkan','bil_baris'=>1,'bil_bukan_disember'=>0,'bil_ralat'=>0,'ralat'=>'[]','jumlah_belanja'=>'1234.56',
            'diimport_oleh'=>$actor->id,'disahkan_oleh'=>$actor->id,'catatan_sumber'=>'Synthetic regression','disahkan_pada'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('butiran_perbelanjaan_sejarah')->insert([
            'import_id'=>$id,'aktiviti_kewangan_id'=>$parent->id,'ptj_id'=>$ptj->id,'program_asal'=>$parent->nama,
            'kod_ptj_asal'=>$ptj->kod_ptj,'nama_ptj_asal'=>$ptj->nama,'kod_aktiviti_asal'=>'030301','kod_objek'=>'11000',
            'butiran_asal'=>'Gajl dan Upahan','baris_sumber'=>1,'belanja_bersih'=>'1234.56',
        ]);
        $tables=['bidaan','anggaran','penugasan_peranan','kod_aktivitis','pemetaan_os','import_perbelanjaan_sejarah','butiran_perbelanjaan_sejarah'];
        $snapshot=fn()=>collect($tables)->mapWithKeys(fn($table)=>[$table=>DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $before=$snapshot();
        $migration->up();
        $this->assertSame($before,$snapshot());
        $child=AktivitiKewangan::where('nama_kanonik',RujukanTingkatanEnam::NAME)->sole();
        $actor->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$child->id]);
        $pairs=app(SkopAnalisis::class)->pairs($actor,null,'analisis');
        $report=app(\App\Services\AnalisisBidaan::class);
        $sources=[2025=>['id'=>$id,'provisional'=>false]];
        $combined=$report->report($cycle,$pairs,['11000'],$sources,'semasa',2025,[]);
        $childOnly=$report->report($cycle,[$child->id.':'.$ptj->id=>$pairs[$child->id.':'.$ptj->id]],['11000'],$sources,'semasa',2025,[]);
        $this->assertSame('1234.56',(string)$combined['total']['history'][2025]);
        $this->assertNull($childOnly['total']['history'][2025]);
        $this->assertSame($bid->id,Bidaan::sole()->id);
    }

    public function test_child_cannot_own_a_new_accounting_code(): void
    {
        $this->seed([OrganisationalReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $child=AktivitiKewangan::where('nama_kanonik',RujukanTingkatanEnam::NAME)->sole();
        $this->expectException(QueryException::class);
        KodAktiviti::create(['aktiviti_kewangan_id'=>$child->id,'kod_aktiviti'=>'999999']);
    }
}
