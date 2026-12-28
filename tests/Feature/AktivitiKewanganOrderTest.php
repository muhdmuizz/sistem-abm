<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\{AktivitiKewangan,Ptj,User};
use App\Services\{RuangBidaPeruntukan,SkopAnalisis,UrusPermohonanPendaftaran};
use Database\Seeders\{AktivitiPermissionDefaultSeeder,OrganisationalReferenceSeeder,OsReferenceSeeder,TempatBertugasReferenceSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AktivitiKewanganOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_accounting_references_order_activity_families_consistently(): void
    {
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $expected=['Pengurusan Pentadbiran Negeri','PPN - Pusat Kokurikulum','Pendidikan Awal','Pendidikan Rendah','Pendidikan Menengah','Pendidikan Menengah - Tingkatan Enam','Pengurusan Asrama'];
        $activities=AktivitiKewangan::susunHierarki()->get();
        $this->assertSame($expected,$activities->pluck('nama')->all());
        $ids=$activities->modelKeys();
        $this->assertSame($ids,AktivitiKewangan::susunHierarki()->pluck('id')->all());
        $this->assertSame($ids,AktivitiKewangan::susunHierarki()->get(['id','nama'])->modelKeys());
        $subset=[$ids[1],$ids[4],$ids[5]];
        $this->assertSame($subset,AktivitiKewangan::whereIn('id',array_reverse($subset))->susunHierarki()->pluck('id')->all());
        $this->assertSame($ids,AktivitiKewangan::susunHierarki()->paginate(25)->getCollection()->modelKeys());

        $jpnt=Ptj::where('kategori','JPNT')->sole();
        $admin=User::factory()->create(['is_active'=>true,'ptj_id'=>$jpnt->id,'google_subject'=>'order-admin']);
        $admin->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->assertSame($ids,app(RuangBidaPeruntukan::class)->activities($admin,$jpnt)->modelKeys());
        $pairs=app(SkopAnalisis::class)->pairs($admin,null,'analisis');
        $this->assertSame($ids,collect($pairs)->pluck('activity')->unique('id')->pluck('id')->values()->all());

        $requester=User::factory()->create(['is_active'=>true,'ptj_id'=>$jpnt->id,'tempat_bertugas_id'=>$activities[1]->tempat_bertugas_terhad_id,'google_subject'=>'order-requester']);
        foreach(array_reverse($ids) as $id) $requester->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$jpnt->id,'aktiviti_kewangan_id'=>$id]);
        $this->assertSame($ids,app(UrusPermohonanPendaftaran::class)->activities($requester)->modelKeys());

        // Renaming a presentation label and adding an unmapped reference must not reorder the families.
        $activities[4]->forceFill(['nama'=>'ZZZ Menengah'])->save();
        $unmapped=AktivitiKewangan::create(['nama'=>'AAA Belum Dipetakan']);
        $this->assertSame([...$ids,$unmapped->id],AktivitiKewangan::susunHierarki()->pluck('id')->all());
    }
}
