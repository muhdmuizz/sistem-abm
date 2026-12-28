<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\PermohonanPendaftaran;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use Database\Seeders\AktivitiPermissionDefaultSeeder;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PermohonanPendaftaranTest extends TestCase
{
    use RefreshDatabase;

    private Ptj $ptj;
    private TempatBertugas $place;
    private AktivitiKewangan $activity;
    private User $admin;
    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();
        config(['google.workspace_domains'=>['moe.gov.my']]);
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $this->ptj=Ptj::where('kategori','JPNT')->sole();
        $this->activity=AktivitiKewangan::where('singkatan','PPN')->sole();
        $this->place=TempatBertugas::where('ptj_id',$this->ptj->id)->where('nama','Sektor Pengurusan')->sole();
        $this->admin=$this->actor(Peranan::Superadmin);
        $this->requester=$this->actor(Peranan::PenolongPenyediaBidaan);
        $this->login($this->requester);
    }

    private function actor(Peranan $role,?Ptj $ptj=null,?AktivitiKewangan $activity=null): User
    {
        $ptj ??= $this->ptj; $activity ??= $this->activity;
        $user=User::factory()->create();
        $user->forceFill(['is_active'=>true,'ptj_id'=>$ptj->id,'google_subject'=>'registration-'.$user->id])->save();
        $tuple=match($role){
            Peranan::Superadmin=>[],
            Peranan::KetuaBidaan,Peranan::PenyeliaBidaan,Peranan::PemantauBidaan=>['aktiviti_kewangan_id'=>$activity->id],
            default=>['ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$activity->id],
        };
        $user->penugasanPeranan()->create(['peranan'=>$role]+$tuple);
        return $user->fresh();
    }

    private function login(User $user): void
    {
        $this->actingAs($user->fresh())->withSession(['abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp,'abm_access_revision'=>$user->fresh()->access_revision]);
    }

    private function input(array $replace=[]): array
    {
        return array_replace(['nama'=>'PEGAWAI UJIAN','email'=>'TEST.NOMINEE@moe.gov.my','aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id],$replace);
    }

    private function nominate(array $replace=[]): PermohonanPendaftaran
    {
        $this->post(route('registration.store'),$this->input($replace))->assertRedirect(route('registration.index'));
        return PermohonanPendaftaran::latest('id')->firstOrFail();
    }

    private function decide(PermohonanPendaftaran $entry,string $action='diluluskan')
    {
        return $this->post(route('users.registrations.decide',$entry->id),['tindakan'=>$action,'alasan'=>'Ujian kelulusan']);
    }

    private function capture(string $name,$response): void
    {
        if(getenv('ABM_UI_CAPTURE')!=='1') return;
        $dir=storage_path('app/ui-qa'); if(!is_dir($dir))mkdir($dir,0775,true);
        foreach(['abm.css','abm.js','jata-negara.png'] as $asset)copy(public_path($asset),$dir.'/'.$asset);
        file_put_contents($dir.'/'.$name.'.html',preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
    }

    public function test_penolong_requests_without_grant_and_admin_approves_exact_workplace_with_audit(): void
    {
        $form=$this->get(route('registration.create'))->assertOk()->assertSee('E-mel MyGovUC')->assertDontSee('name="ptj_id"',false);
        $this->capture('registration-form',$form);
        $req=$this->nominate(['ptj_id'=>999,'peranan'=>'superadmin']);
        $this->assertSame('menunggu',$req->status);
        $this->assertSame($this->ptj->id,$req->ptj_id);
        $this->assertSame('test.nominee@moe.gov.my',$req->email);
        $this->assertDatabaseMissing('users',['email'=>$req->email]);
        $this->assertDatabaseHas('rekod_audit',['pelaku_id'=>$this->requester->id,'peranan'=>'penolong_penyedia_bidaan','tindakan'=>'access.registration_requested']);
        $this->capture('registration-requester-list',$this->get(route('registration.index'))->assertOk()->assertSee('Menunggu Kelulusan')->assertSee('PEGAWAI UJIAN'));
        $this->capture('registration-requester-detail',$this->get(route('registration.show',$req->id))->assertOk()->assertSee('Tarik Balik'));
        $this->decide($req)->assertForbidden();
        $this->login($this->admin);
        $this->get(route('users.index'))->assertOk()->assertSee('Senarai Pengguna')->assertSee('Permohonan Pendaftaran');
        $this->capture('registration-admin-list',$this->get(route('users.registrations.index'))->assertOk()->assertSee('Menunggu Kelulusan'));
        $this->capture('registration-admin-detail',$this->get(route('users.registrations.show',$req->id))->assertOk()->assertSee('Keputusan Superadmin')->assertSee('Tiada Penyedia Anggaran aktif dalam skop ini.')->assertSee('Belum berdaftar dengan e-mel ini.'));
        $this->decide($req)->assertRedirect(route('users.registrations.show',$req->id));
        $req->refresh(); $this->assertSame('diluluskan',$req->status);
        $target=User::findOrFail($req->pengguna_diluluskan_id);
        $this->assertSame($this->ptj->id,$target->ptj_id);
        $this->assertSame($this->place->id,$target->tempat_bertugas_id);
        $this->assertNull($target->google_subject);
        $this->assertTrue($target->is_active);
        $assignment=$target->penugasanPeranan()->sole();
        $this->assertSame(Peranan::PenyediaAnggaran,$assignment->peranan);
        $this->assertSame($this->place->id,$assignment->tempat_bertugas_id);
        $this->assertSame($this->activity->id,$assignment->aktiviti_kewangan_id);
        $this->assertSame($assignment->id,$req->penugasan_diluluskan_id);
        $this->assertDatabaseHas('rekod_audit',['pelaku_id'=>$this->admin->id,'peranan'=>'superadmin','tindakan'=>'access.registration_approved']);
        $this->decide($req)->assertConflict();
        $this->assertSame(1,$target->penugasanPeranan()->count());
    }

    public function test_admin_status_filter_defaults_to_pending_and_preserves_explicit_all_statuses(): void
    {
        $pending=$this->nominate(['nama'=>'PENDING TEST','email'=>'pending-filter@moe.gov.my']);
        $decided=$this->nominate(['nama'=>'DECIDED TEST','email'=>'decided-filter@moe.gov.my']);
        $this->login($this->admin);
        $this->decide($decided,'ditolak')->assertRedirect();
        $default=$this->get(route('users.registrations.index'))->assertOk()
            ->assertSee('data-live-filter-submit',false)->assertDontSee('>Papar<',false)
            ->assertSee('PENDING TEST')->assertDontSee('DECIDED TEST');
        $this->assertSame('menunggu',$default->viewData('status'));
        $this->get(route('users.registrations.index',['status'=>'ditolak']))->assertOk()
            ->assertSee('DECIDED TEST')->assertDontSee('PENDING TEST');
        $all=$this->get(route('users.registrations.index').'?status=')->assertOk()
            ->assertSee('PENDING TEST')->assertSee('DECIDED TEST');
        $this->assertSame('',$all->viewData('status'));
        $this->assertSame('menunggu',$pending->fresh()->status);
    }

    public function test_admin_detail_displays_deduplicated_scoped_active_coverage_and_existing_candidate_only_to_admin(): void
    {
        $otherPlace=TempatBertugas::where('ptj_id',$this->ptj->id)->whereKeyNot($this->place->id)->firstOrFail();
        $otherActivity=AktivitiKewangan::whereKeyNot($this->activity->id)->firstOrFail();
        $otherPtj=Ptj::whereKeyNot($this->ptj->id)->where('kategori','PPD')->firstOrFail();
        $same=$this->actor(Peranan::PenyediaAnggaran);
        $same->forceFill(['name'=>'PEGAWAI UJIAN','email'=>'test.nominee@moe.gov.my','tempat_bertugas_id'=>$this->place->id])->save();
        $same->penugasanPeranan()->update(['tempat_bertugas_id'=>$this->place->id]);
        $wide=$this->actor(Peranan::PenyediaAnggaran);
        $wide->forceFill(['name'=>'CAKUPAN SELURUH','email'=>'wide@moe.gov.my'])->save();
        $dual=$this->actor(Peranan::PenyediaAnggaran);
        $dual->forceFill(['name'=>'CAKUPAN DUA','email'=>'dual@moe.gov.my','tempat_bertugas_id'=>$this->place->id])->save();
        $dual->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id]);
        $other=$this->actor(Peranan::PenyediaAnggaran);
        $other->forceFill(['name'=>'TEMPAT LAIN','email'=>'other-place@moe.gov.my','tempat_bertugas_id'=>$otherPlace->id])->save();
        $other->penugasanPeranan()->update(['tempat_bertugas_id'=>$otherPlace->id]);
        $inactive=$this->actor(Peranan::PenyediaAnggaran);
        $inactive->forceFill(['is_active'=>false,'email'=>'inactive@moe.gov.my'])->save();
        $foreign=$this->actor(Peranan::PenyediaAnggaran,$otherPtj,$this->activity);
        $foreign->forceFill(['email'=>'foreign@moe.gov.my'])->save();
        $different=$this->actor(Peranan::PenyediaAnggaran,$this->ptj,$otherActivity);
        $different->forceFill(['email'=>'different-activity@moe.gov.my'])->save();
        $req=$this->nominate();
        $private=$this->get(route('registration.show',$req->id))->assertOk()->assertDontSee('Penyedia Anggaran Sedia Ada');
        foreach([$wide,$dual,$other,$inactive,$foreign,$different] as $account)$private->assertDontSee($account->email);
        $this->get(route('users.registrations.show',$req->id))->assertForbidden();
        $this->login($this->admin);
        $response=$this->get(route('users.registrations.show',$req->id))->assertOk()->assertSee('Penyedia Anggaran Sedia Ada')
            ->assertSee('Tempat Bertugas sama')->assertSee('Seluruh PTJ')->assertSee('Penugasan Penyedia Anggaran sedia ada merangkumi Tempat Bertugas ini.');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $data=$response->viewData('coverage');
        $this->assertSame([4,2,2],[$data['total'],$data['same'],$data['wide']]);
        $this->assertSame(['active'=>true,'matches'=>true,'matchingAssignment'=>true],$data['applicant']);
        foreach([$same,$wide,$dual,$other] as $account)$response->assertSee($account->email);
        foreach([$inactive,$foreign,$different] as $account)$response->assertDontSee($account->email);
        $this->assertSame(1,$data['accounts']->where('email',$dual->email)->count());
        $this->capture('registration-admin-detail-coverage',$response);
        $this->assertSame('menunggu',$req->fresh()->status);
    }

    public function test_mixed_registration_activity_uses_authorised_workplace_options(): void
    {
        $this->seed(\Database\Seeders\OsReferenceSeeder::class);
        $restricted=AktivitiKewangan::whereNotNull('tempat_bertugas_terhad_id')->sole();
        TetapanAksesPtj::firstOrCreate(['ptj_id'=>$this->ptj->id,'kategori_ptj'=>null,'aktiviti_kewangan_id'=>$restricted->id,'rujukan_os_id'=>null],['dibenarkan'=>true]);
        $pb=$this->actor(Peranan::PenyediaBidaan,$this->ptj,$restricted);
        $pb->forceFill(['tempat_bertugas_id'=>$restricted->tempat_bertugas_terhad_id])->save();
        $pb->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->login($pb);
        $form=$this->get(route('registration.create'))->assertOk()->assertSee('data-ptj-combobox="Tempat Bertugas"',false)->assertDontSee('data-search-select="registration-place"',false);
        $this->assertEqualsCanonicalizing([$restricted->id,$this->activity->id],$form->viewData('activities')->modelKeys());
        $this->assertContains($this->place->id,$form->viewData('places')->modelKeys());
        $this->assertContains($restricted->tempat_bertugas_terhad_id,$form->viewData('places')->modelKeys());
        $this->capture('registration-form-mixed',$form);
        $this->postJson(route('registration.store'),$this->input(['aktiviti_kewangan_id'=>$restricted->id,'tempat_bertugas_id'=>$this->place->id]))->assertUnprocessable();
        $this->assertDatabaseCount('permohonan_pendaftaran',0);
    }

    public function test_role_boundaries_foreign_workplace_activity_and_other_requester_denied(): void
    {
        $req=$this->nominate();
        foreach([Peranan::PenyediaAnggaran,Peranan::PemantauBidaan,Peranan::KetuaBidaan,Peranan::PenyeliaBidaan,Peranan::Superadmin] as $role){
            $this->login($this->actor($role));
            $this->get(route('registration.index'))->assertForbidden();
            $this->postJson(route('registration.store'),$this->input())->assertForbidden();
        }
        $pb=$this->actor(Peranan::PenyediaBidaan);
        $this->login($pb);
        $this->get(route('registration.show',$req->id))->assertNotFound();
        $this->post(route('registration.withdraw',$req->id),['alasan'=>'Tidak sah'])->assertNotFound();
        $this->get(route('users.registrations.index'))->assertForbidden();
        $foreign=TempatBertugas::where('ptj_id','!=',$this->ptj->id)->firstOrFail();
        $this->postJson(route('registration.store'),$this->input(['tempat_bertugas_id'=>$foreign->id]))->assertUnprocessable();
        $otherActivity=AktivitiKewangan::whereKeyNot($this->activity->id)->firstOrFail();
        $this->postJson(route('registration.store'),$this->input(['aktiviti_kewangan_id'=>$otherActivity->id]))->assertForbidden();
        $this->postJson(route('registration.store'),$this->input(['email'=>'private@example.org']))->assertUnprocessable();
        $this->nominate(['email'=>'another@moe.gov.my']);
        $this->assertDatabaseCount('permohonan_pendaftaran',2);
    }

    public function test_duplicate_pending_normalized_email_withdrawal_and_rejection(): void
    {
        $req=$this->nominate();
        $this->login($this->actor(Peranan::PenyediaBidaan));
        $this->postJson(route('registration.store'),$this->input(['email'=>strtolower($req->email)]))->assertUnprocessable();
        $this->assertDatabaseCount('permohonan_pendaftaran',1);
        $this->login($this->requester);
        $this->post(route('registration.withdraw',$req->id),['alasan'=>'Silap maklumat'])->assertRedirect(route('registration.index'));
        $this->assertSame('ditarik_balik',$req->fresh()->status);
        $this->post(route('registration.withdraw',$req->id),['alasan'=>'Ulang'])->assertConflict();
        $second=$this->nominate();
        $this->login($this->admin);
        $this->decide($second,'ditolak')->assertRedirect();
        $this->assertSame('ditolak',$second->fresh()->status);
        $this->assertDatabaseMissing('users',['email'=>$req->email]);
    }

    public function test_approval_appends_to_existing_account_and_revokes_sessions_without_removing_other_roles(): void
    {
        $existing=$this->actor(Peranan::PenyediaBidaan);
        $existing->forceFill(['name'=>'PEGAWAI UJIAN','email'=>'test.nominee@moe.gov.my','tempat_bertugas_id'=>$this->place->id])->save();
        $oldRole=$existing->penugasanPeranan()->sole()->id;
        $revision=$existing->access_revision;
        $req=$this->nominate();
        $this->login($this->admin);
        $this->decide($req)->assertRedirect();
        $this->assertSame($existing->id,$req->fresh()->pengguna_diluluskan_id);
        $this->assertSame($revision+1,$existing->fresh()->access_revision);
        $this->assertNotNull($existing->penugasanPeranan()->find($oldRole));
        $this->assertSame(2,$existing->penugasanPeranan()->count());
        $this->assertSame(1,User::whereRaw('lower(email)=?',[strtolower($req->email)])->count());
        $this->login($this->requester); $duplicate=$this->nominate();
        $this->login($this->admin); $this->decide($duplicate)->assertSessionHasErrors('alasan');
        $this->assertSame('menunggu',$duplicate->fresh()->status);
        $this->assertSame(2,$existing->penugasanPeranan()->count());
    }

    public function test_inactive_or_mismatched_existing_account_stays_unchanged_and_revoked_requester_cannot_be_approved(): void
    {
        $existing=$this->actor(Peranan::PenyediaAnggaran);
        $existing->forceFill(['email'=>'test.nominee@moe.gov.my','name'=>'PEGAWAI UJIAN','is_active'=>false,'tempat_bertugas_id'=>$this->place->id])->save();
        $req=$this->nominate();
        $this->login($this->admin);
        $this->decide($req)->assertSessionHasErrors('alasan');
        $this->assertFalse($existing->fresh()->is_active);
        $this->assertSame('menunggu',$req->fresh()->status);
        $existing->forceFill(['is_active'=>true,'name'=>'OTHER PERSON'])->save();
        $this->decide($req)->assertSessionHasErrors('alasan');
        $this->assertSame('OTHER PERSON',$existing->fresh()->name);
        $this->requester->penugasanPeranan()->delete();
        $this->decide($req)->assertSessionHasErrors('alasan');
        $this->assertSame('menunggu',$req->fresh()->status);
    }

    public function test_ppd_sector_can_be_nominated_for_two_independent_bidaan_without_duplicate_account(): void
    {
        $ppd=Ptj::where('kategori','PPD')->firstOrFail();
        $place=TempatBertugas::where('ptj_id',$ppd->id)->where('jenis','sektor')->firstOrFail();
        $other=AktivitiKewangan::where('nama_kanonik','Pendidikan Awal')->sole();
        $pb=$this->actor(Peranan::PenyediaBidaan,$ppd,$this->activity);
        $pb->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ppd->id,'aktiviti_kewangan_id'=>$other->id]);
        $this->login($pb);
        $one=$this->nominate(['tempat_bertugas_id'=>$place->id]);
        $two=$this->nominate(['tempat_bertugas_id'=>$place->id,'aktiviti_kewangan_id'=>$other->id]);
        $this->assertSame($ppd->id,$one->ptj_id);
        $this->assertSame($ppd->id,$two->ptj_id);
        $this->login($this->admin);
        $this->decide($one)->assertRedirect(); $this->decide($two)->assertRedirect();
        $this->assertSame($one->fresh()->pengguna_diluluskan_id,$two->fresh()->pengguna_diluluskan_id);
        $user=User::findOrFail($one->fresh()->pengguna_diluluskan_id);
        $this->assertEqualsCanonicalizing([$this->activity->id,$other->id],$user->penugasanPeranan()->pluck('aktiviti_kewangan_id')->all());
        $this->assertSame([$place->id],$user->penugasanPeranan()->pluck('tempat_bertugas_id')->unique()->values()->all());
    }

    public function test_restricted_pusat_kokurikulum_workplace_cannot_be_broadened(): void
    {
        $this->seed(\Database\Seeders\OsReferenceSeeder::class);
        $restricted=AktivitiKewangan::whereNotNull('tempat_bertugas_terhad_id')->sole();
        TetapanAksesPtj::firstOrCreate(['ptj_id'=>$this->ptj->id,'kategori_ptj'=>null,'aktiviti_kewangan_id'=>$restricted->id,'rujukan_os_id'=>null],['dibenarkan'=>true]);
        $pb=$this->actor(Peranan::PenyediaBidaan,$this->ptj,$restricted);
        $pb->forceFill(['tempat_bertugas_id'=>$restricted->tempat_bertugas_terhad_id])->save();
        $this->login($pb);
        $form=$this->get(route('registration.create'))->assertOk();
        $this->assertEquals([$restricted->tempat_bertugas_terhad_id],$form->viewData('places')->modelKeys());
        $this->postJson(route('registration.store'),$this->input(['aktiviti_kewangan_id'=>$restricted->id,'tempat_bertugas_id'=>$this->place->id]))->assertUnprocessable();
        $req=$this->nominate(['aktiviti_kewangan_id'=>$restricted->id,'tempat_bertugas_id'=>$restricted->tempat_bertugas_terhad_id]);
        $this->login($this->admin);
        $this->decide($req)->assertRedirect();
        $this->assertSame($restricted->tempat_bertugas_terhad_id, User::findOrFail($req->fresh()->pengguna_diluluskan_id)->penugasanPeranan()->sole()->tempat_bertugas_id);
    }

    public function test_synthetic_role_testing_can_request_and_approve_only_with_sandbox_authorization(): void
    {
        $profile=$this->actor(Peranan::PenolongPenyediaBidaan);
        $profile->forceFill(['google_subject'=>null,'email'=>'nomination-profile@role-test.invalid'])->save();
        $this->postJson(route('registration.store'),$this->input(['email'=>'synthetic@role-test.invalid']))->assertUnprocessable();
        $this->login($this->admin);
        $this->post(route('role-test.start'),['profile_id'=>$profile->id])->assertForbidden();
        $this->partialMock(\App\Services\UjiPeranan::class,function($mock){$mock->shouldReceive('available')->andReturn(true);});
        $this->post(route('role-test.start'),['profile_id'=>$profile->id])->assertRedirect(route('home'));
        $req=$this->nominate(['email'=>'synthetic@role-test.invalid']);
        $this->assertSame($profile->id,$req->pemohon_id);
        $audit=RekodAudit::where('tindakan','access.registration_requested')->latest('id')->firstOrFail();
        $this->assertSame($this->admin->id,$audit->pelaku_id);
        $this->assertSame($profile->id,$audit->skop_pelaku['profil_ujian_id']);
        $this->post(route('role-test.stop'))->assertRedirect(route('home'));
        $this->decide($req)->assertRedirect(route('users.registrations.show',$req->id));
        $target=User::findOrFail($req->fresh()->pengguna_diluluskan_id);
        $this->assertTrue(\App\Services\UjiPeranan::isSynthetic($target));
        $this->assertSame(Peranan::PenyediaAnggaran,$target->penugasanPeranan()->sole()->peranan);
    }

    public function test_audit_failure_rolls_back_entire_approval(): void
    {
        $req=$this->nominate(); $this->login($this->admin);
        DB::unprepared("CREATE FUNCTION test_registration_audit_failure() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN IF NEW.tindakan = 'access.registration_approved' THEN RAISE EXCEPTION 'test audit rollback'; END IF; RETURN NEW; END; $$");
        DB::unprepared("CREATE TRIGGER test_registration_audit_failure BEFORE INSERT ON rekod_audit FOR EACH ROW EXECUTE FUNCTION test_registration_audit_failure()");
        try {
            $this->decide($req)->assertSessionHasErrors('save');
            $this->assertSame('menunggu',$req->fresh()->status);
            $this->assertDatabaseMissing('users',['email'=>$req->email]);
        } finally {
            DB::unprepared('DROP TRIGGER test_registration_audit_failure ON rekod_audit');
            DB::unprepared('DROP FUNCTION test_registration_audit_failure()');
        }
    }
}
