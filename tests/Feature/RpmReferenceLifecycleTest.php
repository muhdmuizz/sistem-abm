<?php
namespace Tests\Feature;
use App\Enums\Peranan;
use App\Models\Ptj;
use App\Models\AktivitiKewangan;
use App\Models\ProgramAktiviti;
use App\Models\User;
use App\Services\UrusRujukanRpm;
use Database\Seeders\RpmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class RpmReferenceLifecycleTest extends TestCase
{
    use RefreshDatabase;
    public function test_rpm_lifecycle_preserves_source_and_protects_existing_selections(): void
    {
        $this->seed(RpmReferenceSeeder::class);
        $ptj=Ptj::create(['kod_ptj'=>'RPM-ADM','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $user=User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'google_subject'=>'rpm-lifecycle']);
        $act=AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $user->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$act->id]);
        $this->actingAs($user)->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->get(route('rpm.index'))->assertOk()->assertDontSee('Tambah Rujukan')->assertDontSee('reference-action-heading',false);
        $this->get(route('rpm.create','teras'))->assertForbidden();
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $r=app(UrusRujukanRpm::class);
        $initial=$this->get(route('rpm.index'))->assertOk()->assertSee('Objektif RPM')->assertSee('data-live-filter="rpm-list-results"',false);
        $strategyList=$this->get(route('rpm.index',['jenis'=>'strategi']))->assertOk()->assertSee('Objektif RPM');
        $empty=$this->get(route('rpm.index',['jenis'=>'strategi','q'=>'Tiada padanan 987654']))->assertOk()->assertSee('Tiada rujukan sepadan.');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            foreach (['rpm-live-teras'=>$initial,'rpm-live-strategi'=>$strategyList,'rpm-live-empty'=>$empty] as $name=>$response) {
                file_put_contents($directory.'/'.$name.'.html', preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 1800).'"', str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
            }
        }
        $teras=DB::table('teras_strategik')->orderBy('id')->first();
        $strategy=DB::table('strategi_rpm')->where('teras_strategik_id',$teras->id)->first();
        $initiative=DB::table('prakarsa_rpm')->where('strategi_id',$strategy->id)->first();
        $rev=$r->revision($teras);
        $this->put(route('rpm.update',['teras',$teras->id]),['nama'=>'Teras Ujian','semakan'=>$rev,'alasan'=>'Pembetulan ujian'])->assertRedirect();
        $this->assertDatabaseHas('teras_strategik',['id'=>$teras->id,'tajuk'=>$teras->tajuk,'nama_paparan'=>'Teras Ujian']);
        $this->seed(RpmReferenceSeeder::class);
        $this->assertDatabaseHas('teras_strategik',['id'=>$teras->id,'nama_paparan'=>'Teras Ujian']);
        $action=route('rpm.apply',['teras',$teras->id,'nyahaktifkan']);
        $this->post($action,['semakan'=>$rev,'alasan'=>'Ujian','disahkan'=>1])->assertConflict();
        $this->post($action,['semakan'=>$r->revision($r->row('teras',$teras->id)),'alasan'=>'Ujian','disahkan'=>1])->assertRedirect();
        $metadata=['teras_strategik_id'=>$teras->id,'strategi_id'=>$strategy->id,'prakarsa_id'=>$initiative->id];
        $old=(new ProgramAktiviti)->forceFill($metadata);
        $r->validateProgram($metadata,$old);
        try { $r->validateProgram($metadata,null); $this->fail('Inactive RPM parent accepted.'); } catch (ValidationException) { $this->assertTrue(true); }
        $this->post(route('rpm.apply',['teras',$teras->id,'aktifkan-semula']),['semakan'=>$r->revision($r->row('teras',$teras->id)),'alasan'=>'Ujian','disahkan'=>1])->assertRedirect();
        $data=['nama'=>'Prakarsa Ujian','nombor'=>999,'induk'=>$strategy->id,'rujukan_kelulusan'=>'Ujian sahaja','alasan'=>'Ujian tambah'];
        $this->post(route('rpm.store','prakarsa'),$data)->assertRedirect();
        $created=DB::table('prakarsa_rpm')->where('strategi_id',$strategy->id)->where('nombor',999)->first();
        $this->assertFalse($created->sumber_asal);
        $r->validateProgram(array_replace($metadata,['prakarsa_id'=>$created->id]),null);
        $this->post(route('rpm.apply',['prakarsa',$created->id,'padam']),['semakan'=>$r->revision($r->row('prakarsa',$created->id)),'alasan'=>'Ujian','disahkan'=>1])->assertConflict();
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'rpm.reference.created']);
    }
}
