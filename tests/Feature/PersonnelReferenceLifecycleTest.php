<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\Ptj;
use App\Models\User;
use App\Services\RujukanJawatan;
use App\Services\UrusRujukanPersonel;
use App\Services\DefinisiLebihMasa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PersonnelReferenceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_personnel_lifecycle_is_audited_and_keeps_canonical_rates_and_old_selections(): void
    {
        $ptj = Ptj::create(['kod_ptj'=>'PERSONEL-ADM','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $user = User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'google_subject'=>'personnel-lifecycle']);
        $activity = \App\Models\AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $user->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$activity->id]);
        $this->actingAs($user)->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->get(route('personnel.index'))->assertForbidden();
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->assertDatabaseCount('rujukan_personel', 131);
        $this->get(route('personnel.index', ['q'=>'AKAUNTAN / WA9']))->assertOk();
        $this->get(route('personnel.index', ['q'=>'AKAUNTAN']))->assertOk()->assertSee('AKAUNTAN')->assertSee('WA9');
        $this->get(route('personnel.create'))->assertOk()->assertSee('Rujukan Kelulusan');
        $r = app(UrusRujukanPersonel::class);
        $row = DB::table('rujukan_personel')->where('jawatan','AKAUNTAN')->where('gred','WA9')->first();
        $base = app(RujukanJawatan::class)->salaryRates()['AKAUNTAN']['WA9'];
        $revision = $r->revision($row);
        $this->get(route('personnel.edit',$row->id))->assertOk()->assertSee('Gred Asal');
        $this->put(route('personnel.update',$row->id),['semakan'=>$revision,'nama_jawatan'=>'AKAUNTAN UJIAN','nama_gred'=>'WA9 Ujian','alasan'=>'Ujian label'])->assertRedirect();
        $this->assertDatabaseHas('rujukan_personel',['id'=>$row->id,'jawatan'=>'AKAUNTAN','gred'=>'WA9','nama_jawatan'=>'AKAUNTAN UJIAN','nama_gred'=>'WA9 Ujian']);
        $this->assertSame($base,app(RujukanJawatan::class)->salaryRates()['AKAUNTAN']['WA9']);
        $this->post(route('personnel.apply',[$row->id,'nyahaktifkan']),['semakan'=>$revision,'alasan'=>'Stale','disahkan'=>1])->assertConflict();
        $this->get(route('personnel.confirm',[$row->id,'nyahaktifkan']))->assertOk()->assertSee('Nyahaktifkan');
        $this->post(route('personnel.apply',[$row->id,'nyahaktifkan']),['semakan'=>$r->revision($r->row($row->id)),'alasan'=>'Ujian nyahaktif','disahkan'=>1])->assertRedirect();
        $ref = app(RujukanJawatan::class);
        $this->assertNotContains('WA9',$ref->activeGrades()['AKAUNTAN']);
        $this->assertContains('WA9',$ref->grades()['AKAUNTAN']);
        $this->assertSame($base,$ref->salaryRates()['AKAUNTAN']['WA9']);
        $payload=(new DefinisiLebihMasa(2028))->source(['jawatan'=>'AKAUNTAN','gred'=>'WA9']);
        $ref->validatePayload($payload,$payload);
        try { $ref->validatePayload($payload); $this->fail('Inactive selection accepted'); } catch (ValidationException) { $this->assertTrue(true); }
        $this->post(route('personnel.apply',[$row->id,'aktifkan-semula']),['semakan'=>$r->revision($r->row($row->id)),'alasan'=>'Ujian aktif semula','disahkan'=>1])->assertRedirect();
        $this->assertContains('WA9',$ref->activeGrades()['AKAUNTAN']);
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'personnel.reference.nyahaktifkan','id_entiti'=>(string)$row->id]);
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'personnel.reference.aktifkan-semula','id_entiti'=>(string)$row->id]);
        $input=['jawatan'=>'JAWATAN UJIAN','gred'=>'WA9','klasifikasi'=>'KEWANGAN (W)','gaji_minimum'=>'2000','gaji_maksimum'=>'8000','gaji_median'=>'5000','kgt'=>'200','rujukan_kelulusan'=>'Rujukan ujian sahaja','alasan'=>'Ujian tambah'];
        $this->post(route('personnel.store'),$input)->assertRedirect();
        $this->assertContains('WA9',$ref->grades()['JAWATAN UJIAN']);
        $this->assertSame('5000.00',$ref->salaryRates()['JAWATAN UJIAN']['WA9']['median']);
        $this->assertCount(261,$ref->managedRows([],true));
        $this->assertCount(263,$ref->managedRows());
        $this->postJson(route('personnel.store'),$input)->assertUnprocessable();
        $this->postJson(route('personnel.store'),array_replace($input,['jawatan'=>'AKAUNTAN','gred'=>'W1']))->assertUnprocessable();
        $this->assertDatabaseCount('rujukan_personel',132);
    }
}
