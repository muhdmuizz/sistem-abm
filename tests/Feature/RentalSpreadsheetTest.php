<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\RujukanOs;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RentalSpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;
    private Ptj $owner;
    private Ptj $other;
    private AktivitiKewangan $activity;
    private Kitaran $cycle;
    private Fasa $phase;
    private RujukanOs $os;
    private RujukanOs $unconfigured;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2028-05-15 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->owner = Ptj::create(['kod_ptj' => 'WORK-001', 'nama' => 'JPNT', 'kategori' => 'JPNT']);
        $this->other = Ptj::create(['kod_ptj' => 'WORK-002', 'nama' => 'PPD Kuala Nerus', 'kategori' => 'PPD']);
        $this->activity = AktivitiKewangan::create(['nama' => 'Pengurusan Pentadbiran Negeri', 'singkatan' => 'PPN']);
        $this->cycle = Kitaran::create(['tahun' => 2028]);
        $this->phase = Fasa::forceCreate(['kitaran_id' => $this->cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2028-05-01', 'tarikh_tamat' => '2028-05-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $this->phase->skop()->create(['jenis_skop' => 'global']);
        $this->os = RujukanOs::create(['kod_objek' => '24000', 'butiran_perbelanjaan' => 'Sewaan']);
        $this->unconfigured = RujukanOs::create(['kod_objek' => '29000', 'butiran_perbelanjaan' => 'Pakej (Mesyuarat/ Bengkel/ Kursus)']);
        $code=\App\Models\KodAktiviti::create(['aktiviti_kewangan_id'=>$this->activity->id,'kod_aktiviti'=>'010801']);
        foreach ([$this->os, $this->unconfigured] as $os) {
            PemetaanOs::create(['aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $os->id,
                'kod_aktiviti_id'=>$code->id,'singkatan_sumber' => 'PPN', 'butiran_asal' => $os->butiran_perbelanjaan, 'status_sumber' => 'Aktif']);
        }
        foreach ([null, $this->os->id] as $osId) {
            TetapanAksesPtj::create(['kategori_ptj' => 'JPNT', 'aktiviti_kewangan_id' => $this->activity->id,
                'rujukan_os_id' => $osId, 'dibenarkan' => true]);
        }
        $this->operator = User::factory()->create(['name' => 'Penyedia Anggaran']);
        $this->operator->forceFill(['is_active' => true, 'ptj_id' => $this->owner->id, 'google_subject' => 'workspace-fixture'])->save();
        $this->workspaceRole(Peranan::PenyediaBidaan);
        $this->workspaceRole(Peranan::PenyediaAnggaran);
        $this->actingAs($this->operator)->withSession(['abm_access_revision' => $this->operator->fresh()->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp]);
    }

    private function workspaceRole(Peranan $role): void
    {
        $scope = ['peranan' => $role];
        if (in_array($role, [Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran], true)) {
            $scope += ['ptj_id' => $this->owner->id, 'aktiviti_kewangan_id' => $this->activity->id];
        } elseif (in_array($role, [Peranan::KetuaBidaan, Peranan::PenyeliaBidaan], true)) {
            $scope['aktiviti_kewangan_id'] = $this->activity->id;
        } elseif ($role === Peranan::PemantauBidaan) {
            $scope['ptj_id'] = $this->owner->id;
        }
        $this->operator->penugasanPeranan()->create($scope);
    }

    private function workspaceIndex(): string
    {
        return route('bids.index', ['kitaran_id' => $this->cycle->id, 'ptj_id' => $this->owner->id]);
    }

    private function workspaceActivateUrl(): string
    {
        return route('bids.activate', [$this->cycle->id, $this->owner->id, $this->activity->id]);
    }

    private function workspaceBid(): Bidaan
    {
        return Bidaan::forceCreate(['kitaran_id' => $this->cycle->id, 'ptj_id' => $this->owner->id,
            'aktiviti_kewangan_id' => $this->activity->id, 'diaktifkan' => true, 'semakan' => 1])->fresh();
    }

    private function workspaceCapture(string $name, $response): void
    {
        if (getenv('ABM_UI_CAPTURE') !== '1') { return; }
        $directory = storage_path('app/ui-qa');
        if (! is_dir($directory)) { mkdir($directory, 0775, true); }
        // Static browser fixtures run on the real clock, not this test's future Kitaran clock.
        $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 3600).'"', $response->getContent());
        file_put_contents($directory.'/'.$name.'.html',
            str_replace('http://localhost', 'http://127.0.0.1:4173', $html));
        foreach (['abm.css', 'abm.js'] as $asset) { copy(public_path($asset), $directory.'/'.$asset); }
    }

    private function gridContext(): array
    {
        $bid=$this->workspaceBid();
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$this->os->id,'diaktifkan'=>true,'semakan'=>1]);
        $place=\App\Models\TempatBertugas::create(['ptj_id'=>$bid->ptj_id,'nama'=>'Sektor Pembangunan Murid','jenis'=>'sektor']);
        $this->operator->forceFill(['tempat_bertugas_id'=>$place->id])->save();
        $this->withCookie(session()->getName(),session()->getId());
        return [$bid,$estimate,$place];
    }
    private function gridUrl(Bidaan $bid,Anggaran $estimate): string { return route('estimates.editor',[$bid->id,$estimate->id]); }
    private function payload(Bidaan $bid,Anggaran $estimate,array $rows,array $deleted=[]): array
    {
        return ['semakan_bidaan'=>$bid->fresh()->semakan,'semakan_anggaran'=>$estimate->fresh()->semakan,'rekod'=>$rows,'padam'=>$deleted];
    }
    private function row($place,array $extra=[]): array {return array_replace(['tempat_bertugas_id'=>$place->id,'tujuan'=>'Sewaan Dewan Mesyuarat','kategori1'=>'Berkontrak','kategori2'=>'Pelbagai','kategori3'=>'Dewan (Venue)','tarikh_mula'=>'2028-01-01','tarikh_tamat'=>'2028-08-31','bil_unit'=>'2','kadar'=>'180'],$extra);}
    private function gridCapture(string $name,$response): void
    {
        $this->workspaceCapture($name,$response);
        if(getenv('ABM_UI_CAPTURE')==='1')foreach(['abm-money.js','anggaran-grid.css','anggaran-grid.js'] as $asset)copy(public_path($asset),storage_path('app/ui-qa/'.$asset));
    }
    public function test_overview_summarises_rent_by_arrangement_and_equipment_category_only(): void
    {
        [$bid,$estimate,$place] = $this->gridContext();
        $this->postJson($this->gridUrl($bid,$estimate), $this->payload($bid,$estimate, [
            $this->row($place, ['kategori2'=>'Kenderaan','kategori3'=>'Bas','kadar'=>'100']),
            $this->row($place, ['kategori1'=>'Tidak Berkontrak','kategori2'=>'Kenderaan','kategori3'=>'Bas','kadar'=>'100','tarikh_tamat'=>'2028-01-03']),
            $this->row($place, ['kategori1'=>'Tidak Berkontrak','kategori2'=>'Kenderaan','kategori3'=>'Van','kadar'=>'80','bil_unit'=>'3','tarikh_tamat'=>'2028-01-05']),
            $this->row($place, ['kadar'=>null]),
        ]))->assertOk();

        $view = $this->get(route('estimates.show', [$bid->id,$estimate->id]))->assertOk()
            ->assertSee('Rumusan Anggaran')->assertSee('Kategori Peralatan')->assertDontSee('Bil. Butiran')
            ->assertSee('1 butiran belum lengkap')->assertDontSee('Jenis Peralatan')
            ->assertDontSee('Senarai Butiran Anggaran');
        $summary = $view->viewData('rentalSummary');
        $this->assertSame(['Berkontrak','Tidak Berkontrak'], array_column($summary['rows'],'first'));
        $this->assertSame(['Kenderaan','Kenderaan'], array_column($summary['rows'],'second'));
        $this->assertSame([1,2], array_column($summary['rows'],'count'));
        $this->assertSame(['1600','440'], array_column($summary['rows'],'amount'));
        $this->assertSame('2040',$summary['total']);
        $this->assertSame(1,$summary['incomplete']);
        $this->workspaceCapture('rumusan-sewaan-umum',$view);
    }

    public function test_three_category_levels_manual_amounts_and_conditional_date_metadata(): void
    {
        [$bid,$estimate]=$this->gridContext();$response=$this->get($this->gridUrl($bid,$estimate))->assertOk();
        $columns=collect($response->viewData('columns'))->keyBy('key');$refs=$response->viewData('references');
        $this->assertSame(['Berkontrak','Tidak Berkontrak'],array_keys($refs));
        foreach($refs as $branches){$this->assertSame(32,array_sum(array_map('count',$branches)));$this->assertSame([''],array_keys($branches['Tanah']));}
        $this->assertSame(['kategori1','kategori2'],$columns['kategori3']['referenceParents']);$this->assertTrue($columns['kategori3']['referenceLeaf']);
        $this->assertArrayNotHasKey('activeWhen',$columns['tarikh_mula']);
        $this->assertSame('Tarikh Mula Kontrak',$columns['tarikh_mula']['monthlyLabel']);
        $this->assertFalse($columns->has('bil_bulan'));
        $this->assertSame('2028-01-01',$columns['tarikh_mula']['min']);$this->assertSame('2028-12-31',$columns['tarikh_tamat']['max']);
        foreach(['nama','jawatan','gred','unit','lokasi','tarikh_mula_kontrak','tarikh_tamat_kontrak'] as $key)$this->assertFalse($columns->has($key));
        $this->gridCapture('rental-empty',$response);$this->assertDatabaseCount('butiran_anggaran',0);$this->assertDatabaseCount('rekod_audit',0);
    }

    public function test_all_64_approved_combinations_save_with_blank_land_and_exact_broadcast_labels(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$definition=new \App\Services\DefinisiSewaanUmum(2028);$rows=[];
        foreach($definition->references() as $one=>$branches)foreach($branches as $two=>$types)foreach($types as $three=>$reference){
            $rows[]=$this->row($place,['kategori1'=>$one,'kategori2'=>$two,'kategori3'=>$three===''?null:$three,
                'tarikh_mula'=>'2028-01-01','tarikh_tamat'=>$one==='Berkontrak'?'2028-01-31':'2028-01-03']);
        }
        $this->assertCount(64,$rows);$this->postJson($this->gridUrl($bid,$estimate),$this->payload($bid,$estimate,$rows))->assertOk();$this->assertDatabaseCount('butiran_anggaran',64);
        foreach($estimate->butiran()->get() as $source){$this->assertTrue($definition->readable($source->data_sumber));$this->assertSame('360',$definition->preview($source->data_sumber));if($source->data_sumber->kategori2==='Tanah')$this->assertNull($source->data_sumber->kategori3);}
        $this->assertArrayHasKey('Sewa Alat Kelengkapan Penyiaran',$definition->references()['Berkontrak']);
        $this->assertArrayHasKey('Alat Kelengkapan Penyiaran',$definition->references()['Tidak Berkontrak']);
        $first=$this->get($this->gridUrl($bid,$estimate))->assertOk();$this->assertCount(25,$first->viewData('records'));
        $last=$this->get($this->gridUrl($bid,$estimate).'?page=3')->assertOk();$this->assertCount(14,$last->viewData('records'));
        $this->assertDatabaseCount('hasil_pengiraan',0);
    }

    public function test_category_pricing_boundaries_and_save_reopen(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $url = $this->gridUrl($bid, $estimate);
        $definition = new \App\Services\DefinisiSewaanUmum(2028);
        $contract = $this->row($place, ['kadar'=>'100']);
        $partial = array_replace($contract, ['tarikh_tamat'=>'2028-09-05']);
        $this->postJson($url, $this->payload($bid, $estimate, [$contract, $partial]))
            ->assertUnprocessable()->assertJsonValidationErrors('rekod.1.tarikh_tamat');
        $this->assertDatabaseCount('butiran_anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 0);

        $oneMonth = array_replace($contract, ['tarikh_mula'=>'2028-01-15', 'tarikh_tamat'=>'2028-02-14']);
        $quote = array_replace($contract, ['kategori1'=>'Tidak Berkontrak','tarikh_tamat'=>'2028-01-03']);
        $this->postJson($url, $this->payload($bid, $estimate, [$contract, $oneMonth, $quote]))
            ->assertOk();
        [$first, $second, $quoted] = $estimate->butiran()->orderBy('id')->get();
        $this->assertSame('8', $first->data_sumber->bil_bulan);
        $this->assertSame('1600', $definition->preview($first->data_sumber));
        $this->assertSame('1', $second->data_sumber->bil_bulan);
        $this->assertSame('200', $definition->preview($second->data_sumber));
        $this->assertNull($quoted->data_sumber->bil_bulan);
        $this->assertSame('200', $definition->preview($quoted->data_sumber));
        $reopened = $this->get($url)->assertOk();
        $amounts = $reopened->viewData('records')->pluck('preview', 'butiran_id');
        $this->assertSame('1600', $amounts[$first->id]);
        $this->assertSame('200', $amounts[$quoted->id]);

        $quote = array_replace($quote, [
            'butiran_id'=>$quoted->id, 'semakan_butiran'=>$quoted->semakan, 'tarikh_tamat'=>'2028-01-05',
        ]);
        $this->postJson($url, $this->payload($bid, $estimate, [$quote]))->assertOk();
        $this->assertSame('200', $definition->preview($quoted->fresh()->data_sumber));
        $quote['semakan_butiran'] = $quoted->fresh()->semakan;
        $quote['kategori1'] = 'Berkontrak';
        $this->postJson($url, $this->payload($bid, $estimate, [$quote]))->assertUnprocessable();
        $this->assertSame('Tidak Berkontrak', $quoted->fresh()->data_sumber->kategori1);
        $quote['tarikh_tamat'] = '2028-01-31';
        $this->postJson($url, $this->payload($bid, $estimate, [$quote]))->assertOk();
        $this->assertSame('1', $quoted->fresh()->data_sumber->bil_bulan);

        $edit = array_replace($contract, [
            'butiran_id'=>$first->id, 'semakan_butiran'=>$first->semakan,
            'tarikh_tamat'=>'2028-03-31', 'kadar'=>'1234.567',
        ]);
        $this->postJson($url, $this->payload($bid, $estimate, [$edit]))->assertOk();
        $first->refresh();
        $this->assertSame('7407.402', $definition->preview($first->data_sumber));
        $edit['semakan_butiran'] = $first->semakan;
        $audit = RekodAudit::count();
        $this->postJson($url, $this->payload($bid, $estimate, [$edit]))->assertOk();
        $this->assertSame($audit, RekodAudit::count());
        $this->gridCapture('rental-populated', $this->get($url)->assertOk());
    }

    public function test_historical_amounts_survive_reads_and_unrelated_edits(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $url = $this->gridUrl($bid, $estimate);
        $definition = new \App\Services\DefinisiSewaanUmum(2028);
        $input = $this->row($place, ['kategori1'=>'Tidak Berkontrak','tarikh_mula'=>null,'tarikh_tamat'=>null,'kadar'=>'100']);
        $stored = $definition->source($input);
        $stored->definition = 'os24000.sewaan-umum.v1';
        $stored->bil_bulan = '6';
        $record = \App\Models\ButiranAnggaran::forceCreate([
            'anggaran_id'=>$estimate->id,'ptj_id'=>$estimate->ptj_id,'tempat_bertugas_id'=>$place->id,
            'semakan'=>1,'data_sumber'=>$stored,
        ]);
        $response = $this->get($url)->assertOk();
        $this->assertSame('1200', $response->viewData('records')[0]['preview']);
        $this->assertEquals($stored, $record->fresh()->data_sumber);
        $this->gridCapture('rental-history', $response);

        $input += ['butiran_id'=>$record->id,'semakan_butiran'=>$record->semakan];
        $input['tujuan'] = 'Tajuk disunting';
        $this->postJson($url, $this->payload($bid, $estimate, [$input]))->assertOk();
        $record->refresh();
        $this->assertSame('6', $record->data_sumber->bil_bulan);
        $this->assertSame('1200', $definition->preview($record->data_sumber));
        $this->assertSame('os24000.sewaan-umum.v1', $record->data_sumber->definition);
    }

    public function test_programme_rental_defaults_to_non_contract_and_keeps_edited_dates(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $this->seed(\Database\Seeders\RpmReferenceSeeder::class);
        $initiative = \App\Models\PrakarsaRpm::firstOrFail();
        $strategy = \App\Models\StrategiRpm::findOrFail($initiative->strategi_id);
        $program = \App\Models\ProgramAktiviti::forceCreate([
            'bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'kitaran_id'=>$bid->kitaran_id,'tahun_kitaran'=>2028,
            'tempat_bertugas_id'=>$place->id,'teras_strategik_id'=>$strategy->teras_strategik_id,
            'strategi_id'=>$strategy->id,'prakarsa_id'=>$initiative->id,'created_by'=>$this->operator->id,
            'nama'=>'Program Ujian Sewaan','jenis'=>'Umum','kategori'=>'Mesyuarat','peringkat'=>'Negeri',
            'kaedah'=>'Bukan Pakej','tarikh_mula'=>'2028-02-28','tarikh_tamat'=>'2028-03-01','os_terpilih'=>[$this->os->id],
        ]);
        $generator = app(\App\Services\JanaButiranProgram::class);
        $generator->sync($bid, $program, null);
        $source = $estimate->butiran()->sole();
        $this->assertSame('Tidak Berkontrak', $source->data_sumber->kategori1);
        $this->assertSame('2028-02-28', $source->data_sumber->tarikh_mula);
        $this->assertSame('2028-03-01', $source->data_sumber->tarikh_tamat);
        $url = $this->gridUrl($bid, $estimate).'?program='.$program->id;
        $this->gridCapture('rental-programme', $this->get($url)->assertOk());
        $this->gridCapture('rental-programme-mixed', $this->get($this->gridUrl($bid, $estimate))->assertOk());
        $input = $this->row($place, ['butiran_id'=>$source->id,'semakan_butiran'=>$source->semakan,'kadar'=>'100']);
        $this->postJson($url, $this->payload($bid, $estimate, [$input]))->assertUnprocessable()->assertJsonValidationErrors('rekod.0.kategori1');
        $this->postJson($this->gridUrl($bid, $estimate), $this->payload($bid, $estimate, [
            $this->row($place, ['program_choice'=>$program->id]),
        ]))->assertUnprocessable()->assertJsonValidationErrors('rekod.0.kategori1');
        $this->assertDatabaseCount('butiran_anggaran', 1);
        $input['kategori1'] = 'Tidak Berkontrak';
        $this->postJson($url, $this->payload($bid, $estimate, [$input]))->assertOk();
        $program->forceFill(['nama'=>'Nama Baharu','tarikh_tamat'=>'2028-03-05'])->save();
        $generator->sync($bid->fresh(), $program->fresh(), null);
        $source->refresh();
        $this->assertSame('2028-01-01', $source->data_sumber->tarikh_mula);
        $this->assertSame('2028-08-31', $source->data_sumber->tarikh_tamat);
        $this->assertNull($source->data_sumber->bil_bulan);
        $this->assertSame('Nama Baharu', $source->data_sumber->tujuan);
        $this->assertSame('200', (new \App\Services\DefinisiSewaanUmum(2028))->preview($source->data_sumber));

        // Preserve old linked contract rows during programme metadata edits, but do not allow new ones.
        $historic = clone $source->data_sumber;
        $historic->kategori1 = 'Berkontrak';
        $historic->bil_bulan = '8';
        $source->forceFill(['data_sumber'=>$historic])->save();
        $program->forceFill(['nama'=>'Nama Sejarah'])->save();
        $generator->sync($bid->fresh(), $program->fresh(), null);
        $source->refresh();
        $this->assertSame('Berkontrak', $source->data_sumber->kategori1);
        $this->assertSame('8', $source->data_sumber->bil_bulan);
        $this->assertSame($program->id, $source->program_aktiviti_id);
        $this->assertFalse(collect($this->get($url)->assertOk()->viewData('records'))->firstWhere('butiran_id', $source->id)['editable']);
    }

    public function test_five_existing_general_rental_mappings_are_separate_from_machine_rental(): void
    {
        [$bid,$estimate]=$this->gridContext();$code=\App\Models\KodAktiviti::where('aktiviti_kewangan_id',$this->activity->id)->sole();
        foreach([['Pengurusan Pentadbiran Negeri','010801'],['Pendidikan Rendah','030219'],['Pendidikan Awal','030101'],['Pendidikan Menengah','030301'],['Pengurusan Asrama','030313']] as [$name,$value]){
            $this->activity->update(['nama'=>$name]);$code->update(['kod_aktiviti'=>$value]);$this->get($this->gridUrl($bid,$estimate))->assertOk();
            $this->assertInstanceOf(\App\Services\DefinisiSewaanUmum::class,app(\App\Services\KatalogDefinisiAnggaran::class)->untuk($this->os,$bid->fresh()));
            $code->update(['kod_aktiviti'=>'999999']);$this->get($this->gridUrl($bid,$estimate))->assertNotFound();
        }
        $definition=new \App\Services\DefinisiSewaanUmum(2028);
        foreach([['24000','Sewaan Mesin Fotostat dan Riso'],['29000','Bacaan Meter Mesin Fotostat'],['29000','Sewaan']] as [$object,$name])$this->assertFalse($definition->supports(new RujukanOs(['kod_objek'=>$object,'butiran_perbelanjaan'=>$name])));
        $this->os->dikecualikan=true;$this->assertFalse($definition->supports($this->os));
    }

    public function test_invalid_categories_conditional_dates_and_inactive_or_derived_injections_are_atomic(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$url=$this->gridUrl($bid,$estimate);
        foreach([['kategori1'=>'Other'],['kategori2'=>'Other'],['kategori2'=>'Kenderaan','kategori3'=>'Dewan (Venue)'],
            ['kategori2'=>'Tanah','kategori3'=>'Tanah'],['kategori1'=>'Berkontrak','kategori2'=>'Alat Kelengkapan Penyiaran','kategori3'=>'Alat Kelengkapan Penyiaran'],
            ['kategori1'=>'Tidak Berkontrak','kategori2'=>'Sewa Alat Kelengkapan Penyiaran','kategori3'=>'Alat Kelengkapan Penyiaran','tarikh_mula'=>null,'tarikh_tamat'=>null],
            ['kategori1'=>null,'kategori2'=>'Pelbagai'],['tarikh_mula'=>'2027-12-31'],['tarikh_tamat'=>'2029-01-01'],['tarikh_mula'=>'2028-02-30'],['tarikh_tamat'=>'2028-02-27'],
            ['nama'=>'Someone'],['unit'=>'Unit'],['lokasi'=>'Office'],['tempoh'=>'3'],['preview'=>'4320'],['bil_unit'=>'1,000'],['kadar'=>'1e2'],['bil_bulan'=>'9'],['tujuan'=>str_repeat('x',1001)],
            ['kategori1'=>[]],['kategori2'=>[]],['kategori3'=>[]]] as $extra){
            $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place),$this->row($place,$extra)]))->assertUnprocessable();
            $this->assertDatabaseCount('butiran_anggaran',0);$this->assertDatabaseCount('rekod_audit',0);
        }
    }

    public function test_incomplete_drafts_never_invent_required_rates_or_dates(): void
    {
        [$bid,$estimate,$place] = $this->gridContext();
        $url = $this->gridUrl($bid,$estimate);
        $definition = new \App\Services\DefinisiSewaanUmum(2028);
        $empty = array_fill_keys(['tujuan','kategori1','kategori2','kategori3','tarikh_mula','tarikh_tamat','bil_unit','kadar'], null);
        $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place,$empty)]))->assertOk();
        $this->assertDatabaseCount('butiran_anggaran',0);
        foreach (['Berkontrak', 'Tidak Berkontrak'] as $category) {
            $missing = $this->row($place, ['kategori1'=>$category,'tarikh_tamat'=>null]);
            $this->postJson($url,$this->payload($bid,$estimate,[$missing]))
                ->assertUnprocessable()->assertJsonValidationErrors('rekod.0.tarikh_tamat');
        }
        $draft = $this->row($place,['kategori3'=>null,'kadar'=>null]);
        $this->postJson($url,$this->payload($bid,$estimate,[$draft]))->assertOk();
        $source = $estimate->butiran()->sole()->data_sumber;
        $this->assertNull($source->kadar);
        $this->assertNull($definition->preview($source));
        $this->gridCapture('rental-partial',$this->get($url)->assertOk());
    }

    public function test_live_guards_readonly_cross_ptj_and_audited_removal_are_preserved(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$url=$this->gridUrl($bid,$estimate);$data=$this->payload($bid,$estimate,[$this->row($place)]);
        $this->postJson($url,$data)->assertOk();$this->postJson($url,$data)->assertConflict();$source=$estimate->butiran()->sole();
        $other=\App\Models\TempatBertugas::create(['ptj_id'=>$this->other->id,'nama'=>'Sektor Perancangan','jenis'=>'sektor']);
        $this->postJson($url,$this->payload($bid,$estimate,[$this->row($other)]))->assertForbidden();
        $this->phase->forceFill(['dibuka'=>false])->save();$this->postJson($url,$this->payload($bid,$estimate,[$this->row($place)]))->assertForbidden();$this->phase->forceFill(['dibuka'=>true])->save();
        $this->operator->penugasanPeranan()->delete();$this->workspaceRole(Peranan::PemantauBidaan);$this->gridCapture('rental-readonly',$this->get($url)->assertOk());
        $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place)]))->assertForbidden();
        $this->operator->penugasanPeranan()->delete();$this->workspaceRole(Peranan::PenyediaAnggaran);
        $this->postJson($url,$this->payload($bid,$estimate,[],[['butiran_id'=>$source->id,'semakan_butiran'=>$source->semakan]]))->assertOk();
        $this->assertSame('source.draft_deleted',RekodAudit::orderByDesc('id')->first()->tindakan);
    }
}
