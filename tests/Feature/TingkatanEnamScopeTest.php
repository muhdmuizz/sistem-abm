<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\{AktivitiKewangan,Bidaan,Kitaran,KodAktiviti,PemetaanOs,Ptj,RujukanOs,TetapanAksesPtj,User};
use App\Services\{AksesPeruntukan,KatalogDefinisiAnggaran,PautanFotostat,PemetaanAnalisisBidaan,RuangBidaPeruntukan,RujukanTingkatanEnam,SkopAnalisis,SkopPeranan};
use Database\Seeders\{AktivitiPermissionDefaultSeeder,OrganisationalReferenceSeeder,OsReferenceSeeder,TempatBertugasReferenceSeeder};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_child_cannot_own_a_new_accounting_code(): void
    {
        $this->seed([OrganisationalReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $child=AktivitiKewangan::where('nama_kanonik',RujukanTingkatanEnam::NAME)->sole();
        $this->expectException(QueryException::class);
        KodAktiviti::create(['aktiviti_kewangan_id'=>$child->id,'kod_aktiviti'=>'999999']);
    }
}
