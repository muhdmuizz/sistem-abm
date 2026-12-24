<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\User;
use App\Services\RuangBidaPeruntukan;
use Database\Seeders\AktivitiPermissionDefaultSeeder;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\OsReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PtjHierarchyTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_ptj_hierarchy_is_consistent_across_reference_lists_and_selectors(): void
    {
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $hq=Ptj::where('kategori','JPNT')->sole();
        $actor=User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,
            'tempat_bertugas_id'=>$hq->tempatBertugas()->firstOrFail()->id,'google_subject'=>'hierarchy-test']);
        $actor->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($actor->fresh())->withSession(['abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp,'abm_access_revision'=>$actor->fresh()->access_revision]);
        $expected=Ptj::susunHierarki()->get();
        $check=function($ptjs) {
            $this->assertSame(Ptj::CATEGORY_ORDER,collect($ptjs)->pluck('kategori')->unique()->values()->all());
            $this->assertSame(['JPNT'=>1,'PPD'=>8,'SMK PTJ'=>60,'IPG'=>1],collect($ptjs)->countBy('kategori')->all());
            $this->assertSame('JPNT',collect($ptjs)->first()->kategori);
            $this->assertSame('IPG',collect($ptjs)->last()->kategori);
        };
        $check($expected);
        $check(app(RuangBidaPeruntukan::class)->ptjs($actor));
        $cycle=Kitaran::create(['tahun'=>2028]);
        $check($this->get(route('phases.create',$cycle->id))->assertOk()->viewData('ptjs'));
        $check($this->get(route('users.create'))->assertOk()->viewData('ptjs'));
        $check($this->get(route('analysis.index',['kitaran_id'=>$cycle->id]))->assertOk()->viewData('ptjs'));
        $allRefs=collect();$allPermissions=collect();
        foreach([1,2,3] as $page) {
            $ref=$this->get(route('references',['section'=>'ptj','page'=>$page]))->assertOk();
            $this->assertSame(Ptj::CATEGORY_ORDER,array_keys($ref->viewData('filterOptions')['kategori'][2]));
            $allRefs=$allRefs->concat($ref->viewData('records')->items());
            $allPermissions=$allPermissions->concat($this->get(route('permissions.index',['page'=>$page]))->assertOk()->viewData('ptjs')->items());
        }
        $check($allRefs);$check($allPermissions);
        $this->assertSame($expected->modelKeys(),$allRefs->pluck('id')->all());
        $this->assertSame($expected->modelKeys(),$allPermissions->pluck('id')->all());
    }
}
