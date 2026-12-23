<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\User;
use App\Services\DefinisiBacaanMeter;
use App\Services\DefinisiMystep;
use App\Services\DefinisiPerhubunganUtiliti;
use App\Services\DefinisiPerubatan;
use App\Services\DefinisiSewaanUmum;
use App\Services\DefinisiPakejBerkumpulan;
use App\Services\DefinisiSewaanFotostat;
use App\Services\DefinisiUtilitiSbk;
use App\Services\RujukanPilihanOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class OsOptionReferenceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_options_are_shared_audited_and_protect_used_or_inactive_choices(): void
    {
        $ptj = Ptj::create(['kod_ptj'=>'OPTION-ADM','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $user = User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'google_subject'=>'option-lifecycle']);
        $activity = AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $user->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$activity->id]);
        $this->actingAs($user)->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $os = RujukanOs::create(['kod_objek'=>'23000','butiran_perbelanjaan'=>'Perhubungan dan Utiliti']);
        $sbk = RujukanOs::create(['kod_objek'=>'42000','butiran_perbelanjaan'=>'Bayaran Bil Utiliti Sekolah Bantuan Kerajaan (SBK)']);
        $my = RujukanOs::create(['kod_objek'=>'29000','butiran_perbelanjaan'=>'MySTEP']);
        $this->get(route('os-options.index',$os))->assertForbidden();
        $this->postJson(route('os-options.store',[$os,'utility-pukal']),['nama'=>'TEST','rujukan_kelulusan'=>'TEST','alasan'=>'TEST'])->assertForbidden();
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $r = app(RujukanPilihanOs::class);
        $initial=$this->get(route('os-options.index',[$os,'kumpulan'=>'utility-pukal']))->assertOk()->assertSee('Elektrik')->assertSee('Tambah Rujukan')->assertSee('data-live-filter="os-option-list-results"',false);
        $empty=$this->get(route('os-options.index',[$os,'kumpulan'=>'utility-pukal','q'=>'Tiada padanan 987654']))->assertOk()->assertSee('Tiada rujukan sepadan.');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            foreach (['os-option-live-list'=>$initial,'os-option-live-empty'=>$empty] as $name=>$response) {
                file_put_contents($directory.'/'.$name.'.html', preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 1800).'"', str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
            }
        }
        $this->get(route('os-options.index',[$sbk,'kumpulan'=>'utility-bukan-pukal']))->assertNotFound();
        $this->postJson(route('os-options.store',[$my,'mystep-category']),['nama'=>'Kategori Baharu','rujukan_kelulusan'=>'Ujian','alasan'=>'Ujian'])->assertUnprocessable();
        $key = $r->key('Elektrik');
        $rev = $r->revision($r->row('utility-pukal',$key));
        $this->get(route('os-options.edit',[$os,'utility-pukal',$key]))->assertOk()->assertSee('Nama Asal');
        $this->put(route('os-options.update',[$os,'utility-pukal',$key]),['nama'=>'Elektrik Ujian','semakan'=>$rev,'alasan'=>'Ujian nama'])->assertRedirect();
        $this->get(route('os-options.index',$sbk))->assertOk()->assertSee('Elektrik Ujian');
        $this->assertArrayHasKey('Elektrik',(new DefinisiUtilitiSbk)->references());
        $columns = array_column((new DefinisiUtilitiSbk)->displayColumns(),null,'key');
        $this->assertSame('Elektrik Ujian',$columns['kategori2']['optionLabels']['Elektrik']);
        $action = route('os-options.apply',[$sbk,'utility-pukal',$key,'nyahaktifkan']);
        $this->post($action,['semakan'=>$rev,'alasan'=>'Ujian stale','disahkan'=>1])->assertConflict();
        $this->post($action,['semakan'=>$r->revision($r->row('utility-pukal',$key)),'alasan'=>'Ujian nyahaktif','disahkan'=>1])->assertRedirect();
        $columns = array_column((new DefinisiUtilitiSbk)->displayColumns(),null,'key');
        $this->assertNotContains('Elektrik',$columns['kategori2']['activeValues']);
        $payload = (new DefinisiUtilitiSbk)->source(['kategori2'=>'Elektrik','kadar'=>'10']);
        $r->validatePayload($payload,$payload);
        try { $r->validatePayload($payload); $this->fail('Inactive option accepted.'); } catch (ValidationException) { $this->assertTrue(true); }
        $this->post(route('os-options.apply',[$os,'utility-pukal',$key,'aktifkan-semula']),['semakan'=>$r->revision($r->row('utility-pukal',$key)),'alasan'=>'Ujian aktif','disahkan'=>1])->assertRedirect();
        $this->post(route('os-options.apply',[$os,'utility-pukal',$key,'padam']),['semakan'=>$r->revision($r->row('utility-pukal',$key)),'alasan'=>'Ujian padam','disahkan'=>1])->assertConflict();
        $input=['nama'=>'Bil Ujian','rujukan_kelulusan'=>'Kelulusan ujian','alasan'=>'Ujian tambah'];
        $this->post(route('os-options.store',[$os,'utility-pukal']),$input)->assertRedirect();
        $this->postJson(route('os-options.store',[$os,'utility-pukal']),$input)->assertUnprocessable();
        $this->assertArrayHasKey('Bil Ujian',(new DefinisiPerhubunganUtiliti)->references()['Pukal']);
        $this->assertArrayHasKey('Bil Ujian',(new DefinisiUtilitiSbk)->references());
        $newKey=$r->key('Bil Ujian');
        $newPayload=(new DefinisiUtilitiSbk)->source(['kategori2'=>'Bil Ujian','kadar'=>'10']);
        DB::transaction(fn()=>$r->validatePayload($newPayload));
        $this->post(route('os-options.apply',[$os,'utility-pukal',$newKey,'padam']),['semakan'=>$r->revision($r->row('utility-pukal',$newKey)),'alasan'=>'Ujian padam','disahkan'=>1])->assertConflict();
        $this->post(route('os-options.store',[$os,'utility-pukal']),array_replace($input,['nama'=>'Tidak Digunakan']))->assertRedirect();
        $unused=$r->key('Tidak Digunakan');
        $this->post(route('os-options.apply',[$os,'utility-pukal',$unused,'padam']),['semakan'=>$r->revision($r->row('utility-pukal',$unused)),'alasan'=>'Ujian padam','disahkan'=>1])->assertRedirect();
        $this->assertDatabaseMissing(RujukanPilihanOs::TABLE,['kanonik'=>'Tidak Digunakan']);
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'os.option.deleted']);
    }

    public function test_exact_parent_reference_and_grouped_drafts_preserve_canonical_calculations(): void
    {
        $ptj = Ptj::create(['kod_ptj'=>'OPTION-TREE','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $user = User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'google_subject'=>'option-tree']);
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $r=app(RujukanPilihanOs::class);
        $rent=RujukanOs::create(['kod_objek'=>'24000','butiran_perbelanjaan'=>'Sewaan']);
        $groups=RujukanPilihanOs::groupsFor($rent);
        $g=collect($groups)->first(fn($key)=>$r->groupInfo($key)[0]==='Kategori 3 · Tidak Berkontrak / Bangunan');
        $other=collect($groups)->first(fn($key)=>$r->groupInfo($key)[0]==='Kategori 3 · Berkontrak / Bangunan');
        $this->assertNotNull($g); $this->assertNotSame($g,$other);
        $this->post(route('os-options.store',[$rent,$g]),['nama'=>'Bangunan Ujian','rujukan_kelulusan'=>'Ujian','alasan'=>'Ujian tambah'])->assertRedirect();
        $definition=new DefinisiSewaanUmum(2028);
        $this->assertArrayHasKey('Bangunan Ujian',$definition->references()['Tidak Berkontrak']['Bangunan']);
        $this->assertArrayNotHasKey('Bangunan Ujian',$definition->references()['Berkontrak']['Bangunan']);
        $source=$definition->source(['kategori1'=>'Tidak Berkontrak','kategori2'=>'Bangunan','kategori3'=>'Bangunan Ujian','bil_unit'=>'2','kadar'=>'100','tarikh_mula'=>'2028-05-01','tarikh_tamat'=>'2028-05-05']);
        $this->assertSame('200',$definition->preview($source));
        DB::transaction(fn()=>$r->validatePayload($source));
        $key=$r->key('Bangunan Ujian');
        $this->post(route('os-options.apply',[$rent,$g,$key,'nyahaktifkan']),['semakan'=>$r->revision($r->row($g,$key)),'alasan'=>'Ujian','disahkan'=>1])->assertRedirect();
        $r->validatePayload($source,$source);
        $this->assertSame('200',$definition->preview($source));
        try { $r->validatePayload($source); $this->fail('Inactive rental type accepted.'); } catch (ValidationException) { $this->assertTrue(true); }
        $pakej=RujukanOs::create(['kod_objek'=>'29000','butiran_perbelanjaan'=>'Pakej (Mesyuarat/ Bengkel/ Kursus)']);
        $g=RujukanPilihanOs::groupsFor($pakej)[0]; $key=$r->key('Penginapan');
        $this->post(route('os-options.apply',[$pakej,$g,$key,'nyahaktifkan']),['semakan'=>$r->revision($r->row($g,$key)),'alasan'=>'Ujian','disahkan'=>1])->assertRedirect();
        $component=(object)['id'=>'00000000-0000-4000-8000-000000000001','kategori1'=>'Penginapan'];
        $group=(object)['definition'=>DefinisiPakejBerkumpulan::GROUP_VERSION,'komponen'=>[$component]];
        $r->validatePayload($group,$group);
        try { $r->validatePayload($group); $this->fail('Inactive grouped component accepted.'); } catch (ValidationException) { $this->assertTrue(true); }
        $copy=clone $component; $copy->id='00000000-0000-4000-8000-000000000002';
        try { $r->validatePayload((object)['definition'=>DefinisiPakejBerkumpulan::GROUP_VERSION,'komponen'=>[$component,$copy]],$group); $this->fail('Inactive copied grouped component accepted.'); } catch (ValidationException) { $this->assertTrue(true); }
        $travel=RujukanOs::create(['kod_objek'=>'21000','butiran_perbelanjaan'=>'Perjalanan Sara Hidup (Umum)']);
        $g=collect(RujukanPilihanOs::groupsFor($travel))->first(fn($key)=>$r->groupInfo($key)[0]==='Kategori 1');
        $key=$r->key('Makanan dan Minuman');
        $this->post(route('os-options.apply',[$travel,$g,$key,'nyahaktifkan']),['semakan'=>$r->revision($r->row($g,$key)),'alasan'=>'Ujian','disahkan'=>1])->assertRedirect();
        $claims=app(\App\Services\TuntutanPerjalananBerkumpulan::class);
        $choices=$claims->choices(new \App\Services\DefinisiPerjalanan(2028));
        $this->assertFalse($r->travelChoices($choices,null)['Makanan dan Minuman|']['active']);
        $old=(object)['definition'=>$claims::VERSION,'claim'=>'Makanan dan Minuman|','lokasi'=>'Semenanjung'];
        $r->validatePayload($old,$old);
        try { $r->validatePayload($old); $this->fail('Inactive grouped travel claim accepted.'); } catch (ValidationException) { $this->assertTrue(true); }

    }

    public function test_source_options_unchanged_before_edit_and_manual_additions_are_shared(): void
    {
        $r=app(RujukanPilihanOs::class);
        $this->assertCount(9,(new DefinisiPerubatan(2028))->references());
        $this->assertSame((new DefinisiBacaanMeter(2028))->references(),(new DefinisiSewaanFotostat(2028))->references());
        $this->assertSame(['Guru Ganti','Pembantu Pengurusan Murid','Pengurusan'],(new DefinisiMystep(2028))->categories());
        $this->assertCount(6,(new DefinisiMystep(2028))->purposes());
        $this->assertCount(4,(new DefinisiUtilitiSbk)->references());
        $this->assertDatabaseCount(RujukanPilihanOs::TABLE,0);
    }
}
