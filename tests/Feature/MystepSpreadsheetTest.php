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

class MystepSpreadsheetTest extends TestCase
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
        $this->os = RujukanOs::create(['kod_objek' => '29000', 'butiran_perbelanjaan' => 'MySTEP']);
        $this->unconfigured = RujukanOs::create(['kod_objek' => '29000', 'butiran_perbelanjaan' => 'Pakej (Mesyuarat/ Bengkel/ Kursus)']);
        $code=\App\Models\KodAktiviti::create(['aktiviti_kewangan_id'=>$this->activity->id,'kod_aktiviti'=>'010812']);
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
    private function row($place,array $extra=[]): array {return array_replace(['tempat_bertugas_id'=>$place->id,'kategori1'=>'Guru Ganti','tujuan'=>'Cuti Bersalin','kategori2'=>'Setaraf Ijazah Sarjana Muda','tarikh_mula'=>'2028-01-01','tarikh_tamat'=>'2028-12-31','bil_unit'=>'2'],$extra);}
    private function gridCapture(string $name,$response): void
    {
        $this->workspaceCapture($name,$response);
        if(getenv('ABM_UI_CAPTURE')==='1')foreach(['abm-money.js','anggaran-grid.css','anggaran-grid.js'] as $asset)copy(public_path($asset),storage_path('app/ui-qa/'.$asset));
    }
    public function test_shared_template_has_independent_choices_prescribed_totals_and_budget_year_dates(): void
    {
        [$bid,$estimate]=$this->gridContext();$response=$this->get($this->gridUrl($bid,$estimate))->assertOk();$columns=collect($response->viewData('columns'))->keyBy('key');
        $this->assertCount(3,$columns['kategori1']['values']);$this->assertCount(6,$columns['tujuan']['values']);$this->assertFalse(isset($columns['tujuan']['dependsOn']));
        $this->assertSame(['2638.35','2408.85','2179.35','1949.85'],array_column($response->viewData('references'),'kadar'));
        $this->assertSame('2028-01-01',$columns['tarikh_mula']['min']);$this->assertSame('2028-12-31',$columns['tarikh_tamat']['max']);$this->assertSame('Orang',$columns['unit']['value']);
        foreach(['nama','jawatan','gred','kategori3','bil_bulan'] as $key)$this->assertFalse($columns->has($key));
        $this->gridCapture('mystep-empty',$response);$this->assertDatabaseCount('butiran_anggaran',0);$this->assertDatabaseCount('rekod_audit',0);
    }
    public function test_all_purposes_apply_to_all_categories_and_exact_monthly_rates_save_reopen_edit(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$url=$this->gridUrl($bid,$estimate);$definition=new \App\Services\DefinisiMystep(2028);$rows=[];
        foreach($definition->categories() as $category)foreach($definition->purposes() as $purpose)$rows[]=$this->row($place,['kategori1'=>$category,'tujuan'=>$purpose]);
        $this->postJson($url,$this->payload($bid,$estimate,$rows))->assertOk();$this->assertDatabaseCount('butiran_anggaran',18);
        $first=$estimate->butiran()->orderBy('id')->first();$this->assertSame('63320.4',$definition->preview($first->data_sumber));$this->assertSame(366,$definition->duration($first->data_sumber));$this->assertSame('12',$first->data_sumber->bil_bulan);
        $this->gridCapture('mystep-populated',$this->get($url)->assertOk());
        foreach(array_combine(array_keys($definition->references()),['63320.4','57812.4','52304.4','46796.4']) as $qualification=>$amount){
            $row=$this->row($place,['butiran_id'=>$first->id,'semakan_butiran'=>$first->fresh()->semakan,'kategori2'=>$qualification]);
            $this->postJson($url,$this->payload($bid,$estimate,[$row]))->assertOk();$this->assertSame($amount,$definition->preview($first->fresh()->data_sumber));
        }
        $row['semakan_butiran']=$first->fresh()->semakan;$count=RekodAudit::count();$this->postJson($url,$this->payload($bid,$estimate,[$row]))->assertOk();$this->assertSame($count,RekodAudit::count());
        $this->assertDatabaseCount('hasil_pengiraan',0);$this->assertEqualsCanonicalizing(['definition','kategori1','tujuan','kategori2','tarikh_mula','tarikh_tamat','bil_unit','bil_bulan'],array_keys(get_object_vars($first->fresh()->data_sumber)));
    }
    public function test_all_seven_existing_variant_mappings_use_the_same_definition_and_other_contexts_are_rejected(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$code=\App\Models\KodAktiviti::where('aktiviti_kewangan_id',$this->activity->id)->sole();
        foreach([
            ['Pengurusan Pentadbiran Negeri','MySTEP','010812'],['Pendidikan Rendah','MySTEP - Guru Ganti','030223'],['Pendidikan Rendah','MySTEP - Pembantu Pengurusan Murid (PPM) Ganti','030226'],
            ['Pendidikan Awal','MySTEP - Guru Ganti','030106'],['Pendidikan Awal','MySTEP - Pembantu Pengurusan Murid (PPM) Ganti','030105'],
            ['Pendidikan Menengah','MySTEP - Guru Ganti','030305'],['Pendidikan Menengah','MySTEP - Pembantu Pengurusan Murid (PPM) Ganti','030309'],
        ] as [$activity,$label,$value]){
            $this->activity->update(['nama'=>$activity]);$this->os->update(['butiran_perbelanjaan'=>$label]);$code->update(['kod_aktiviti'=>$value]);
            $this->get($this->gridUrl($bid,$estimate))->assertOk();$this->assertInstanceOf(\App\Services\DefinisiMystep::class,app(\App\Services\KatalogDefinisiAnggaran::class)->untuk($this->os,$bid->fresh()));
            $code->update(['kod_aktiviti'=>'999999']);$this->get($this->gridUrl($bid,$estimate))->assertNotFound();
        }
        $this->activity->update(['nama'=>'Pengurusan Asrama']);$this->get($this->gridUrl($bid,$estimate))->assertNotFound();
        $this->assertNull(app(\App\Services\KatalogDefinisiAnggaran::class)->untuk($this->unconfigured,$bid->fresh()));
    }
    public function test_invalid_dates_references_and_derived_field_injection_are_atomic(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$url=$this->gridUrl($bid,$estimate);
        foreach([['bil_bulan'=>'5'],['bil_bulan'=>null],['tarikh_mula'=>'2028-01-15'],['tarikh_tamat'=>'2028-03-15'],['kadar'=>'2638.35'],['unit'=>'Orang'],['tempoh'=>'3'],['nama'=>'Someone'],['kategori1'=>'Other'],['tujuan'=>'Other'],['kategori2'=>'Other'],['tarikh_mula'=>'2027-12-31'],['tarikh_tamat'=>'2029-01-01'],['tarikh_mula'=>'2028-02-30'],['tarikh_tamat'=>'2028-02-27'],['bil_unit'=>'1,000']] as $extra){
            $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place),$this->row($place,$extra)]))->assertUnprocessable();$this->assertDatabaseCount('butiran_anggaran',0);$this->assertDatabaseCount('rekod_audit',0);
        }
        $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place,['tarikh_mula'=>'2028-02-01','tarikh_tamat'=>'2028-02-29','bil_unit'=>'1'])]))->assertOk();
        $definition=new \App\Services\DefinisiMystep(2028);
        $leap=$estimate->butiran()->sole()->data_sumber;
        $this->assertSame('1',$leap->bil_bulan);
        $this->assertSame('2638.35',$definition->preview($leap));
        $this->assertSame(29,$definition->duration($leap));
    }
    public function test_blank_or_incomplete_dates_have_no_amount_or_default_months(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$url=$this->gridUrl($bid,$estimate);$keys=['kategori1','tujuan','kategori2','tarikh_mula','tarikh_tamat','bil_unit'];
        $blank=$this->row($place,array_fill_keys($keys,null));$this->postJson($url,$this->payload($bid,$estimate,[$blank]))->assertOk();$this->assertDatabaseCount('butiran_anggaran',0);
        $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place,['tarikh_tamat'=>null])]))->assertOk();$source=$estimate->butiran()->sole()->data_sumber;
        $definition=new \App\Services\DefinisiMystep(2028);$this->assertNull($definition->preview($source));$this->assertNull($definition->duration($source));$this->assertNull($source->bil_bulan);$this->gridCapture('mystep-partial',$this->get($url)->assertOk());
    }
    public function test_unified_mystep_card_is_listed_with_os29000_in_the_bid_catalogue(): void
    {
        [$bid] = $this->gridContext();
        $code = \App\Models\KodAktiviti::where('aktiviti_kewangan_id', $this->activity->id)->sole();

        foreach ([28000 => 'Penyelenggaraan', 42000 => 'Subsidi Yuran TASKA'] as $objectCode => $label) {
            $os = RujukanOs::create(['kod_objek' => (string) $objectCode, 'butiran_perbelanjaan' => $label]);
            PemetaanOs::create(['aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $os->id,
                'kod_aktiviti_id' => $code->id, 'singkatan_sumber' => 'PPN', 'butiran_asal' => $label,
                'status_sumber' => 'Aktif']);
            TetapanAksesPtj::create(['kategori_ptj' => 'JPNT', 'aktiviti_kewangan_id' => $this->activity->id,
                'rujukan_os_id' => $os->id, 'dibenarkan' => true]);
        }

        TetapanAksesPtj::create(['kategori_ptj' => 'JPNT', 'aktiviti_kewangan_id' => $this->activity->id,
            'rujukan_os_id' => $this->unconfigured->id, 'dibenarkan' => true]);

        Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $bid->ptj_id,
            'rujukan_os_id' => $this->unconfigured->id, 'diaktifkan' => true, 'semakan' => 1]);

        $view = $this->get(route('bids.show', $bid->id))->assertOk();
        $this->workspaceCapture('bid-os-catalogue-layout', $view);
        $view->assertSeeInOrder([
            '<h3>Penyelenggaraan</h3>',
            '<h3>MySTEP</h3>',
            '<p class="small">Sediakan butiran melalui jadual draf.</p>',
            '<h3>Pakej (Mesyuarat/ Bengkel/ Kursus)</h3>',
            '<h3>Subsidi Yuran TASKA</h3>',
        ], false);
        $this->assertSame(1, substr_count($view->getContent(), 'id="os-mystep"'));
        $view->assertSee(route('mystep.show', $bid->id));
    }

    public function test_unified_mystep_and_normal_estimate_share_scoped_navigation_and_context(): void
    {
        [$bid, $estimate] = $this->gridContext();
        TetapanAksesPtj::create(['kategori_ptj' => 'JPNT', 'aktiviti_kewangan_id' => $this->activity->id,
            'rujukan_os_id' => $this->unconfigured->id, 'dibenarkan' => true]);
        $other = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $bid->ptj_id,
            'rujukan_os_id' => $this->unconfigured->id, 'diaktifkan' => true, 'semakan' => 1]);
        $family = route('mystep.show', $bid->id);
        $normal = route('estimates.show', [$bid->id, $other->id]);
        $nav = route('estimates.navigate', $bid->id);

        $summary = $this->get($family)->assertOk()
            ->assertSeeInOrder(['Kitaran ABM', 'PTJ', 'Aktiviti Kewangan', 'Status Bidaan', 'Anggaran (OS)', 'Rumusan Anggaran'])
            ->assertSee('aria-label="Navigasi OS"', false)->assertSee('rel="next"', false);
        $this->assertMatchesRegularExpression('/<a aria-label="Bida Peruntukan"[^>]+class="nav-link selected"[^>]+aria-current="location"/',
            $summary->getContent());
        $this->assertSame($this->os->id, $summary->viewData('currentNavigationOsId'));
        $this->assertSame($normal, $summary->viewData('next')['url']);
        $this->assertNull($summary->viewData('previous'));
        $this->workspaceCapture('mystep-navigation-active', $summary);

        $ordinary = $this->get($normal)->assertOk()->assertSee('rel="prev"', false);
        $this->assertSame($family, $ordinary->viewData('previous')['url']);
        $this->assertSame($this->unconfigured->id, $ordinary->viewData('currentNavigationOsId'));
        $this->workspaceCapture('mystep-navigation-normal', $ordinary);
        $this->get($nav.'?os_id='.$this->os->id)->assertRedirect($family);
        $this->get($nav.'?os_id='.$this->unconfigured->id)->assertRedirect($normal);

        TetapanAksesPtj::where('rujukan_os_id', $this->unconfigured->id)->update(['dibenarkan' => false]);
        $restricted = $this->get($family)->assertOk();
        $this->assertCount(1, $restricted->viewData('navigation'));
        $this->assertNull($restricted->viewData('next'));
        $this->get($nav.'?os_id='.$this->unconfigured->id)->assertNotFound();
        $this->assertDatabaseCount('anggaran', 2);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_mystep_card_requires_activation_before_showing_buka(): void
    {
        $bid = $this->workspaceBid();
        $url = route('bids.show', $bid->id);
        $summary = route('mystep.show', $bid->id);
        $activation = route('bids.os-form', [$bid->id, $this->os->id]);
        $inactive = $this->get($url)->assertOk()
            ->assertSee('class="bid-card inactive" id="os-mystep"', false)
            ->assertSee('Belum Aktif')->assertSee('action="'.$activation.'" data-os-activate', false)->assertDontSee('href="'.$activation.'"', false)->assertDontSee('href="'.$summary.'"', false);
        $this->workspaceCapture('mystep-card-never-activated', $inactive);
        $this->assertDatabaseCount('anggaran', 0);
        $this->post(route('bids.os-activate', [$bid->id, $this->os->id]), ['semakan' => $bid->fresh()->semakan])
            ->assertRedirect($url);
        $active = $this->get($url)->assertOk()->assertSee('class="bid-card" id="os-mystep"', false)
            ->assertSee('Diaktifkan')->assertSee('href="'.$summary.'"', false);
        $this->workspaceCapture('mystep-card-active', $active);
        $estimate = $bid->anggaran()->sole();
        $estimate->forceFill(['diaktifkan' => false])->save();
        $this->get($url)->assertOk()->assertSee('class="bid-card inactive" id="os-mystep"', false)
            ->assertSee('Aktifkan Semula OS')->assertSee('action="'.$activation.'" data-os-activate', false)->assertDontSee('href="'.$summary.'"', false);
        $this->assertDatabaseCount('anggaran', 1);
        $this->phase->forceFill(['dibuka' => false])->save();
        $closed = $this->get($url)->assertOk()->assertDontSee('href="'.$summary.'"', false)
            ->assertDontSee('href="'.$activation.'"', false)->assertDontSee('data-os-activate', false)->assertSee('Belum Aktif');
        $this->workspaceCapture('mystep-card-closed', $closed);
    }

    public function test_mystep_summary_keeps_management_only_on_the_bid_card(): void
    {
        [$bid, $estimate] = $this->gridContext();
        $summaryUrl = route('mystep.show', $bid->id);
        $listUrl = route('bids.show', $bid->id);
        $editorUrl = route('mystep.editor', $bid->id);
        $activate = route('bids.os-form', [$bid->id, $this->os->id]);
        $deactivate = route('bids.os-deactivate-form', [$bid->id, $this->os->id]);

        $this->get($listUrl)->assertOk()->assertSee($deactivate);
        $active = $this->get($summaryUrl)->assertOk()
            ->assertSee('Rumusan Anggaran')->assertSee('Log Tindakan')
            ->assertSee($listUrl)->assertSee($editorUrl)
            ->assertDontSee('Status Kategori MySTEP')->assertDontSee($activate)->assertDontSee($deactivate);
        $this->workspaceCapture('mystep-family-summary-active', $active);

        $estimate->forceFill(['diaktifkan' => false])->save();
        $this->get($listUrl)->assertOk()->assertSee('action="'.$activate.'" data-os-activate', false)->assertDontSee($deactivate);
        $inactive = $this->get($summaryUrl)->assertOk()
            ->assertSee('Tiada butiran lengkap untuk dirumuskan.')->assertSee($listUrl)
            ->assertDontSee($editorUrl)->assertDontSee('Status Kategori MySTEP')
            ->assertDontSee($activate)->assertDontSee($deactivate);
        $this->workspaceCapture('mystep-family-summary-inactive', $inactive);
        $this->get($editorUrl)->assertConflict();
    }

    public function test_mystep_card_management_uses_standard_permissions_and_bypass(): void
    {
        [$bid, $estimate] = $this->gridContext();
        $url = route('bids.show', $bid->id);
        $deactivate = route('bids.os-deactivate-form', [$bid->id, $this->os->id]);
        $activate = route('bids.os-form', [$bid->id, $this->os->id]);

        $this->get($url)->assertOk()->assertSee($deactivate)->assertDontSee('Pintasan Superadmin · Nyahaktifkan OS');
        $this->phase->forceFill(['dibuka' => false])->save();
        $this->get($url)->assertOk()->assertDontSee($deactivate);
        $this->get($deactivate)->assertForbidden();

        $this->workspaceRole(Peranan::Superadmin);
        $this->withSession(['abm_access_revision' => $this->operator->fresh()->access_revision]);
        $this->get($url)->assertOk()->assertDontSee('Pintasan Superadmin · Nyahaktifkan OS')->assertSee($deactivate);
        $this->get($deactivate)->assertOk()->assertSee('name="reason"', false);
        $this->assertTrue($estimate->fresh()->diaktifkan);

        $estimate->forceFill(['diaktifkan' => false])->save();
        $this->get($url)->assertOk()->assertDontSee($deactivate)
            ->assertDontSee('Pintasan Superadmin · Aktifkan OS')->assertSee('Aktifkan Semula OS')->assertSee($activate);
        $this->get($activate)->assertOk()->assertSee('Alasan pintasan Superadmin');
    }

    public function test_unified_mystep_routes_new_rows_atomically_and_keeps_saved_rows_on_their_code(): void
    {
        [$bid, $guru, $place] = $this->gridContext();
        $this->activity->update(['nama' => 'Pendidikan Rendah']);
        $this->os->update(['butiran_perbelanjaan' => 'MySTEP - Guru Ganti']);
        \App\Models\KodAktiviti::where('aktiviti_kewangan_id', $this->activity->id)->sole()
            ->update(['kod_aktiviti' => '030223']);
        $ppmOs = RujukanOs::create(['kod_objek' => '29000',
            'butiran_perbelanjaan' => 'MySTEP - Pembantu Pengurusan Murid (PPM) Ganti']);
        $ppmCode = \App\Models\KodAktiviti::create(['aktiviti_kewangan_id' => $this->activity->id, 'kod_aktiviti' => '030226']);
        PemetaanOs::create(['aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $ppmOs->id,
            'kod_aktiviti_id' => $ppmCode->id, 'singkatan_sumber' => 'PPN', 'butiran_asal' => $ppmOs->butiran_perbelanjaan,
            'status_sumber' => 'Aktif']);
        TetapanAksesPtj::create(['kategori_ptj' => 'JPNT', 'aktiviti_kewangan_id' => $this->activity->id,
            'rujukan_os_id' => $ppmOs->id, 'dibenarkan' => true]);
        $this->post(route('bids.os-activate', [$bid->id, $ppmOs->id]), ['semakan' => $bid->fresh()->semakan])
            ->assertRedirect(route('bids.show', $bid->id));
        $ppm = $bid->anggaran()->where('rujukan_os_id', $ppmOs->id)->sole();
        $this->assertTrue($ppm->diaktifkan);

        // The first catalogue category is inactive while its sibling is active.
        // Shared navigation represents the family once and derives its state from either category.
        $guru->forceFill(['diaktifkan' => false])->save();
        $mixedCard = $this->get(route('bids.show', $bid->id))->assertOk()
            ->assertSee('class="bid-card" id="os-mystep"', false)->assertSee('Diaktifkan')
            ->assertSee('href="'.route('mystep.show', $bid->id).'"', false);
        $this->workspaceCapture('mystep-card-mixed', $mixedCard);
        $mixed = $this->get(route('mystep.show', $bid->id))->assertOk()->assertSee('Buka Jadual Butiran');
        $familyItems = $mixed->viewData('navigation')->where('url', route('mystep.show', $bid->id));
        $this->assertCount(1, $familyItems);
        $this->assertTrue($familyItems->first()['active']);
        $this->assertSame($familyItems->first()['os']->id, $mixed->viewData('currentNavigationOsId'));
        $this->assertNull($mixed->viewData('previous'));
        $this->assertNull($mixed->viewData('next'));
        $this->workspaceCapture('mystep-navigation-mixed', $mixed);
        foreach ([$this->os, $ppmOs] as $categoryOs) {
            $this->get(route('estimates.navigate', ['bid' => $bid->id, 'os_id' => $categoryOs->id]))
                ->assertRedirect(route('mystep.show', $bid->id));
        }
        $ppm->forceFill(['diaktifkan' => false])->save();
        $inactive = $this->get(route('mystep.show', $bid->id))->assertOk()
            ->assertSee('MySTEP (Belum Aktif)')->assertDontSee('Buka Jadual Butiran');
        $this->assertFalse($inactive->viewData('navigation')->sole()['active']);
        $guru->forceFill(['diaktifkan' => true])->save();
        $ppm->forceFill(['diaktifkan' => true])->save();
        $this->get(route('mystep.show', [$bid->id, 'audit_page' => 1]))
            ->assertOk()->assertSee('OS diaktifkan')->assertDontSee('Status Kategori MySTEP')
            ->assertDontSee(route('bids.os-deactivate-form', [$bid->id, $this->os->id]))
            ->assertDontSee(route('bids.os-deactivate-form', [$bid->id, $ppmOs->id]));

        $list = $this->get(route('bids.show', $bid->id))->assertOk();
        $this->assertSame(1, substr_count($list->getContent(), 'id="os-mystep"'));
        $list->assertSee(route('mystep.show', $bid->id))->assertDontSee('<h3>MySTEP - Pembantu Pengurusan Murid (PPM) Ganti</h3>', false)
            ->assertSee(route('bids.os-deactivate-form', [$bid->id, $this->os->id]))
            ->assertSee(route('bids.os-deactivate-form', [$bid->id, $ppmOs->id]));

        $editor = $this->get(route('mystep.editor', $bid->id))->assertOk();
        $this->gridCapture('mystep-unified-editor', $editor);
        $this->assertSame(['Guru Ganti', 'Pembantu Pengurusan Murid'],
            array_column($editor->viewData('columns'), null, 'key')['kategori1']['values']);
        $url = route('mystep.save', $bid->id);
        $first = $this->row($place, ['tarikh_tamat' => '2028-03-31']);
        $second = $this->row($place, ['kategori1' => 'Pembantu Pengurusan Murid', 'tarikh_tamat' => '2028-02-29']);
        $this->postJson($url, $this->payload($bid, $guru, [$first, ['tarikh_tamat' => '2028-02-15'] + $second]))
            ->assertUnprocessable()->assertJsonValidationErrors('rekod.1.tarikh_tamat');
        $this->assertDatabaseCount('butiran_anggaran', 0);
        $this->postJson($url, $this->payload($bid, $guru, [
            ['kategori1' => 'Pengurusan'] + $first,
        ]))->assertUnprocessable()->assertJsonValidationErrors('rekod.0.kategori1');
        $this->postJson($url, $this->payload($bid, $guru, [$first, $second]))->assertOk();

        $original = $guru->butiran()->sole();
        $this->assertSame('Guru Ganti', $original->data_sumber->kategori1);
        $this->assertSame('Pembantu Pengurusan Murid', $ppm->butiran()->sole()->data_sumber->kategori1);
        $summary = $this->get(route('mystep.show', $bid->id))->assertOk()
            ->assertSee('Rumusan Anggaran')->assertSee('Log Tindakan')->viewData('summary');
        $this->assertSame('10', $summary['person_months']);
        $this->assertTrue(\Brick\Math\BigDecimal::of($summary['total'])->isEqualTo('26383.50'));

        $this->postJson($url, $this->payload($bid, $guru, [
            ['butiran_id' => $original->id, 'semakan_butiran' => $original->semakan] + $second,
        ]))->assertUnprocessable()->assertJsonValidationErrors('rekod.0.kategori1');
        $this->assertSame($guru->id, $original->fresh()->anggaran_id);
        $this->assertDatabaseCount('butiran_anggaran', 2);
        // The original editor opened before both distinct category drafts were added.
        $stale = ['draft_context'=>$editor->viewData('draftContext'),'operation_id'=>(string) \Illuminate\Support\Str::uuid(),
            'semakan_bidaan'=>$editor->viewData('bid')->semakan,'semakan_anggaran'=>$editor->viewData('estimate')->semakan,
            'rekod'=>[$first],'padam'=>[]];
        $this->postJson($url,$stale)->assertOk();
        $this->postJson($url,$stale)->assertOk();
        $this->assertDatabaseCount('butiran_anggaran',3);
        $this->assertSame(2,$guru->butiran()->count());
    }

    public function test_mystep_overview_groups_complete_rows_and_separates_incomplete_rows(): void
    {
        [$bid, $estimate, $place] = $this->gridContext();
        $overview = route('estimates.show', [$bid->id, $estimate->id]);
        $empty = $this->get($overview)->assertOk()
            ->assertSee('Rumusan Anggaran')->assertSee('Tiada butiran lengkap untuk dirumuskan.')
            ->assertDontSee('Senarai Butiran Anggaran');
        $this->workspaceCapture('mystep-summary-empty', $empty);

        $this->postJson($this->gridUrl($bid, $estimate), $this->payload($bid, $estimate, [
            $this->row($place, ['tarikh_tamat' => '2028-03-31']),
            $this->row($place, ['tarikh_tamat' => '2028-01-31', 'bil_unit' => '1']),
            $this->row($place, ['kategori1' => 'Pengurusan', 'kategori2' => 'Setaraf Diploma/ Sijil Tinggi Pelajaran Malaysia',
                'tarikh_tamat' => '2028-02-29', 'bil_unit' => '1']),
            $this->row($place, ['tarikh_tamat' => null]),
        ]))->assertOk();

        $response = $this->get($overview.'?page=99')->assertOk()
            ->assertSee('1 butiran belum lengkap')
            ->assertSee('Buka Jadual Butiran')
            ->assertSee('Log Tindakan')
            ->assertDontSee('Rujukan Butiran')
            ->assertDontSee('Disimpan Pada');
        $summary = $response->viewData('mystepSummary');
        $this->assertCount(2, $summary['rows']);
        $this->assertEquals(['Guru Ganti', 'Pengurusan'], array_column($summary['rows'], 'category'));
        $this->assertSame(['7', '2'], array_column($summary['rows'], 'person_months'));
        $this->assertTrue(\Brick\Math\BigDecimal::of($summary['total'])->isEqualTo('23286.15'));
        $this->assertSame('9', $summary['person_months']);
        $this->assertSame(1, $summary['incomplete']);
        $this->assertSame(4, $estimate->butiran()->count());
        $this->workspaceCapture('mystep-summary-populated', $response);
    }

    public function test_legacy_months_are_preserved_until_dates_change(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$url=$this->gridUrl($bid,$estimate);
        $definition=new \App\Services\DefinisiMystep(2028);
        $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place)]))->assertOk();
        $row=$estimate->butiran()->sole();
        $legacy=clone $row->data_sumber;
        $legacy->definition=\App\Services\DefinisiMystep::LEGACY_VERSION;
        $legacy->tarikh_mula='2028-02-28';$legacy->tarikh_tamat='2028-03-01';$legacy->bil_bulan='5';
        $row->forceFill(['data_sumber'=>$legacy])->save();
        $response=$this->get($url)->assertOk();
        $this->assertSame('26383.5',$response->viewData('records')->first()['preview']);
        $this->assertSame('5',$response->viewData('records')->first()['bil_bulan']);
        $this->gridCapture('mystep-legacy',$response);
        $update=$this->row($place,['butiran_id'=>$row->id,'semakan_butiran'=>$row->semakan,'tarikh_mula'=>'2028-02-28','tarikh_tamat'=>'2028-03-01','bil_unit'=>'1']);
        $this->postJson($url,$this->payload($bid,$estimate,[$update]))->assertOk();
        $row->refresh();$this->assertSame('5',$row->data_sumber->bil_bulan);
        $this->assertSame('13191.75',$definition->preview($row->data_sumber));
        $update['semakan_butiran']=$row->semakan;$update['tarikh_tamat']='2028-03-31';
        $this->postJson($url,$this->payload($bid,$estimate,[$update]))->assertUnprocessable()->assertJsonValidationErrors('rekod.0.tarikh_mula');
        $update['tarikh_mula']='2028-01-01';
        $this->postJson($url,$this->payload($bid,$estimate,[$update]))->assertOk();
        $row->refresh();
        $this->assertSame(\App\Services\DefinisiMystep::VERSION,$row->data_sumber->definition);
        $this->assertSame('3',$row->data_sumber->bil_bulan);
        $this->assertSame('7915.05',$definition->preview($row->data_sumber));
    }

    public function test_live_guards_readonly_and_audited_removal_are_retained(): void
    {
        [$bid,$estimate,$place]=$this->gridContext();$url=$this->gridUrl($bid,$estimate);$data=$this->payload($bid,$estimate,[$this->row($place)]);
        $this->postJson($url,$data)->assertOk();$this->postJson($url,$data)->assertConflict();$source=$estimate->butiran()->sole();
        $this->phase->forceFill(['dibuka'=>false])->save();$this->postJson($url,$this->payload($bid,$estimate,[$this->row($place)]))->assertForbidden();$this->phase->forceFill(['dibuka'=>true])->save();
        $this->operator->penugasanPeranan()->delete();$this->workspaceRole(Peranan::PemantauBidaan);$this->gridCapture('mystep-readonly',$this->get($url)->assertOk());
        $this->postJson($url,$this->payload($bid,$estimate,[$this->row($place)]))->assertForbidden();
        $this->operator->penugasanPeranan()->delete();$this->workspaceRole(Peranan::PenyediaAnggaran);
        $this->postJson($url,$this->payload($bid,$estimate,[],[['butiran_id'=>$source->id,'semakan_butiran'=>$source->semakan]]))->assertOk();$this->assertSame('source.draft_deleted',RekodAudit::orderByDesc('id')->first()->tindakan);
    }
}
