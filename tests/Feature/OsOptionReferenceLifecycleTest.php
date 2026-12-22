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
        $this->get(route('os-options.index',$os))->assertOk()->assertSee('Elektrik')->assertSee('Tambah Rujukan');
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
