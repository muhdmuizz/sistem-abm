<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\ButiranAnggaran;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\KodAktiviti;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\AnalisisBidaan;
use App\Services\DefinisiPerhubunganUtiliti;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AnalisisBidaanTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private Ptj $hq;
    private Ptj $foreign;
    private AktivitiKewangan $activity;
    private AktivitiKewangan $otherActivity;
    private Kitaran $cycle;
    private Fasa $phase;
    private RujukanOs $utility;
    private RujukanOs $salary;
    private TempatBertugas $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027,6,1));
        $this->hq=Ptj::create(['kod_ptj'=>'41620101','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $this->foreign=Ptj::create(['kod_ptj'=>'41620201','nama'=>'PPD Luar Skop','kategori'=>'PPD']);
        $this->activity=AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $this->otherActivity=AktivitiKewangan::create(['nama'=>'Pendidikan Awal','singkatan'=>'PA']);
        $code=KodAktiviti::create(['kod_aktiviti'=>'010801','aktiviti_kewangan_id'=>$this->activity->id]);
        $this->cycle=Kitaran::create(['tahun'=>2028]);
        $this->phase=Fasa::forceCreate(['kitaran_id'=>$this->cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal','tarikh_mula'=>'2027-06-01','tarikh_tamat'=>'2027-07-31','jenis_skop'=>'ptj','dibuka'=>true,'pernah_dibuka'=>true]);
        $this->phase->skop()->create(['jenis_skop'=>'ptj','ptj_id'=>$this->hq->id]);
        $this->utility=RujukanOs::create(['kod_objek'=>'23000','butiran_perbelanjaan'=>'Perhubungan dan Utiliti']);
        $this->salary=RujukanOs::create(['kod_objek'=>'11000','butiran_perbelanjaan'=>'Gaji dan Upahan']);
        foreach ([$this->utility,$this->salary] as $os) PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        foreach ([null,$this->utility->id,$this->salary->id] as $id) TetapanAksesPtj::create(['kategori_ptj'=>'JPNT','aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$id,'dibenarkan'=>true]);
        $this->place=TempatBertugas::create(['ptj_id'=>$this->hq->id,'nama'=>'Sektor Ujian','jenis'=>'sektor']);
        $this->admin=$this->actor(Peranan::Superadmin);
    }

    private function actor(Peranan $role,array $scope=[]): User
    {
        $user=User::factory()->create(['is_active'=>true,'ptj_id'=>$this->hq->id,'tempat_bertugas_id'=>$this->place->id,'google_subject'=>'analisis-'.$role->value.'-'.count($scope).'-'.uniqid()]);
        $user->penugasanPeranan()->create(['peranan'=>$role]+$scope);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        return $user;
    }

    private function history(int $year,string $status,array $records,int $errors=0): void
    {
        $uid=uniqid();
        $id=DB::table('import_perbelanjaan_sejarah')->insertGetId(['tahun'=>$year,'nama_fail'=>'sintetik.xlsx','helaian'=>(string)$year,
            'sha256'=>hash('sha256',$uid),'cap_data'=>hash('sha256',$uid.'data'),'status'=>$status,'bil_baris'=>count($records),'bil_bukan_disember'=>0,
            'bil_ralat'=>$errors,'ralat'=>'[]','jumlah_belanja'=>array_reduce($records,fn($sum,$r)=>$sum->plus($r[2]),BigDecimal::zero())->__toString(),
            'diimport_oleh'=>$this->admin->id,'disahkan_oleh'=>$status==='disahkan'?$this->admin->id:null,'catatan_sumber'=>'Sintetik',
            'disahkan_pada'=>$status==='disahkan'?now():null,'created_at'=>now(),'updated_at'=>now()]);
        foreach ($records as $i=>$record) { [$ptj,$code,$amount]=$record; DB::table('butiran_perbelanjaan_sejarah')->insert([
            'import_id'=>$id,'aktiviti_kewangan_id'=>$this->activity->id,'ptj_id'=>$ptj->id,'program_asal'=>'PPN','kod_ptj_asal'=>$ptj->kod_ptj,
            'nama_ptj_asal'=>$ptj->nama,'kod_aktiviti_asal'=>$record[4]??'010801','kod_objek'=>$code,'butiran_asal'=>$record[3]??('Sumber Sintetik '.$code),
            'baris_sumber'=>$i+2,'belanja_bersih'=>$amount]); }
    }

    private function graph(): array
    {
        $bid=Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id,'diaktifkan'=>true,'semakan'=>5,'status'=>StatusBidaan::DalamPenyediaan]);
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->hq->id,'rujukan_os_id'=>$this->utility->id,'diaktifkan'=>true]);
        $source=ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$this->hq->id,'tempat_bertugas_id'=>$this->place->id,
            'data_sumber'=>app(DefinisiPerhubunganUtiliti::class)->source(['kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>'100'])]);
        $sealed=[];
        foreach ([1=>'700.00',2=>'800.00',3=>'900.00'] as $version=>$amount) {
            $snapshot=['bidaan'=>['id'=>$bid->id,'semakan'=>1,'ptj_id'=>$bid->ptj_id,'aktiviti_kewangan_id'=>$bid->aktiviti_kewangan_id,'kitaran_id'=>$bid->kitaran_id],
                'gaji'=>null,'anggaran'=>[['id'=>$estimate->id,'rujukan_os_id'=>$this->utility->id,'kod_os'=>'23000','tajuk_os'=>$this->utility->butiran_perbelanjaan,
                'amaun_gaji'=>null,'butiran'=>[['id'=>$source->id,'tempat_bertugas_id'=>$this->place->id,'program_aktiviti_id'=>null,'semakan'=>0,'data_sumber'=>(array)$source->data_sumber,
                    'hasil'=>[['turutan'=>1,'amaun'=>$amount,'data_output'=>[]]]]]]]];
            $sealed[$version]=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
            $sub=DB::table('penghantaran_bidaan')->insertGetId(['bidaan_id'=>$bid->id,'penghantar_id'=>$this->admin->id,'versi'=>$version,'dihantar_pada'=>now(),'snapshot'=>$sealed[$version]]);
            if ($version<3) DB::table('keputusan_bidaan')->insert(['penghantaran_id'=>$sub,'pelaku_id'=>$this->admin->id,'tindakan'=>'muktamad','berlaku_pada'=>now()]);
        }
        return [$bid,$estimate,$source,$sealed];
    }

    private function url(array $q=[]): string { return route('analysis.index',$q+['kitaran_id'=>$this->cycle->id]); }
    private function responseData($response): array { return $response->viewData('report'); }
    private function capture(string $name,$response): void
    {
        if (getenv('ABM_UI_CAPTURE')!=='1') return;
        $directory=storage_path('app/ui-qa'); if(!is_dir($directory))mkdir($directory,0775,true);
        file_put_contents($directory.'/'.$name.'.html',preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
    }

    public function test_current_final_versions_verified_years_and_expanded_details_reconcile_without_writes(): void
    {
        [$bid,$estimate,$source,$sealed]=$this->graph();
        $this->history(2024,'disahkan',[[$this->hq,'23000','500.00']]);
        $this->history(2025,'diganti',[[$this->hq,'23000','777.00']]);
        $this->history(2025,'disahkan',[[$this->hq,'23000','800.00'],[$this->foreign,'23000','123456.00'],[$this->hq,'11000','0.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','999999.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','600.00'],[$this->hq,'11000','100.00'],[$this->foreign,'23000','123456.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','888888.00']],1);
        $this->history(2028,'disahkan',[[$this->hq,'23000','999999.00']]);
        $response=$this->get($this->url(['fasa_id'=>$this->phase->id,'butiran'=>'23000']))->assertOk()->assertSee('Anggaran Semasa')->assertSee('Jumlah Muktamad')->assertSee('Butiran Perbelanjaan OS23000')->assertSee('Perbandingan Mengikut Objek Sebagai')->assertSee('Belanja 2025')->assertSee('+100.0%')->assertSee('Perhubungan dan Utiliti')->assertDontSee('Sumber perbelanjaan terdahulu dan Butiran Anggaran dipaparkan secara berasingan')->assertDontSee('Fasa menentukan skop PTJ')->assertSee('Belanja 2026')->assertSee('Jumlah Keseluruhan')->assertDontSee('Sementara')->assertDontSee('999,999.00')->assertDontSee('888,888.00')->assertDontSee('data-export-form',false)->assertDontSee('data-export-context',false)->assertDontSee('123,456.00');
        $this->capture('analysis-expanded',$response);
        $report=$this->responseData($response);
        $this->assertSame([2024,2025,2026],$response->viewData('years'));
        $this->assertSame(2026,$response->viewData('compare'));
        $this->assertSame('1200',(string)$report['rows']['23000']['semasa']);
        $this->assertSame('800.00',(string)$report['rows']['23000']['muktamad']);
        $this->assertSame('100.00',(string)$report['rows']['23000']['percent']);
        $this->assertSame('600.00',(string)$report['rows']['23000']['difference']);
        $this->assertSame('0.00',(string)$report['rows']['11000']['history'][2025]);
        $this->assertNull($report['rows']['11000']['percent']);
        $this->assertSame('1200',(string)$report['current']);
        $this->assertSame('800.00',(string)$report['final']);
        $this->assertSame('1200',(string)array_sum(array_map(fn($v)=>(string)$v,$report['rows']['23000']['details']['semasa'])));
        $final=$this->get($this->url(['ptj_id'=>$this->hq->id,'os'=>'23000','paparan'=>'muktamad','banding'=>2024]))->assertOk();
        $final->assertSee('+60.0%')->assertSee('Belanja 2024 (Tahun Perbandingan)',false);
        $this->capture('analysis-final',$final);
        $this->assertSame('60.00',(string)$this->responseData($final)['rows']['23000']['percent']);
        $this->assertSame('700.00',(string)$report['total']['history'][2026]);
        $this->assertSame('1200',(string)$report['total']['selected']);
        $this->assertSame('500.00',(string)$report['total']['difference']);
        $this->assertSame('71.43',(string)$report['total']['percent']); // displayed amounts, even with differing coverage
        $comparison=$this->get($this->url(['fasa_id'=>$this->phase->id,'os'=>'23000','banding'=>2026,'butiran'=>'23000']))
            ->assertOk()->assertSee('Belanja 2026 (Tahun Perbandingan)',false)->assertSee('+100.0%');
        $this->assertSame('600.00',(string)$this->responseData($comparison)['total']['history'][2026]);
        $this->assertSame('100.00',(string)$this->responseData($comparison)['total']['percent']);
        $this->assertSame('600.00',(string)$this->responseData($comparison)['total']['difference']);
        $this->assertSame('600.00',(string)$this->responseData($comparison)['rows']['23000']['details'][2026]['010801 - Sumber Sintetik 23000']);
        $this->capture('analysis-2026',$comparison);
        $this->assertDatabaseHas('import_perbelanjaan_sejarah',['tahun'=>2026,'status'=>'draf','bil_ralat'=>0,'jumlah_belanja'=>'124156.00']);
        $this->assertSame($sealed,DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->orderBy('versi')->pluck('snapshot','versi')->all());
        $this->assertDatabaseCount('hasil_pengiraan',0);
    }

    public function test_scope_applies_to_filters_current_and_history_and_workplace_grants_cannot_expand(): void
    {
        $this->graph();
        $this->history(2025,'disahkan',[[$this->hq,'23000','800.00'],[$this->foreign,'23000','123456.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','900.00'],[$this->foreign,'23000','234567.00']]);
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $result=$this->get($this->url())->assertOk()->assertDontSee('PPD Luar Skop')->assertDontSee('123,456.00')->assertDontSee('234,567.00');
        $this->assertSame('900.00',(string)$this->responseData($result)['total']['history'][2026]);
        $this->assertSame('1200',(string)$this->responseData($result)['current']);
        $this->get($this->url(['ptj_id'=>$this->foreign->id]))->assertForbidden();
        $this->get($this->url(['aktiviti_kewangan_id'=>$this->otherActivity->id]))->assertForbidden();
        $this->get($this->url(['os'=>'42000']))->assertForbidden();
        $this->actor(Peranan::PenyediaAnggaran,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id]);
        $this->get($this->url())->assertForbidden();
        // Existing scoped computations remain isolated even when module entry is denied.
        $this->assertSame([], app(\App\Services\SkopAnalisis::class)->pairs(auth()->user(), null));
        $this->get($this->url(['ptj_id'=>$this->hq->id]))->assertForbidden();
        $this->actor(Peranan::PenyeliaBidaan,['aktiviti_kewangan_id'=>$this->activity->id]);
        $review=$this->get($this->url(['ptj_id'=>$this->hq->id]))->assertOk();
        $this->assertSame('900.00',(string)$this->responseData($review)['current']);
        $this->assertSame('800.00',(string)$this->responseData($review)['final']);
        $this->get($this->url(['aktiviti_kewangan_id'=>$this->otherActivity->id]))->assertForbidden();
        $this->actor(Peranan::PemantauBidaan,['ptj_id'=>$this->hq->id]);
        $this->get($this->url(['ptj_id'=>$this->foreign->id]))->assertForbidden();
        $this->get($this->url())->assertOk()->assertDontSee('123,456.00');
    }

    public function test_mixed_role_report_scope_cannot_inherit_monitoring_or_preparation_only_grants(): void
    {
        $this->graph();
        $actor=$this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $actor->penugasanPeranan()->create(['peranan'=>Peranan::PemantauBidaan,'ptj_id'=>$this->foreign->id]);
        foreach([null,$this->utility->id] as $osId) TetapanAksesPtj::updateOrCreate(['ptj_id'=>$this->foreign->id,'aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$osId],['dibenarkan'=>true]);
        $this->withSession(['abm_access_revision'=>$actor->fresh()->access_revision]);
        $this->get($this->url(['ptj_id'=>$this->foreign->id]))->assertOk();
        $this->get(route('reports.index',['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->foreign->id]))->assertForbidden();
        $this->postJson(route('reports.pdf'),['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->foreign->id])->assertForbidden();
        $this->get(route('reports.index',['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->hq->id]))->assertOk();
        $this->assertArrayNotHasKey($this->activity->id.':'.$this->foreign->id,app(\App\Services\SkopAnalisis::class)->pairs($actor,null,'laporan'));
    }

    public function test_signed_display_selected_history_details_and_negative_amounts(): void
    {
        $this->graph();
        $this->history(2024,'disahkan',[[$this->hq,'23000','-100.00']]);
        $this->history(2025,'disahkan',[[$this->hq,'23000','2000.00'],[$this->hq,'11000','0.00']]);
        $response=$this->get($this->url(['butiran'=>'23000']))->assertOk()
            ->assertSee('-100.00')->assertSee('-40.0%')->assertSee('Belanja 2025 (Tahun Perbandingan)',false)
            ->assertSee('010801 - Sumber Sintetik 23000')->assertSee('Tiada nilai atau tidak berkenaan. Beza (%) tidak dapat dikira jika belanja asas sifar atau tiada.')->assertSee('* Anggaran belum lengkap.');
        $this->capture('analysis-negative',$response);
        $this->assertSame('-40.00',(string)$this->responseData($response)['rows']['23000']['percent']);
        $this->assertSame('+8.3%',AnalisisBidaan::percentage(BigDecimal::of('8.33')));
        $this->assertSame('-5.3%',AnalisisBidaan::percentage(BigDecimal::of('-5.33')));
        $this->assertSame('0.0%',AnalisisBidaan::percentage(BigDecimal::zero()));
        $this->assertSame('—',AnalisisBidaan::percentage(null));
    }

    public function test_no_verified_year_retains_two_cards_and_current_details(): void
    {
        $this->graph();
        $this->history(2025,'draf',[[$this->hq,'23000','800.00']]);
        $response=$this->get($this->url(['butiran'=>'23000']))->assertOk()
            ->assertSee('Tiada tahun perbelanjaan terdahulu yang disahkan')->assertSee('data-analysis-detail-kind="abm"',false)
            ->assertDontSee('Belanja 2025')->assertDontSee('800.00%');
        $this->assertSame([], $response->viewData('years'));
        $this->capture('analysis-no-history',$response);
    }

    public function test_differing_coverage_uses_displayed_amounts_without_fabricating_missing_values(): void
    {
        [$bid,$estimate,$source]=$this->graph();
        $this->history(2025,'disahkan',[[$this->foreign,'23000','20.00'],[$this->hq,'11000','0.00']]);
        $report=$this->responseData($this->get($this->url())->assertOk());
        $this->assertSame('5900.00',(string)$report['rows']['23000']['percent']);
        $this->assertSame('1180.00',(string)$report['rows']['23000']['difference']);
        $this->assertNull($report['rows']['11000']['selected']);
        $this->assertSame('0.00',(string)$report['rows']['11000']['history'][2025]);
        $this->assertSame('12,345,678,901,234,567.89',AnalisisBidaan::money(BigDecimal::of('12345678901234567.89')));
        $this->assertSame('-1,234.50',AnalisisBidaan::money(BigDecimal::of('-1234.5')));
        $this->assertSame('—',AnalisisBidaan::money(null));
    }

    public function test_current_2026_draft_is_read_only_and_confirmed_version_takes_precedence_after_year_end(): void
    {
        $this->travelTo(now()->setDate(2026,12,24));
        // Model a fresh sign-in at the simulated historical date.
        $this->withSession(['abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->graph();
        $this->history(2025,'draf',[[$this->hq,'23000','888.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','450.00']]);
        $response=$this->get($this->url(['os'=>'23000']))->assertOk()->assertSee('Belanja 2026')->assertDontSee('Belanja 2025');
        $this->assertSame([2026],$response->viewData('years'));
        $this->assertSame('450.00',(string)$this->responseData($response)['total']['history'][2026]);
        $this->assertDatabaseHas('import_perbelanjaan_sejarah',['tahun'=>2026,'status'=>'draf','disahkan_pada'=>null]);
        $this->travelTo(now()->setDate(2027,6,1));
        $this->withSession(['abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->history(2026,'disahkan',[[$this->hq,'23000','500.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','987.00']]);
        $response=$this->get($this->url(['os'=>'23000']))->assertOk()->assertDontSee('987.00');
        $this->assertSame('500.00',(string)$this->responseData($response)['total']['history'][2026]);
        $this->assertSame([2026],$response->viewData('years'));
    }

    public function test_expand_all_preserves_authorized_scope_and_aligns_all_perspectives(): void
    {
        $this->graph();
        $this->history(2024,'disahkan',[[$this->hq,'23000','500.00'],[$this->hq,'11000','100.00']]);
        $this->history(2025,'disahkan',[[$this->hq,'23000','800.00'],[$this->hq,'11000','300.00'],[$this->foreign,'23000','123456.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','600.00'],[$this->hq,'11000','400.00']]);
        $response=$this->get($this->url(['fasa_id'=>$this->phase->id,'butiran'=>'semua','banding'=>2026]))->assertOk()
            ->assertSee('Kembangkan Semua')->assertSee('Tutup Semua')->assertSee('Butiran Perbelanjaan OS11000')->assertSee('Butiran Perbelanjaan OS23000')->assertDontSee('123,456.00');
        $this->assertSame(['11000','23000'],$response->viewData('expanded'));
        $row=$this->responseData($response)['rows']['23000'];
        foreach ([2024=>'500.00',2025=>'800.00',2026=>'600.00'] as $year=>$amount) {
            $this->assertSame($amount,(string)$row['details'][$year]['010801 - Sumber Sintetik 23000']);
            $this->assertSame($amount,(string)$row['history'][$year]);
        }
        $this->assertSame('1200',(string)array_sum(array_map(fn($v)=>(string)$v,$row['details']['semasa'])));
        $this->assertSame('20.00',(string)$this->responseData($response)['total']['percent']);
        $this->capture('analysis-all',$response);
        $collapsed=$this->get($this->url(['fasa_id'=>$this->phase->id,'banding'=>2026]))->assertOk();
        $this->capture('analysis-all-collapsed',$collapsed);
        $final=$this->get($this->url(['fasa_id'=>$this->phase->id,'butiran'=>'11000,23000','paparan'=>'muktamad','banding'=>2025]))->assertOk()
            ->assertSee('Butiran Perbelanjaan OS11000')->assertSee('Butiran Perbelanjaan OS23000')->assertDontSee('123,456.00');
        $this->assertSame('800.00',(string)$this->responseData($final)['rows']['23000']['muktamad']);
        $this->capture('analysis-all-final',$final);
        $mixed=$this->get($this->url(['butiran'=>'11000']))->assertOk()
            ->assertSee('Butiran Perbelanjaan OS11000')->assertSee('data-analysis-detail="23000" hidden',false);
        $this->assertSame(['11000'],$mixed->viewData('expanded'));
        $closed=$this->get($this->url())->assertOk()
            ->assertSee('data-analysis-detail="11000" hidden',false)->assertSee('data-analysis-detail="23000" hidden',false);
        $this->assertSame([],$closed->viewData('expanded'));
        $this->assertSame('1200',(string)$this->responseData($closed)['rows']['23000']['selected']);
        $this->assertNotEmpty($this->responseData($closed)['rows']['23000']['detailRows']);
        $this->get($this->url(['butiran'=>'11000,42000']))->assertForbidden();
        $this->get($this->url(['os'=>'23000','butiran'=>'11000,23000']))->assertForbidden();
        $this->get($this->url(['os'=>'23000','butiran'=>'semua']))->assertOk()->assertDontSee('Butiran Perbelanjaan OS11000');
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->get($this->url(['butiran'=>'semua']))->assertOk()->assertDontSee('123,456.00');
    }

    public function test_long_os22000_descriptions_remain_complete_in_both_expansion_states(): void
    {
        $this->graph();
        $os=RujukanOs::create(['kod_objek'=>'22000','butiran_perbelanjaan'=>'Tuntutan Perbelanjaan Pertukaran / Penempatan Baharu / Penempatan Semula']);
        $code=KodAktiviti::where('kod_aktiviti','010801')->firstOrFail();
        PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        TetapanAksesPtj::create(['kategori_ptj'=>'JPNT','aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'dibenarkan'=>true]);
        $long='Tuntutan Perbelanjaan Pertukaran/ Penempatan Baharu/ Penempatan Semula / Pertukaran/ Penempatan / Bujang / Tambang Pengangkutan Barang';
        foreach([2024,2025,2026] as $year) {
            $this->history($year,$year===2026?'draf':'disahkan',[[$this->hq,'22000','1234567890.12',$long],[$this->hq,'23000','500.00']]);
        }
        $collapsed=$this->get($this->url(['banding'=>2025]))->assertOk()->assertSee($long)->assertSee('data-analysis-detail="22000" hidden',false);
        $this->capture('analysis-long-labels',$collapsed);
        $expanded=$this->get($this->url(['banding'=>2025,'butiran'=>'22000']))->assertOk()->assertSee($long)->assertSee('Butiran Perbelanjaan OS22000');
        $this->assertEquals($this->responseData($collapsed)['total'],$this->responseData($expanded)['total']);
        $this->assertSame('1234567890.12',(string)$this->responseData($expanded)['rows']['22000']['history'][2025]);
    }

    public function test_working_percentage_uses_displayed_amounts_even_when_estimates_are_incomplete(): void
    {
        [$bid,$estimate]=$this->graph();
        ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$this->hq->id,'tempat_bertugas_id'=>$this->place->id,
            'data_sumber'=>app(DefinisiPerhubunganUtiliti::class)->source(['kategori1'=>'Pukal','kategori2'=>'Elektrik'])]);
        Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->hq->id,'rujukan_os_id'=>$this->salary->id,'diaktifkan'=>true]);
        $this->history(2025,'disahkan',[[$this->hq,'23000','800.00'],[$this->hq,'11000','200.00']]);
        $response=$this->get($this->url())->assertOk()->assertSee('Anggaran belum lengkap')->assertSee('+20.0%');
        $report=$this->responseData($response);
        $this->assertGreaterThan(0,$report['incomplete']);
        $this->assertTrue($report['rows']['23000']['partial']);
        $this->assertSame('50.00',(string)$report['rows']['23000']['percent']);
        $this->assertNull($report['rows']['11000']['selected']);
        $this->assertNull($report['rows']['11000']['percent']);
        $this->assertSame('1200',(string)$report['total']['selected']);
        $this->assertSame('1000.00',(string)$report['total']['history'][2025]);
        $this->assertSame('20.00',(string)$report['total']['percent']);
    }

    public function test_new_bid_with_zero_or_missing_history_still_shows_amount_but_not_percentage(): void
    {
        $this->graph();
        $this->history(2024,'disahkan',[[$this->hq,'11000','10.00']]);
        $this->history(2025,'disahkan',[[$this->hq,'23000','0.00']]);
        $zero=$this->responseData($this->get($this->url(['os'=>'23000','banding'=>2025]))->assertOk())['rows']['23000'];
        $this->assertSame('1200',(string)$zero['selected']);
        $this->assertSame('0.00',(string)$zero['history'][2025]);
        $this->assertSame('1200.00',(string)$zero['difference']);
        $this->assertSame('+1,200.00',AnalisisBidaan::differenceMoney($zero['difference']));
        $this->assertNull($zero['percent']);
        $missing=$this->responseData($this->get($this->url(['os'=>'23000','banding'=>2024]))->assertOk())['rows']['23000'];
        $this->assertSame('1200',(string)$missing['selected']);
        $this->assertNull($missing['history'][2024]);
        $this->assertNull($missing['difference']);
        $this->assertNull($missing['percent']);
        $this->assertSame('—',AnalisisBidaan::differenceMoney(null));
        $this->assertSame('-800.00',AnalisisBidaan::differenceMoney(BigDecimal::of('-800.00')));
        $this->assertSame('0.00',AnalisisBidaan::differenceMoney(BigDecimal::zero()));
    }

    public function test_unique_overtime_mapping_joins_exact_history_and_preserves_ambiguous_codes(): void
    {
        [$bid]=$this->graph();
        $os=RujukanOs::create(['kod_objek'=>'14000','butiran_perbelanjaan'=>'Bayaran Lebih Masa']);
        $code=KodAktiviti::where('kod_aktiviti','010801')->firstOrFail();
        PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>'Bayaran Lebih Masa','status_sumber'=>'Aktif']);
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->hq->id,'rujukan_os_id'=>$os->id,'diaktifkan'=>true]);
        $def=new \App\Services\DefinisiLebihMasa(2028);
        $source=$def->source(['tujuan'=>\App\Services\DefinisiLebihMasa::PURPOSES[0],'nama'=>'PEGAWAI SINTETIK','jawatan'=>'JURUTERA','gred'=>'J9','jam'=>'3','kekerapan'=>'2','bil_bulan'=>'12']);
        ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$this->hq->id,'tempat_bertugas_id'=>$this->place->id,'data_sumber'=>$source]);
        $this->history(2025,'disahkan',[[$this->hq,'14000','2000.00','Bayaran Lebih Masa'],[$this->foreign,'14000','100.00','Nama Sumber Berbeza']]);
        $this->history(2026,'draf',[[$this->hq,'14000','2100.00','Bayaran Lebih Masa']]);
        $response=$this->get($this->url(['os'=>'14000','butiran'=>'semua','banding'=>2025]))->assertOk()->assertSee('010801 - Bayaran Lebih Masa')->assertDontSee('PEGAWAI SINTETIK');
        $row=$this->responseData($response)['rows']['14000'];
        $this->assertSame('2304.92',(string)$row['selected']);
        $detail=collect($row['detailRows'])->firstWhere('kind','matched');
        $this->assertSame('010801 - Bayaran Lebih Masa',$detail['label']);
        $this->assertSame('2000.00',(string)$detail['history'][2025]);
        $this->assertSame('2100.00',(string)$detail['history'][2026]);
        $this->assertSame('2304.92',(string)$detail['selected']);
        $this->assertSame('304.92',(string)$detail['difference']);
        $this->assertSame('15.25',(string)$detail['percent']);
        $this->assertCount(2,$row['detailRows']);
        $this->capture('analysis-verified-mapping',$response);
        // A second possible Kod Aktiviti must not be assigned from amount or description.
        $other=KodAktiviti::create(['kod_aktiviti'=>'010809','aktiviti_kewangan_id'=>$this->activity->id]);
        PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$other->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>'Bayaran Lebih Masa','status_sumber'=>'Aktif']);
        $response=$this->get($this->url(['os'=>'14000','butiran'=>'semua']))->assertOk();
        $row=$this->responseData($response)['rows']['14000'];
        $this->assertSame('2304.92',(string)$row['selected']);
        $this->assertNull(collect($row['detailRows'])->firstWhere('kind','matched'));
        $unmatched=collect($row['detailRows'])->firstWhere('kind','abm');
        $this->assertSame('Pengurusan Pentadbiran Negeri - Bayaran Lebih Masa',$unmatched['label']);
        $this->assertSame('2304.92',(string)$unmatched['selected']);
        $this->assertNull($unmatched['difference']);
    }

    public function test_sealed_mapping_is_not_reconstructed_from_changed_live_references(): void
    {
        [$bid,$estimate,$source,$sealed]=$this->graph();
        $resolver=app(\App\Services\PemetaanAnalisisBidaan::class);
        $legacy=json_decode(Crypt::decryptString($sealed[2]),true,flags:JSON_THROW_ON_ERROR);
        $this->assertNull($resolver->sealed($bid,$legacy,$legacy['anggaran'][0]));
        $metadata=$resolver->freeze($bid,$legacy);
        $this->assertSame('010801',$metadata['rows'][(string)$estimate->id]['mapping']['code']);
        $frozen=$legacy+['analisis'=>$metadata];
        $second=KodAktiviti::create(['kod_aktiviti'=>'010809','aktiviti_kewangan_id'=>$this->activity->id]);
        PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$this->utility->id,'kod_aktiviti_id'=>$second->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>$this->utility->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        $current=app(\App\Services\PemetaanAnalisisBidaan::class);
        $this->assertNull($current->current($bid,$estimate->rujukan_os_id));
        $this->assertSame('010801',$current->sealed($bid,$frozen,$legacy['anggaran'][0])['code']);
        $this->assertNull($current->sealed($bid,$legacy,$legacy['anggaran'][0]));
        $response=$this->get($this->url(['os'=>'23000','butiran'=>'semua','paparan'=>'muktamad']))->assertOk();
        $detail=collect($this->responseData($response)['rows']['23000']['detailRows'])->firstWhere('kind','abm');
        $this->assertStringStartsWith('Pengurusan Pentadbiran Negeri - ',$detail['label']);
        $this->assertSame('800.00',(string)$detail['selected']);
        $this->assertSame($sealed,DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->orderBy('versi')->pluck('snapshot','versi')->all());
        // A distinct synthetic sealed version demonstrates the final reporting
        // path trusts frozen identity, not the now ambiguous live mapping.
        $newCipher=Crypt::encryptString(json_encode($frozen,JSON_THROW_ON_ERROR));
        $sub=DB::table('penghantaran_bidaan')->insertGetId(['bidaan_id'=>$bid->id,'penghantar_id'=>$this->admin->id,'versi'=>4,'dihantar_pada'=>now(),'snapshot'=>$newCipher]);
        DB::table('keputusan_bidaan')->insert(['penghantaran_id'=>$sub,'pelaku_id'=>$this->admin->id,'tindakan'=>'muktamad','berlaku_pada'=>now()]);
        $response=$this->get($this->url(['os'=>'23000','butiran'=>'semua','paparan'=>'muktamad']))->assertOk();
        $detail=collect($this->responseData($response)['rows']['23000']['detailRows'])->firstWhere('kind','abm');
        $this->assertStringStartsWith('010801 - ',$detail['label']);
        $this->assertSame('800.00',(string)$detail['selected']);
        $this->assertSame($sealed+[4=>$newCipher],DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->orderBy('versi')->pluck('snapshot','versi')->all());
    }

    public function test_collapsed_preloads_only_authorized_selected_perspective_and_notes(): void
    {
        $this->graph();
        $this->history(2025,'disahkan',[[$this->hq,'23000','800.00'],[$this->foreign,'23000','123456.00']]);
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $closed=$this->get($this->url())->assertOk()
            ->assertSee('data-analysis-detail="23000" hidden',false)
            ->assertSee('Tiada nilai atau tidak berkenaan. Beza (%) tidak dapat dikira jika belanja asas sifar atau tiada.')
            ->assertSee('* Anggaran belum lengkap.')->assertDontSee('123,456.00');
        $open=$this->get($this->url(['butiran'=>'semua']))->assertOk()->assertDontSee('123,456.00');
        $closedRow=$this->responseData($closed)['rows']['23000'];
        $openRow=$this->responseData($open)['rows']['23000'];
        $this->assertEquals($closedRow['detailRows'],$openRow['detailRows']);
        $this->assertSame('1200',(string)$closedRow['selected']);
        $this->assertArrayNotHasKey('muktamad',$closedRow['details']);
        $final=$this->responseData($this->get($this->url(['paparan'=>'muktamad']))->assertOk())['rows']['23000'];
        $this->assertArrayNotHasKey('semasa',$final['details']);
        $this->assertSame('800.00',(string)$final['selected']);
        $this->get($this->url(['butiran'=>'42000']))->assertForbidden();
    }

    public function test_report_comparison_preference_is_account_scoped_shared_and_only_explicitly_saved(): void
    {
        $this->graph();
        $this->history(2025,'disahkan',[[$this->hq,'23000','800.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','600.00']]);
        $reportUrl=route('reports.index',['kitaran_id'=>$this->cycle->id]);
        $this->get($this->url())->assertOk()->assertViewHas('compare',2026);
        $page=$this->get($reportUrl)->assertOk()->assertViewHas('compare',2026)->assertSee('Jana Laporan')->assertSee('Rumusan OS');
        $this->capture('jana-analisis',$page);
        $this->get($this->url(['banding'=>2025]))->assertOk()->assertViewHas('compare',2025);
        $this->assertNull($this->admin->fresh()->tahun_perbandingan);
        $this->app->instance('env','local');
        try {
            $this->withSession(['_token'=>'preference-csrf'])->post('/tahun-perbandingan',['kitaran_id'=>$this->cycle->id,'banding'=>2025],['Sec-Fetch-Site'=>'cross-site'])->assertStatus(419);
            $this->withSession(['_token'=>'preference-csrf'])->post('/jana-laporan/pdf',['jenis'=>'analisis','kitaran_id'=>$this->cycle->id],['Sec-Fetch-Site'=>'cross-site'])->assertStatus(419);
        } finally { $this->app->instance('env','testing'); }
        $this->assertNull($this->admin->fresh()->tahun_perbandingan);
        $this->postJson(route('comparison.preference'),['kitaran_id'=>$this->cycle->id,'banding'=>2025])->assertNoContent();
        $this->actingAs($this->admin->fresh());
        $this->get($this->url())->assertOk()->assertViewHas('compare',2025);
        $this->get($reportUrl)->assertOk()->assertViewHas('compare',2025);
        $this->postJson(route('comparison.preference'),['kitaran_id'=>$this->cycle->id,'banding'=>2028])->assertUnprocessable();
        $this->assertSame(2025,$this->admin->fresh()->tahun_perbandingan);
        $other=$this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->get($reportUrl)->assertOk()->assertViewHas('compare',2026);
        $this->assertNull($other->fresh()->tahun_perbandingan);
        DB::table('users')->where('id',$other->id)->update(['tahun_perbandingan'=>2024]);
        $this->actingAs($other->fresh());
        $this->get($this->url())->assertOk()->assertViewHas('compare',2026);
        $this->assertSame(2025,$this->admin->fresh()->tahun_perbandingan);
    }

    public function test_pdf_analysis_download_reuses_scoped_projection_and_escapes_text(): void
    {
        $this->graph();
        $this->history(2025,'disahkan',[[$this->hq,'23000','800.00'],[$this->foreign,'23000','999999.00']]);
        $this->history(2026,'draf',[[$this->hq,'23000','600.00']]);
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $response=$this->get($this->url(['os'=>'23000','butiran'=>'semua','aktiviti_kewangan_id'=>$this->activity->id,'ptj_id'=>$this->hq->id]))->assertOk();
        $html=view('abm.pdf.analisis',$response->original->getData())->render();
        $this->assertStringContainsString('<strong>Aktiviti Kewangan:</strong> Pengurusan Pentadbiran Negeri',$html);
        $this->assertStringContainsString('<strong>PTJ:</strong> JPNT Ujian',$html);
        $this->assertStringNotContainsString('PPD Luar Skop',$html);
        $this->assertStringContainsString('Tahun Perbandingan: 2026',$html);
        $this->assertStringContainsString('+100.0%',$html);
        $this->assertStringContainsString('Butiran Perbelanjaan OS23000',$html);
        $this->assertStringNotContainsString('999,999.00',$html);
        $input=['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'os'=>'23000','butiran'=>'semua'];
        $pdf=$this->post(route('reports.pdf'),$input)->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertStringStartsWith('%PDF-',$pdf->getContent());
        $this->assertStringContainsString('no-store',$pdf->headers->get('Cache-Control'));
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'export.pdf_generated']);
        if(getenv('ABM_UI_CAPTURE')==='1')file_put_contents(storage_path('app/ui-qa/jana-analisis.pdf'),$pdf->getContent());
        $this->postJson(route('reports.pdf'),$input+['ptj_id'=>$this->foreign->id])->assertForbidden();
        $this->get(route('reports.index',['jenis'=>'analisis','ptj_id'=>$this->foreign->id]))->assertForbidden();
        $this->assertDatabaseCount('hasil_pengiraan',0);
    }

}
