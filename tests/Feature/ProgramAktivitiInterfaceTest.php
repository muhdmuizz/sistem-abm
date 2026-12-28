<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\ProgramAktiviti;
use App\Models\TerasStrategik;
use App\Models\StrategiRpm;
use App\Models\PrakarsaRpm;
use App\Models\RekodAudit;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\DrafProgramAktiviti;
use App\Services\RuangProgramAktiviti;
use Carbon\CarbonImmutable;
use Database\Seeders\RpmReferenceSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProgramAktivitiInterfaceTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;
    private Ptj $ptj;
    private AktivitiKewangan $activity;
    private Kitaran $cycle;
    private Fasa $phase;
    private Bidaan $bid;
    private TempatBertugas $place;
    private TerasStrategik $teras;
    private StrategiRpm $strategy;
    private PrakarsaRpm $initiative;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-14 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->seed(RpmReferenceSeeder::class);
        $this->teras = TerasStrategik::orderBy('nombor')->firstOrFail();
        $this->strategy = $this->teras->strategi()->orderBy('nombor')->firstOrFail();
        $this->initiative = $this->strategy->prakarsa()->orderBy('nombor')->firstOrFail();
        $this->seed([\Database\Seeders\OrganisationalReferenceSeeder::class, \Database\Seeders\TempatBertugasReferenceSeeder::class]);
        $this->ptj = Ptj::where('kod_ptj','41621001')->sole();
        $this->activity = AktivitiKewangan::where('nama','Pengurusan Pentadbiran Negeri')->sole();
        $this->place = TempatBertugas::where('ptj_id',$this->ptj->id)->where('jenis','sektor')->orderBy('nama')->firstOrFail();
        $this->cycle = Kitaran::create(['tahun' => 2028]);
        $this->phase = Fasa::forceCreate(['kitaran_id' => $this->cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2026-11-01', 'tarikh_tamat' => '2026-12-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $this->phase->skop()->create(['jenis_skop' => 'global']);
        TetapanAksesPtj::create(['kategori_ptj' => 'PPD', 'aktiviti_kewangan_id' => $this->activity->id,
            'rujukan_os_id' => null, 'dibenarkan' => true]);
        foreach ([\App\Services\PilihanOsProgram::PAKEJ=>'010810',\App\Services\PilihanOsProgram::IKTISAS=>'010801'] as $label=>$code) {
            $os = \App\Models\RujukanOs::create(['kod_objek'=>'29000','butiran_perbelanjaan'=>$label]);
            \App\Models\PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,
                'kod_aktiviti_id'=>\App\Models\KodAktiviti::where('kod_aktiviti',$code)->sole()->id,
                'singkatan_sumber'=>'PPN','butiran_asal'=>$label,'status_sumber'=>'Aktif']);
            TetapanAksesPtj::create(['kategori_ptj'=>'PPD','aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'dibenarkan'=>true]);
        }
        $this->actor = User::factory()->create(['name'=>'Penyedia Anggaran']);
        $this->actor->forceFill(['is_active' => true, 'ptj_id' => $this->ptj->id,
            'tempat_bertugas_id' => $this->place->id, 'google_subject' => 'verified-program-fixture'])->save();
        $this->programAssign();
        $this->programAuthenticate($this->actor);
        $this->bid = Bidaan::forceCreate(['ptj_id' => $this->ptj->id, 'aktiviti_kewangan_id' => $this->activity->id,
            'kitaran_id' => $this->cycle->id, 'diaktifkan' => true, 'semakan' => 1])->fresh();
    }

    private function programAuthenticate(User $actor): void
    {
        $this->actingAs($actor)->withSession(['abm_access_revision' => $actor->fresh()->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp]);
        // Preserve the same JSON session across requests, as a real browser does.
        $this->withCookie(session()->getName(), session()->getId());
    }

    private function programAssign(?int $place = null): void
    {
        $this->actor->penugasanPeranan()->create(['peranan' => Peranan::PenyediaAnggaran,
            'ptj_id' => $this->ptj->id, 'aktiviti_kewangan_id' => $this->activity->id, 'tempat_bertugas_id' => $place]);
    }

    private function programObjective(): array
    {
        return ['teras_strategik_id' => $this->teras->id, 'strategi_id' => $this->strategy->id, 'prakarsa_id' => $this->initiative->id];
    }

    private function programMetadata(array $replace = []): array
    {
        return array_replace($this->programObjective() + ['nama' => 'Mesyuarat Perancangan',
            'jenis' => 'Umum', 'kategori' => 'Mesyuarat', 'peringkat' => 'Negeri', 'kaedah' => 'Bukan Pakej',
            'tarikh_mula' => '2028-02-01', 'tarikh_tamat' => '2028-02-02', 'komponen' => [],
            'jemputan' => [['kategori' => 'Pegawai', 'klasifikasi' => 9, 'bilangan' => 2],
                ['kategori' => 'AKP', 'klasifikasi' => 1, 'bilangan' => 1]],
            'peserta' => [['kategori' => 'Pegawai', 'klasifikasi' => 9, 'bilangan' => 4],
                ['kategori' => 'Guru', 'klasifikasi' => 10, 'bilangan' => 5],
                ['kategori' => 'AKP', 'klasifikasi' => 8, 'bilangan' => 1],
                ['kategori' => 'Murid Rendah', 'klasifikasi' => 1, 'bilangan' => 8],
                ['kategori' => 'Murid Menengah', 'klasifikasi' => 6, 'bilangan' => 7],
                ['kategori' => 'Lain-lain', 'catatan' => 'Komuniti', 'bilangan' => 2]]], $replace);
    }

    private function programInput(array $metadata, ?ProgramAktiviti $program = null, array $replace = []): array
    {
        $data = ['tempat_bertugas_id' => $this->place->id, 'semakan_bidaan' => $this->bid->fresh()->semakan, 'maklumat' => $metadata];
        if ($program) { $data['semakan_program'] = $program->fresh()->semakan; }
        return array_replace($data, $replace);
    }

    private function programSave(?array $metadata = null, ?ProgramAktiviti $program = null, array $replace = []): ProgramAktiviti
    {
        return app(DrafProgramAktiviti::class)->simpan($this->bid->id, $program?->id, $this->programInput($metadata ?? $this->programMetadata(), $program, $replace));
    }

    private function programDenied(callable $operation, int $code): void
    {
        try { $operation(); $this->fail('Expected programme rejection.'); }
        catch (HttpException $e) { $this->assertSame($code, $e->getStatusCode()); }
        catch (ModelNotFoundException) { $this->assertSame(404, $code); }
        catch (ValidationException) { $this->assertSame(422, $code); }
    }

    private function programAuditFailure(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION program_test_audit_failure() RETURNS trigger LANGUAGE plpgsql AS $program_test$
BEGIN RAISE EXCEPTION 'Programme audit unavailable'; END;
$program_test$;
CREATE TRIGGER program_test_audit_failure BEFORE INSERT ON rekod_audit
FOR EACH ROW EXECUTE FUNCTION program_test_audit_failure();
SQL);
    }

    private function url(string $action, ?ProgramAktiviti $program = null): string
    {
        return route('programs.'.$action, $program ? [$this->bid->id,$program->id] : [$this->bid->id]);
    }

    private function capture(string $name, $response): void
    {
        if (getenv('ABM_UI_CAPTURE') !== '1') { return; }
        $directory = storage_path('app/ui-qa');
        if (!is_dir($directory)) { mkdir($directory, 0775, true); }
        $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time()+3600).'"', $response->getContent());
        file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost','http://127.0.0.1:4173',$html));
        foreach (['abm.css','abm.js','programs.css','programs.js'] as $asset) { copy(public_path($asset),$directory.'/'.$asset); }
    }

    public function test_empty_create_and_populated_form_gets_have_no_side_effects(): void
    {
        $this->capture('program-empty',$this->get($this->url('index'))->assertOk()->assertSee('Tiada Program/ Aktiviti dalam skop anda.'));
        $create = $this->get($this->url('create'))->assertOk()->assertSee('Teras Strategik')->assertSee('Simpan Draf')
            ->assertSee('min="2028-01-01"',false)->assertDontSee('Tandakan Lengkap');
        $this->capture('program-create',$create);
        $this->assertDatabaseCount('program_aktiviti',0);
        $this->assertDatabaseCount('rekod_audit',0);
        $program = $this->programSave();
        $this->capture('program-edit',$this->get($this->url('edit',$program))->assertOk()->assertSee('Mesyuarat Perancangan'));
        $this->capture('program-list',$this->get($this->url('index'))->assertOk()->assertSee('Mesyuarat Perancangan'));
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_http_create_edit_and_no_op_use_actual_service_and_stable_identity(): void
    {
        $data = $this->programInput($this->programMetadata());
        $this->post($this->url('store'),$data)->assertRedirect();
        $program = ProgramAktiviti::sole();
        $this->assertSame('27',$program->jumlah('peserta'));
        $this->assertSame($this->actor->id,RekodAudit::sole()->pelaku_id);
        $data = $this->programInput($this->programMetadata(['nama'=>'Pindaan Nama']),$program);
        $this->put($this->url('update',$program),$data)->assertRedirect($this->url('edit',$program));
        $this->assertSame('Pindaan Nama',$program->fresh()->nama);
        $this->put($this->url('update',$program),$this->programInput($this->programMetadata(['nama'=>'Pindaan Nama']),$program))->assertRedirect();
        $this->assertDatabaseCount('program_aktiviti',1);
        $this->assertDatabaseCount('rekod_audit',2);
        $this->assertDatabaseCount('anggaran',0);
    }

    public function test_http_draft_requires_name_and_objectives_but_allows_other_metadata_missing(): void
    {
        foreach ([null, '   '] as $name) {
            $this->from($this->url('create'))->post($this->url('store'), $this->programInput($this->programObjective() + ['nama' => $name]))
                ->assertSessionHasErrors(['rekod.maklumat.nama' => 'Nama Program/ Aktiviti diperlukan.']);
        }
        $this->assertDatabaseCount('program_aktiviti', 0);
        $data = $this->programInput($this->programObjective() + ['nama' => 'Draf minimum']);
        $this->post($this->url('store'), $data)->assertRedirect();
        $this->assertSame('Draf minimum', ProgramAktiviti::sole()->nama);
        $this->assertNull(ProgramAktiviti::sole()->tarikh_mula);
        unset($data['maklumat']['strategi_id']);
        $this->from($this->url('create'))->post($this->url('store'),$data)->assertSessionHasErrors('rekod.maklumat.strategi_id');
        $this->capture('program-required-validation', $this->get($this->url('create'))->assertOk()->assertSee('Draf belum disimpan'));
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_validation_preserves_inputs_and_never_partially_saves(): void
    {
        $data=$this->programInput($this->programMetadata(['tarikh_mula'=>'2026-11-14','nama'=>'Nama Belum Disimpan']));
        $this->from($this->url('create'))->post($this->url('store'),$data)->assertSessionHasErrors('rekod.maklumat.tarikh_mula')->assertSessionHasInput('maklumat.nama','Nama Belum Disimpan');
        $response=$this->get($this->url('create'))->assertOk();
        $this->capture('program-validation',$response);
        $response->assertSee('Draf belum disimpan')->assertSee('Nama Belum Disimpan');
        $this->assertDatabaseCount('program_aktiviti',0);
        $this->assertDatabaseCount('rekod_audit',0);
    }

    public function test_stale_http_edit_preserves_original_revision_and_user_changes(): void
    {
        $program=$this->programSave();
        $data=$this->programInput($this->programMetadata(['nama'=>'Stale unpublished']),$program);
        $this->programSave($this->programMetadata(['nama'=>'Current saved']),$program);
        $this->from($this->url('edit',$program))->put($this->url('update',$program),$data)->assertSessionHasErrors(['save' => 'Bidaan atau Program/ Aktiviti telah berubah. Salin perubahan anda sebelum memuat semula halaman.']);
        $response=$this->get($this->url('edit',$program))->assertOk()->assertSee('Stale unpublished')->assertSee('name="semakan_program" value="1"',false);
        $this->capture('program-conflict',$response);
        $this->assertSame('Current saved',$program->fresh()->nama);
        $this->assertDatabaseCount('rekod_audit',2);
    }

    public function test_programme_fee_is_unavailable_for_new_use_and_legacy_selection_survives(): void
    {
        $iktisas = \App\Models\RujukanOs::where('butiran_perbelanjaan', \App\Services\PilihanOsProgram::IKTISAS)->sole();
        $selection = ['os_checklist'=>'1', 'os_terpilih'=>[$iktisas->id], 'perkhidmatan_terpilih'=>['Bayaran Yuran']];
        $this->get($this->url('create'))->assertOk()->assertDontSee('value="Bayaran Yuran"', false);
        $this->from($this->url('create'))->post($this->url('store'), $this->programInput($this->programMetadata(), null, $selection))
            ->assertSessionHasErrors('rekod.perkhidmatan_terpilih');
        $this->assertDatabaseCount('program_aktiviti', 0);

        $program = $this->programSave();
        $program->forceFill(['os_terpilih'=>[$iktisas->id], 'perkhidmatan_terpilih'=>['Bayaran Yuran']])->save();
        $this->get($this->url('edit', $program))->assertOk()->assertSee('value="Bayaran Yuran"', false);
        $this->put($this->url('update', $program), $this->programInput($this->programMetadata(['nama'=>'Draf lama']), $program, $selection))
            ->assertRedirect($this->url('edit', $program))->assertSessionHasNoErrors();
        $this->assertSame(['Bayaran Yuran'], $program->fresh()->perkhidmatan_terpilih);
        $group = $program->butiran()->sole();
        $source = $group->data_sumber;
        $this->assertSame([], $source->komponen);

        // Seed the historical shape without using the newly restricted write path.
        $definition = new \App\Services\DefinisiUmumBerkumpulan(2028);
        $row = $definition->project($source);
        $row['komponen'][] = ['id'=>(string) \Illuminate\Support\Str::uuid(),
            'kategori1'=>'Bayaran Yuran Bengkel/ Kursus/ Taklimat/ Seminar', 'kategori2'=>'Bayaran Yuran',
            'nama'=>'Peserta Ujian', 'jawatan'=>'JURUTERA', 'gred'=>'J14', 'bil_unit'=>'2', 'kadar'=>'125.5'];
        $historical = $definition->source($row);
        $group->forceFill(['data_sumber'=>$historical])->save();
        $this->assertSame('251', $definition->preview($group->fresh()->data_sumber));
        $this->put($this->url('update', $program), $this->programInput($this->programMetadata(['nama'=>'Draf lama dipinda']), $program, $selection))
            ->assertRedirect($this->url('edit', $program))->assertSessionHasNoErrors();
        $reopened = $group->fresh()->data_sumber;
        $this->assertEquals($historical->komponen, $reopened->komponen);
        $this->assertSame('251', $definition->preview($reopened));
    }

    public function test_section_e_derives_package_mode_and_saves_service_choices(): void
    {
        $package = \App\Models\RujukanOs::where('butiran_perbelanjaan',\App\Services\PilihanOsProgram::PAKEJ)->sole();
        $iktisas = \App\Models\RujukanOs::where('butiran_perbelanjaan',\App\Services\PilihanOsProgram::IKTISAS)->sole();
        $data = $this->programInput($this->programMetadata(['komponen'=>['Penginapan'], 'jemputan'=>[
            ['kategori'=>'Penceramah', 'klasifikasi'=>4, 'bilangan'=>2],
            ['kategori'=>'Fasilitator', 'klasifikasi'=>9, 'bilangan'=>1],
        ]]),null,[
            'os_checklist'=>'1','os_terpilih'=>[$package->id,$iktisas->id],'perkhidmatan_terpilih'=>['Percetakan (Banner)','Makan Minum (Program)']]);
        $bad = $data;
        $bad['perkhidmatan_terpilih'][] = 'Dobi';
        $this->post($this->url('store'),$bad)->assertSessionHasErrors('rekod.perkhidmatan_terpilih.2');
        $this->assertDatabaseCount('program_aktiviti', 0);
        $this->post($this->url('store'),$data)->assertRedirect();
        $program = ProgramAktiviti::sole();
        $this->assertSame(['Penceramah', 'Fasilitator'], $program->bilangan()->where('kumpulan', 'jemputan')->orderBy('turutan')->pluck('kategori')->all());
        $this->assertSame('Pakej',$program->kaedah);
        $this->assertSame(['Penginapan'],$program->komponen()->pluck('komponen')->all());
        $this->assertContains('Percetakan (Banner)',$program->perkhidmatan_terpilih);
        $this->assertContains('Makan Minum (Program)',$program->perkhidmatan_terpilih);
        $this->assertDatabaseCount('butiran_anggaran',2);
        $group = \App\Models\ButiranAnggaran::whereHas('anggaran',fn($q)=>$q->where('rujukan_os_id',$iktisas->id))->sole();
        $meal = collect($group->data_sumber->komponen)->firstWhere('kategori2','Makan Minum (Program)');
        $this->assertSame('30',$meal->bil_unit);
        $programmeForm = $this->get($this->url('edit',$program))->assertOk();
        $programmeForm->assertSee('data-service-headcount="Penceramah"', false)->assertSee('data-service-headcount="Fasilitator"', false);
        $this->capture('program-professional-invitees', $programmeForm);
        $before=$programmeForm->viewData('summary');
        $this->assertSame('Belum Lengkap',$before['status']);
        $this->assertSame('0',$before['total']);
        $estimate=$group->anggaran;
        $definition=new \App\Services\DefinisiUmumBerkumpulan(2028);
        $row=$definition->project($group->data_sumber);
        unset($row['tempoh']);
        $row['tempat_bertugas_id']=$program->tempat_bertugas_id;
        $row['butiran_id']=$group->id;
        $row['semakan_butiran']=$group->semakan;
        $bad = $row;
        $bad['komponen'][] = ['id'=>(string) \Illuminate\Support\Str::uuid(), 'kategori1'=>'Keraian, Hospitaliti, Honorarium dll.', 'kategori2'=>'Dobi'];
        $this->postJson(route('estimates.editor-save', [$this->bid->id, $estimate->id, 'program'=>$program->id]), [
            'semakan_bidaan'=>$this->bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,
            'rekod'=>[$bad],'padam'=>[],
        ])->assertUnprocessable()->assertJsonValidationErrors('kelompok.rekod.0.data_sumber');
        $bad = $row;
        $bad['komponen'][] = ['id'=>(string) \Illuminate\Support\Str::uuid(),
            'kategori1'=>'Bayaran Yuran Bengkel/ Kursus/ Taklimat/ Seminar', 'kategori2'=>'Bayaran Yuran'];
        $this->postJson(route('estimates.editor-save', [$this->bid->id, $estimate->id, 'program'=>$program->id]), [
            'semakan_bidaan'=>$this->bid->fresh()->semakan, 'semakan_anggaran'=>$estimate->fresh()->semakan,
            'rekod'=>[$bad], 'padam'=>[],
        ])->assertUnprocessable()->assertJsonValidationErrors('kelompok.rekod.0.data_sumber');
        foreach($row['komponen'] as &$component) if($component['kategori2']==='Percetakan (Banner)') $component['bil_unit']='1';
        unset($component);
        $route = [$this->bid->id, $estimate->id, 'program'=>$program->id, 'asal_anggaran'=>$estimate->id];
        $this->postJson(route('estimates.editor-save', $route), [
            'semakan_bidaan'=>$this->bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,
            'rekod'=>[$row],'padam'=>[],
        ])->assertOk()->assertJsonPath('url', route('estimates.editor', $route));
        $this->capture('umum-programme-linked', $this->get(route('estimates.editor', $route))->assertOk());
        $after=$this->get($this->url('edit',$program))->assertOk()->assertSee('RM 690.00')->viewData('summary');
        $this->assertSame('Lengkap',$after['os'][$iktisas->id]['status']);
        $this->assertSame('Belum Lengkap',$after['os'][$package->id]['status']);
        $this->assertSame('Belum Lengkap',$after['status']);
        $this->assertSame('690',$after['total']);
        $list = $this->get($this->url('index').'?jenis=Umum&kategori=Mesyuarat&sektor='.$this->place->id)->assertOk()
            ->assertSee('690.00')->assertSee('OS29000 · Umum')->assertSee('OS29000 · Pakej')
            ->assertSee('href="'.route('estimates.editor', [$this->bid->id, $estimate->id, 'program' => $program->id]).'"', false);
        $this->assertSame('690', $list->viewData('budgets')[$program->id]['total']);
        $this->assertEqualsCanonicalizing([$package->id, $iktisas->id], $list->viewData('budgets')[$program->id]['os']->pluck('id')->all());
        $this->capture('program-list-budget', $list);
        $estimate->forceFill(['diaktifkan' => false])->save();
        $this->get($this->url('index'))->assertOk()
            ->assertSee('href="'.$this->url('edit', $program).'#program-budget"', false);
    }

    public function test_pakej_meals_use_combined_programme_headcount_and_keep_charged_days_and_rate(): void
    {
        $os = \App\Models\RujukanOs::where('butiran_perbelanjaan', \App\Services\PilihanOsProgram::PAKEJ)->sole();
        $metadata = $this->programMetadata(['komponen'=>['Penginapan', 'Makan Minum']]);
        $program = $this->programSave($metadata, null, ['os_terpilih'=>[$os->id]]);
        $estimate = $this->bid->anggaran()->where('rujukan_os_id', $os->id)->sole();
        $group = $estimate->butiran()->sole();
        $definition = new \App\Services\DefinisiPakejBerkumpulan(2028);
        $row = $definition->project($group->data_sumber);
        $mealId = collect($row['komponen'])->firstWhere('kategori1', 'Makan Minum')['id'];
        $this->assertSame('30', collect($row['komponen'])->firstWhere('id', $mealId)['bil_unit']);

        unset($row['tempoh']);
        foreach ($row['komponen'] as &$component) {
            $values = $component['id'] === $mealId
                ? ['bil_unit'=>'999', 'kadar'=>'12.50', 'bil_hari'=>'3']
                : ['bil_unit'=>'2', 'kadar'=>'100.00', 'bil_hari'=>'1'];
            $component = array_replace($component, $values);
        }
        unset($component);
        $route = [$this->bid->id, $estimate->id, 'program'=>$program->id];
        $this->postJson(route('estimates.editor-save', $route), [
            'semakan_bidaan'=>$this->bid->fresh()->semakan, 'semakan_anggaran'=>$estimate->semakan,
            'rekod'=>[$row + ['tempat_bertugas_id'=>$this->place->id, 'butiran_id'=>$group->id, 'semakan_butiran'=>$group->semakan]], 'padam'=>[],
        ])->assertOk();
        $this->assertSame('1325', $definition->preview($group->fresh()->data_sumber));

        $metadata['peserta'][0]['bilangan'] = 8;
        $metadata['jemputan'][0]['bilangan'] = 3;
        $this->programSave($metadata, $program, ['os_terpilih'=>[$os->id]]);
        $group->refresh();
        $meal = collect($group->data_sumber->komponen)->firstWhere('id', $mealId);
        $room = collect($group->data_sumber->komponen)->firstWhere('kategori1', 'Penginapan');
        $this->assertSame('35', $meal->bil_unit);
        $this->assertSame('3', $meal->bil_hari);
        $this->assertSame('12.50', $meal->kadar);
        $this->assertSame('2', $room->bil_unit);
        $this->assertSame('1512.5', $definition->preview($group->data_sumber));
        $response = $this->get(route('estimates.editor', $route))->assertOk()->assertSee('Kuantiti Makan Minum diisi');
        $this->assertSame('35', $response->viewData('programChoices')->first()['meal_count']);
        $this->capture('pakej-programme-meals', $response);
    }

    public function test_removing_populated_linked_os_explains_dependency_and_preserves_draft(): void
    {
        $os = \App\Models\RujukanOs::where('butiran_perbelanjaan', \App\Services\PilihanOsProgram::PAKEJ)->sole();
        $metadata = $this->programMetadata(['komponen' => ['Penginapan', 'Makan Minum']]);
        $program = $this->programSave($metadata, null, ['os_terpilih' => [$os->id]]);
        $estimate = $this->bid->anggaran()->where('rujukan_os_id', $os->id)->sole();
        $group = $estimate->butiran()->sole();
        $programBefore = $program->fresh()->getAttributes();
        $bidRevision = $this->bid->fresh()->semakan;
        $groupBefore = $group->fresh()->getAttributes();
        $auditCount = \App\Models\RekodAudit::count();

        $this->from($this->url('edit', $program))->put($this->url('update', $program),
            $this->programInput(array_replace($metadata, ['komponen' => []]), $program, ['os_checklist' => '1', 'os_terpilih' => []]))
            ->assertSessionHasErrors(['save' => 'Padam Butiran Anggaran berkaitan sebelum mengeluarkan OS.']);
        $response = $this->get($this->url('edit', $program))->assertOk()
            ->assertSee('Padam Butiran Anggaran berkaitan sebelum mengeluarkan OS.')
            ->assertDontSee('Bidaan atau Program/ Aktiviti telah berubah.');
        $this->capture('program-linked-os-blocked', $response);
        $this->assertSame($programBefore, $program->fresh()->getAttributes());
        $this->assertSame($bidRevision, $this->bid->fresh()->semakan);
        $this->assertSame($groupBefore, $group->fresh()->getAttributes());
        $this->assertDatabaseCount('rekod_audit', $auditCount);
    }

    public function test_removed_child_lists_are_full_replacements_and_same_names_stay_independent(): void
    {
        $program=$this->programSave($this->programMetadata(['kaedah'=>'Pakej','komponen'=>['Penginapan']]));
        $this->capture('program-package',$this->get($this->url('edit',$program))->assertOk()->assertSee('Sewaan Peralatan'));
        $data=$this->programInput($this->programMetadata(),$program);
        unset($data['maklumat']['jemputan'],$data['maklumat']['peserta'],$data['maklumat']['komponen']);
        $this->put($this->url('update',$program),$data)->assertRedirect();
        $this->assertSame('0',$program->jumlah('peserta'));
        $this->assertDatabaseCount('komponen_program',0);
        $this->post($this->url('store'),$this->programInput($this->programMetadata()))->assertRedirect();
        $this->assertDatabaseCount('program_aktiviti',2);
    }

    public function test_list_and_direct_urls_are_scoped_before_counts_and_writes(): void
    {
        $own=$this->programSave();
        $other=TempatBertugas::create(['ptj_id'=>$this->ptj->id,'nama'=>'Other restricted workplace','jenis'=>'sektor']);
        $foreign=$this->programSave($this->programMetadata(['nama'=>'SECRET OTHER PROGRAM']),null,['tempat_bertugas_id'=>$other->id]);
        $this->actor->penugasanPeranan()->delete();$this->programAssign($this->place->id);
        $response=$this->get($this->url('index'))->assertOk()->assertDontSee('SECRET OTHER PROGRAM')->assertDontSee('Other restricted workplace');
        $this->assertSame(1,$response->viewData('programs')->total());
        $empty = $this->get($this->url('index').'?sektor='.$other->id)->assertOk()->assertSee('Tiada Program/ Aktiviti sepadan');
        $this->assertSame(0, $empty->viewData('programs')->total());
        $this->capture('program-list-filtered-empty', $empty);
        $this->get($this->url('edit',$foreign))->assertNotFound();
        $this->put($this->url('update',$foreign),$this->programInput($this->programMetadata(),$foreign))->assertNotFound();
        $this->post($this->url('store'),$this->programInput($this->programMetadata(),null,['tempat_bertugas_id'=>$other->id]))->assertForbidden();
        $this->get($this->url('edit',$own))->assertOk()->assertDontSee('Other restricted workplace');
        $this->assertDatabaseCount('rekod_audit',2);
    }

    public function test_programme_list_projection_reuses_authorised_reads_and_preserves_distinct_totals(): void
    {
        $iktisas = \App\Models\RujukanOs::where('butiran_perbelanjaan', \App\Services\PilihanOsProgram::IKTISAS)->sole();
        $selection = ['os_terpilih'=>[$iktisas->id], 'perkhidmatan_terpilih'=>['Percetakan (Banner)']];
        $programs = collect();
        for ($i = 1; $i <= 6; $i++) {
            $programs->push($this->programSave($this->programMetadata(['nama'=>"Projection {$i}"]), null, $selection));
        }
        $other = TempatBertugas::create(['ptj_id'=>$this->ptj->id,'nama'=>'Projection outside workplace','jenis'=>'sektor']);
        $foreign = $this->programSave($this->programMetadata(['nama'=>'Outside projection']), null, $selection + ['tempat_bertugas_id'=>$other->id]);
        $first = $programs->first();
        $source = $first->butiran()->sole();
        $estimate = $source->anggaran;
        $definition = new \App\Services\DefinisiUmumBerkumpulan(2028);
        $row = $definition->project($source->data_sumber);
        unset($row['tempoh']);
        $row['tempat_bertugas_id'] = $first->tempat_bertugas_id;
        $row['butiran_id'] = $source->id;
        $row['semakan_butiran'] = $source->semakan;
        foreach ($row['komponen'] as &$component) {
            if ($component['kategori2'] === 'Percetakan (Banner)') $component['bil_unit'] = '2';
        }
        unset($component);
        $this->postJson(route('estimates.editor-save', [$this->bid->id, $estimate->id, 'program'=>$first->id]), [
            'semakan_bidaan'=>$this->bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,
            'rekod'=>[$row],'padam'=>[],
        ])->assertOk();
        $bid = $this->bid->fresh();
        $choices = app(\App\Services\PilihanOsProgram::class)->choices($this->actor, $bid);
        $estimates = $bid->anggaran()->get()->keyBy('rujukan_os_id');
        $scope = app(RuangProgramAktiviti::class);
        $visible = $scope->query($this->actor, $bid)->orderBy('id')->get();
        $projection = app(\App\Services\KelengkapanProgram::class);
        $auditCount = RekodAudit::count();
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $individual = $visible->mapWithKeys(fn($p)=>[$p->id=>$projection->ringkasan($this->actor, $bid, $p, $choices, $estimates)['total']]);
            $individualCount = count(DB::getQueryLog());
            DB::flushQueryLog();
            $batch = $projection->ringkasanSenarai($this->actor, $bid, $visible, $choices, $estimates);
            $batchCount = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame($individual->all(), $batch->map(fn($v)=>$v['total'])->all());
        $this->assertNotSame('0', $batch[$first->id]['total']);
        $this->assertSame('0', $batch[$foreign->id]['total']);
        $this->assertLessThan($individualCount, $batchCount);
        $this->assertSame($auditCount, RekodAudit::count());
        $this->get($this->url('index'))->assertOk()->assertSee('Outside projection');
        $this->actor->penugasanPeranan()->delete();
        $this->programAssign($this->place->id);
        $response = $this->get($this->url('index'))->assertOk()->assertDontSee('Outside projection');
        $this->assertCount(6, $response->viewData('budgets'));
        $this->assertArrayNotHasKey($foreign->id, $response->viewData('budgets')->all());
        $this->assertSame($individual[$first->id], $response->viewData('budgets')[$first->id]['total']);
        $this->assertSame($auditCount, RekodAudit::count());
    }
    public function test_monitor_and_bid_preparer_are_read_only_and_cannot_post(): void
    {
        $program=$this->programSave();
        foreach ([Peranan::PemantauBidaan,Peranan::PenyediaBidaan] as $role) {
            $this->actor->penugasanPeranan()->delete();
            $this->actor->penugasanPeranan()->create(['peranan'=>$role,'ptj_id'=>$role===Peranan::PemantauBidaan ? null : $this->ptj->id,'aktiviti_kewangan_id'=>$role===Peranan::PemantauBidaan ? null : $this->activity->id]);
            $this->get($this->url('index'))->assertOk()->assertDontSee('Tambah Program/ Aktiviti');
            $response=$this->get($this->url('edit',$program))->assertOk()->assertSee('Paparan sahaja')->assertDontSee('Simpan Draf');
            $this->capture('program-readonly',$response);
            $this->get($this->url('create'))->assertForbidden();
            $this->post($this->url('store'),$this->programInput($this->programMetadata()))->assertForbidden();
        }
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_live_phase_workflow_central_session_and_injected_ownership_are_rechecked(): void
    {
        $program=$this->programSave();$data=$this->programInput($this->programMetadata(),$program);
        $this->phase->forceFill(['dibuka'=>false])->save();
        $this->get($this->url('edit',$program))->assertOk()->assertDontSee('Simpan Draf');
        $this->put($this->url('update',$program),$data)->assertForbidden();
        $this->phase->forceFill(['dibuka'=>true])->save();
        $this->bid->forceFill(['status'=>StatusBidaan::DalamSemakan])->save();
        $this->put($this->url('update',$program),$data)->assertSessionHasErrors('save');
        $this->bid->forceFill(['status'=>StatusBidaan::DalamPenyediaan])->save();
        $this->put($this->url('update',$program),$data+['ptj_id'=>$this->ptj->id])->assertSessionHasErrors('rekod');
        TetapanAksesPtj::query()->update(['dibenarkan'=>false]);
        $this->get($this->url('index'))->assertForbidden();
        TetapanAksesPtj::query()->update(['dibenarkan'=>true]);
        $this->travel(31)->minutes();
        $this->put($this->url('update',$program),$data)->assertRedirect('/login');
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_programme_override_is_only_available_for_exceptions(): void
    {
        $url = $this->url('create');
        $this->get($url)->assertOk()->assertDontSee('Pintasan Superadmin');
        $this->actor->penugasanPeranan()->delete();
        $this->actor->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->get($url)->assertOk()->assertDontSee('name="reason"', false);
        TetapanAksesPtj::whereNotNull('rujukan_os_id')->update(['dibenarkan'=>false]);
        $this->capture('program-restricted', $this->get($url)->assertOk()
            ->assertSee('data-restricted-os', false)->assertSee('data-os-override', false));
        $os = \App\Models\RujukanOs::where('butiran_perbelanjaan', \App\Services\PilihanOsProgram::PAKEJ)->sole();
        $this->post($this->url('store'), $this->programInput($this->programMetadata(['komponen'=>['Penginapan']])) +
            ['os_checklist'=>'1','os_terpilih'=>[$os->id]])->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('program_aktiviti', 0);
    }

    public function test_superadmin_requires_reason_for_closed_phase_and_keeps_actual_audit_role(): void
    {
        $this->actor->penugasanPeranan()->delete();$this->actor->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->phase->forceFill(['dibuka'=>false])->save();
        $this->capture('program-override',$this->get($this->url('create'))->assertOk()->assertSee('Alasan pintasan Superadmin'));
        $data=$this->programInput($this->programMetadata());
        $this->post($this->url('store'),$data)->assertSessionHasErrors('reason');
        $this->post($this->url('store'),$data+['reason'=>'Semakan pentadbir'])->assertRedirect();
        $this->assertSame(Peranan::Superadmin,RekodAudit::sole()->peranan);
    }

    public function test_html_escapes_metadata_and_malformed_old_input_is_renderable(): void
    {
        $program=$this->programSave($this->programMetadata(['nama'=>'<script>alert(1)</script>']));
        $this->get($this->url('index'))->assertOk()->assertDontSee('<script>alert(1)</script>',false);
        $data=$this->programInput($this->programMetadata(['nama'=>['bad'],'peserta'=>['bad']]));
        $this->from($this->url('create'))->post($this->url('store'),$data)->assertSessionHasErrors();
        $this->get($this->url('create'))->assertOk()->assertSee('Draf belum disimpan');
    }

    public function test_wrong_bid_identity_and_invalid_pagination_are_rejected(): void
    {
        $program=$this->programSave();
        $otherCycle=Kitaran::create(['tahun'=>2029]);
        $other=Bidaan::forceCreate(['ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->activity->id,'kitaran_id'=>$otherCycle->id]);
        $this->get(route('programs.edit',[$other->id,$program->id]))->assertNotFound();
        $this->put(route('programs.update',[$other->id,$program->id]),$this->programInput($this->programMetadata(),$program))->assertNotFound();
        $this->get($this->url('index').'?page=0')->assertSessionHasErrors('page');
        $this->assertDatabaseCount('rekod_audit',1);
    }
    public function test_http_audit_failure_rolls_back_metadata_children_and_revisions(): void
    {
        $program=$this->programSave();
        $revision=$this->bid->fresh()->semakan;
        $this->programAuditFailure();
        $data=$this->programInput($this->programMetadata(['nama'=>'Must roll back','peserta'=>[]]),$program);
        $this->from($this->url('edit',$program))->put($this->url('update',$program),$data)->assertSessionHasErrors('save');
        $this->assertSame('Mesyuarat Perancangan',$program->fresh()->nama);
        $this->assertSame('27',$program->jumlah('peserta'));
        $this->assertSame($revision,$this->bid->fresh()->semakan);
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_returned_bid_is_editable_but_inactive_bid_is_not(): void
    {
        $this->bid->forceFill(['status'=>StatusBidaan::Dikembalikan])->save();
        $this->get($this->url('create'))->assertOk();
        $this->post($this->url('store'),$this->programInput($this->programMetadata()))->assertRedirect();
        $program=ProgramAktiviti::sole();
        $this->bid->forceFill(['diaktifkan'=>false])->save();
        $this->get($this->url('edit',$program))->assertOk()->assertDontSee('Simpan Draf');
        $this->put($this->url('update',$program),$this->programInput($this->programMetadata(['nama'=>'Blocked']),$program))->assertSessionHasErrors('save');
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_programme_delete_requires_confirmation_context_and_audits_removal_of_an_unlinked_draft(): void
    {
        $program = $this->programSave();
        $confirm = $this->url('delete-form', $program);
        $delete = $this->url('destroy', $program);
        $revision = $this->bid->fresh()->semakan;
        $input = ['semakan_bidaan' => $revision, 'semakan_program' => $program->semakan];

        $list = $this->get($this->url('index'))->assertOk()->assertSee($confirm)->assertSee('Padam Mesyuarat Perancangan');
        $this->capture('program-list-delete', $list);
        $page = $this->get($confirm)->assertOk()->assertSee('Padam Program/ Aktiviti')->assertSee($delete);
        $this->capture('program-delete', $page);
        $this->assertDatabaseHas('program_aktiviti', ['id' => $program->id]);

        $this->deleteJson($delete, array_replace($input, ['semakan_program' => $program->semakan + 1]))->assertConflict();
        $this->bid->forceFill(['status' => StatusBidaan::DalamSemakan])->save();
        $this->get($confirm)->assertForbidden();
        $this->deleteJson($delete, $input)->assertConflict();
        $this->bid->forceFill(['status' => StatusBidaan::DalamPenyediaan])->save();

        $this->delete($delete, $input)->assertRedirect($this->url('index'))->assertSessionHas('status');
        $this->assertDatabaseMissing('program_aktiviti', ['id' => $program->id]);
        $this->assertDatabaseMissing('bilangan_program', ['program_aktiviti_id' => $program->id]);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'program.draft_deleted', 'id_entiti' => (string) $program->id]);
        $this->assertSame($revision + 1, $this->bid->fresh()->semakan);
        $this->delete($delete, $input)->assertNotFound();
    }

    public function test_programme_deletion_confirms_linked_rows_and_rolls_back_if_a_row_cannot_be_deleted(): void
    {
        $os = \App\Models\RujukanOs::whereIn('butiran_perbelanjaan', [
            \App\Services\PilihanOsProgram::PAKEJ, \App\Services\PilihanOsProgram::IKTISAS,
        ])->pluck('id')->all();
        $selection = ['os_terpilih' => $os, 'perkhidmatan_terpilih' => ['Percetakan (Banner)']];
        $metadata = $this->programMetadata(['komponen' => ['Makan Minum']]);
        $program = $this->programSave($metadata, null, $selection);
        $other = $this->programSave($metadata, null, $selection);
        $rows = $program->butiran()->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $blockedEstimate = $rows->last()->anggaran;
        $delete = $this->url('destroy', $program);
        $confirm = $this->get($this->url('delete-form', $program))->assertOk()
            ->assertSee('Butiran Anggaran yang akan dipadam')->assertSee('OS29000 · Pakej')
            ->assertSee('name="_method"', false);
        $this->capture('program-delete-linked', $confirm);
        $input = [
            'semakan_bidaan' => $this->bid->fresh()->semakan,
            'semakan_program' => $program->semakan,
        ];
        $blockedEstimate->forceFill(['diaktifkan' => false])->save();
        $this->deleteJson($delete, $input)->assertConflict();
        $this->assertDatabaseHas('program_aktiviti', ['id' => $program->id]);
        $this->assertSame(2, $program->butiran()->count());
        $this->assertDatabaseMissing('rekod_audit', ['tindakan' => 'source.draft_deleted']);
        $this->assertSame($input['semakan_bidaan'], $this->bid->fresh()->semakan);

        $blockedEstimate->forceFill(['diaktifkan' => true])->save();
        $this->delete($delete, $input)->assertRedirect($this->url('index'));
        $this->assertDatabaseMissing('program_aktiviti', ['id' => $program->id]);
        $this->assertDatabaseMissing('butiran_anggaran', ['program_aktiviti_id' => $program->id]);
        $this->assertSame(2, $other->butiran()->count());
        $this->assertSame(2, $this->bid->anggaran()->count());
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'program.draft_deleted', 'id_entiti' => (string) $program->id]);
        $this->assertSame(2, DB::table('rekod_audit')->where('tindakan', 'source.draft_deleted')->count());
    }

    public function test_programme_list_paginates_and_reviewer_only_access_is_denied(): void
    {
        $program=$this->programSave();
        $copies = collect(range(1, 20))->map(function ($number) use ($program) {
            $copy = $program->replicate();
            if ($number === 1) $copy->forceFill(['tarikh_mula' => null, 'tarikh_tamat' => null]);
            if ($number === 20) $copy->forceFill(['tarikh_mula' => '2028-01-20', 'tarikh_tamat' => '2028-01-21']);
            $copy->save();

            return $copy;
        });
        $first=$this->get($this->url('index').'?jenis=Umum')->assertOk()->assertSee('Seterusnya');
        $this->assertSame(21,$first->viewData('programs')->total());
        $this->assertCount(20,$first->viewData('programs'));
        $this->assertSame([$copies->last()->id, $program->id], $first->viewData('programs')->getCollection()->take(2)->modelKeys());
        $this->assertStringContainsString('jenis=Umum', $first->viewData('programs')->nextPageUrl());
        $second = $this->get($this->url('index').'?page=2')->assertOk()->viewData('programs');
        $this->assertSame([$copies->first()->id], $second->getCollection()->modelKeys());
        $this->actor->penugasanPeranan()->delete();
        $this->actor->penugasanPeranan()->create(['peranan'=>Peranan::PenyeliaBidaan,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->get($this->url('index'))->assertForbidden();
        $this->get($this->url('edit',$program))->assertForbidden();
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_programme_ptj_filter_switches_only_to_an_authorised_bidaan_in_the_same_context(): void
    {
        $otherPtj = Ptj::create(['kod_ptj'=>'PROGRAM-OTHER', 'nama'=>'Other Programme PTJ', 'kategori'=>'PPD']);
        $otherBid = Bidaan::forceCreate([
            'ptj_id'=>$otherPtj->id, 'aktiviti_kewangan_id'=>$this->activity->id, 'kitaran_id'=>$this->bid->kitaran_id,
        ]);
        $url = $this->url('index').'?ptj='.$otherPtj->id.'&jenis=Umum&sektor='.$this->place->id;
        $this->get($url)->assertNotFound();
        $this->actor->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $destination = route('programs.index', [$otherBid->id, 'jenis'=>'Umum']);
        $this->get($url)->assertRedirect($destination);
        $this->get($destination)->assertOk()->assertSee('Other Programme PTJ');
    }


    public function test_programme_error_reload_retains_validated_origin_and_create_context(): void
    {
        $os = \App\Models\RujukanOs::where('butiran_perbelanjaan', \App\Services\PilihanOsProgram::PAKEJ)->sole();
        $program = $this->programSave($this->programMetadata(['komponen'=>['Penginapan','Makan Minum']]), null, ['os_terpilih'=>[$os->id]]);
        $estimate = $this->bid->anggaran()->where('rujukan_os_id',$os->id)->sole();
        $create = route('programs.create',[$this->bid->id,'asal_anggaran'=>$estimate->id,'jenis'=>'Umum','pakej'=>1]);
        $store = route('programs.store',[$this->bid->id,'asal_anggaran'=>$estimate->id]);
        $invalid=$this->programInput($this->programMetadata(['nama'=>'']));
        $this->from($create)->post($store,$invalid)->assertRedirect($create)->assertSessionHasErrors();
        $response=$this->get($create)->assertOk()->assertSee('Kembali ke Anggaran')
            ->assertSee('href="'.e($create).'">Muat semula halaman',false);
        $this->capture('batch-157-program-recovery',$response);
        $valid=$this->programInput($this->programMetadata(['nama'=>'Program Ujian Round-trip']));
        $this->post($store,$valid)->assertRedirect();
        $new=ProgramAktiviti::where('nama','Program Ujian Round-trip')->sole();
        $edit=route('programs.edit',[$this->bid->id,$new->id,'asal_anggaran'=>$estimate->id]);
        $invalid=$this->programInput($this->programMetadata(['nama'=>'']),$new);
        $this->from($edit)->put(route('programs.update',[$this->bid->id,$new->id,'asal_anggaran'=>$estimate->id]),$invalid)
            ->assertRedirect($edit)->assertSessionHasErrors();
        $this->get($edit)->assertOk()->assertSee('href="'.e($edit).'">Muat semula halaman',false);
        $estimate->forceFill(['diaktifkan'=>false])->save();
        $this->get($create)->assertOk()->assertSee('Kembali ke Senarai')->assertDontSee('Kembali ke Anggaran');
    }


    public function test_calendar_respects_sunday_order_month_overlap_dates_filters_and_scope(): void
    {
        $span = $this->programSave($this->programMetadata([
            'nama' => 'Program Rentas Bulan', 'tarikh_mula' => '2028-01-31', 'tarikh_tamat' => '2028-02-02',
        ]));
        $single = $this->programSave($this->programMetadata([
            'nama' => 'Program Satu Hari Draf', 'tarikh_mula' => '2028-02-20', 'tarikh_tamat' => null,
        ]));
        $this->programSave($this->programMetadata([
            'nama' => 'Program Tanpa Tarikh', 'tarikh_mula' => null, 'tarikh_tamat' => null,
        ]));
        $this->programSave($this->programMetadata([
            'nama' => 'Program Sukan Tapis', 'jenis' => 'Sukan', 'tarikh_mula' => '2028-02-08', 'tarikh_tamat' => '2028-02-08',
        ]));
        $other = TempatBertugas::create(['ptj_id' => $this->ptj->id, 'nama' => 'Other calendar scope', 'jenis' => 'sektor']);
        $this->programSave($this->programMetadata(['nama' => 'SECRET CALENDAR PROGRAM']), null, ['tempat_bertugas_id' => $other->id]);
        $this->actor->penugasanPeranan()->delete();
        $this->programAssign($this->place->id);
        $auditCount = RekodAudit::count();

        $url = route('programs.index', [$this->bid->id, 'paparan' => 'takwim', 'bulan' => 2, 'jenis' => 'Umum']);
        $response = $this->get($url)->assertOk()->assertSeeInOrder(['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'])
            ->assertSee('Februari 2028')->assertSee('Program Rentas Bulan')->assertSee('Program Satu Hari Draf')
            ->assertSee('Tarikh Tamat belum ditetapkan')->assertSee('1 Program/ Aktiviti belum mempunyai Tarikh Mula')
            ->assertDontSee('SECRET CALENDAR PROGRAM')->assertDontSee('Other calendar scope')->assertDontSee('Program Sukan Tapis');
        $this->capture('program-calendar', $response);
        $this->assertSame([$span->id, $single->id], $response->viewData('scheduled')->modelKeys());
        $days = $response->viewData('calendarDays');
        $this->assertNull($days[0]); // Sunday before 1 February 2028
        $this->assertNull($days[1]); // Monday
        $this->assertSame('2028-02-01', $days[2]['date']->toDateString());
        $this->assertSame([$span->id], $days[2]['programs']->modelKeys());
        $this->assertSame([$span->id], $days[3]['programs']->modelKeys());
        $this->assertSame([], $days[4]['programs']->modelKeys());
        $this->assertSame([$single->id], collect($days)->filter()->first(fn ($day) => $day['date']->day === 20)['programs']->modelKeys());
        $this->assertSame(35, count($days));
        $this->assertSame(1, $response->viewData('undatedCount'));

        for ($i = 1; $i <= 21; $i++) {
            $copy = $span->replicate();
            $copy->forceFill(['nama' => 'Program Tambahan '.$i, 'tarikh_mula' => '2028-02-28', 'tarikh_tamat' => '2028-02-29'])->save();
        }
        $full = $this->get($url)->assertOk()->assertSee('Program Tambahan 1')
            ->assertSee('data-calendar-overflow="18"', false)->assertDontSee('Program Tambahan 21');
        $this->assertCount(23, $full->viewData('scheduled'));
        $this->capture('program-calendar-crowded', $full);
        $dayUrl = route('programs.index', [$this->bid->id, 'paparan' => 'takwim', 'bulan' => 2, 'hari' => 29, 'jenis' => 'Umum']);
        $day = $this->get($dayUrl)->assertOk()->assertSee('29 Februari 2028')
            ->assertSee('Program Tambahan 21')->assertSee('Kembali ke Takwim')
            ->assertDontSee('SECRET CALENDAR PROGRAM')->assertDontSee('Program Sukan Tapis');
        $this->assertCount(21, $day->viewData('dayPrograms'));
        $this->assertSame('2028-02-29', $day->viewData('calendarDay')->toDateString());
        $this->capture('program-calendar-day', $day);
        $this->get(route('programs.index', [$this->bid->id, 'paparan' => 'takwim', 'bulan' => 2, 'hari' => 29, 'jenis' => 'Sukan']))
            ->assertOk()->assertSee('Tiada Program/ Aktiviti dijadualkan pada tarikh ini.')->assertDontSee('Program Tambahan');
        $this->get(route('programs.index', [$this->bid->id, 'paparan' => 'takwim', 'bulan' => 2, 'hari' => 30]))->assertNotFound();
        $this->get(route('programs.index', [$this->bid->id, 'paparan' => 'takwim', 'bulan' => 3]))
            ->assertOk()->assertSee('Tiada Program/ Aktiviti dijadualkan dalam bulan ini.')->assertDontSee('Program Rentas Bulan');
        $this->getJson(route('programs.index', [$this->bid->id, 'paparan' => 'takwim', 'bulan' => 13]))
            ->assertUnprocessable()->assertJsonValidationErrors('bulan');
        $this->assertDatabaseCount('rekod_audit', $auditCount);
    }

    public function test_programme_entry_links_open_scoped_list_and_return_to_the_original_os(): void
    {
        $osIds = \App\Models\RujukanOs::whereIn('butiran_perbelanjaan', [
            \App\Services\PilihanOsProgram::PAKEJ, \App\Services\PilihanOsProgram::IKTISAS,
        ])->pluck('id')->all();
        $program = $this->programSave($this->programMetadata(['komponen' => ['Makan Minum']]), null, [
            'os_terpilih' => $osIds, 'perkhidmatan_terpilih' => ['Percetakan (Banner)'],
        ]);
        $count = RekodAudit::count();
        foreach ($this->bid->anggaran()->get() as $estimate) {
            $origin = ['asal_anggaran' => $estimate->id];
            $list = route('programs.index', [$this->bid->id] + $origin);
            $this->get(route('estimates.show', [$this->bid->id, $estimate->id]))->assertOk()
                ->assertSee('href="'.e($list).'" title="Buka Program/ Aktiviti"', false);
            $this->get(route('estimates.editor', [$this->bid->id, $estimate->id]))->assertOk()
                ->assertSee('href="'.e($list).'" title="Buka Program/ Aktiviti"', false);
            $this->get(route('estimates.editor', [$this->bid->id, $estimate->id, 'program' => $program->id]))->assertOk()
                ->assertSee('href="'.e($list).'" title="Buka Program/ Aktiviti"', false);
            $this->get($list)->assertOk()->assertSee('Kembali ke Anggaran')
                ->assertSee('href="'.route('estimates.editor', [$this->bid->id, $estimate->id]).'" title="Kembali ke Anggaran"', false);
            $this->get(route('programs.index', [$this->bid->id, 'paparan' => 'takwim', 'bulan' => 2] + $origin))->assertOk()
                ->assertSee('href="'.e(route('programs.edit', [$this->bid->id, $program->id] + $origin)).'"', false);
        }
        $this->get(route('programs.index', [$this->bid->id, 'asal_anggaran' => PHP_INT_MAX]))->assertOk()
            ->assertSee('Kembali ke Bidaan')->assertDontSee('Kembali ke Anggaran');
        $this->assertDatabaseCount('rekod_audit', $count);
    }
    public function test_scoped_programme_drafts_rebase_other_programmes_and_guard_the_same_programme(): void
    {
        $service=app(DrafProgramAktiviti::class);
        $safe=app(\App\Services\DrafSimpanSelamat::class);
        $a=$this->programInput($this->programMetadata(['nama'=>'Program A']),null,
            ['draft_context'=>$safe->issue($this->bid->fresh()),'operation_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $b=$this->programInput($this->programMetadata(['nama'=>'Program B']),null,
            ['draft_context'=>$safe->issue($this->bid->fresh()),'operation_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $first=$service->simpan($this->bid->id,null,$a);
        $second=$service->simpan($this->bid->id,null,$b);
        $this->assertNotSame($first->id,$second->id);
        $this->assertSame($second->id,$service->simpan($this->bid->id,null,$b)->id);
        $this->assertDatabaseCount('program_aktiviti',2);
        $editA=$this->programInput($this->programMetadata(['nama'=>'Program A dipinda']),$first,
            ['draft_context'=>$safe->issue($this->bid->fresh(),[],[],$first->fresh()),'operation_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $editB=$this->programInput($this->programMetadata(['nama'=>'Program B dipinda']),$second,
            ['draft_context'=>$safe->issue($this->bid->fresh(),[],[],$second->fresh()),'operation_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $service->simpan($this->bid->id,$first->id,$editA);
        $service->simpan($this->bid->id,$second->id,$editB);
        $this->assertSame('Program B dipinda',$second->fresh()->nama);
        $editA['operation_id']=(string)\Illuminate\Support\Str::uuid();
        $editA['maklumat']['nama']='Nama lapuk';
        $this->programDenied(fn()=>$service->simpan($this->bid->id,$first->id,$editA),409);
        $this->assertSame('Program A dipinda',$first->fresh()->nama);
    }
}
