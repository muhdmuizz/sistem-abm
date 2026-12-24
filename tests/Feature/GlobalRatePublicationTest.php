<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Services\RujukanKadarBerkongsi;
use App\Services\RujukanKadarGlobal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GlobalRatePublicationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private AktivitiKewangan $activity;
    private RujukanOs $os;
    private Ptj $ptj;
    private TempatBertugas $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00','Asia/Kuala_Lumpur'));
        $this->ptj = Ptj::create(['kod_ptj'=>'GLOBAL01','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $this->place = TempatBertugas::create(['ptj_id'=>$this->ptj->id,'nama'=>'Pejabat','jenis'=>'sektor']);
        $this->activity = AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $this->admin = User::factory()->create(['is_active'=>true,'ptj_id'=>$this->ptj->id,'google_subject'=>'global-rate-test']);
        $this->admin->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($this->admin->fresh())->withSession(['abm_access_revision'=>$this->admin->fresh()->access_revision,
            'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->os=RujukanOs::create(['kod_objek'=>'29000','butiran_perbelanjaan'=>'MySTEP']);
    }

    private function cycle(int $year, bool $open = true, bool $scheduled = false): array
    {
        $cycle=Kitaran::create(['tahun'=>$year]);
        $fasa=Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>$year,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>$scheduled?'2027-08-01':'2027-06-01','tarikh_tamat'=>$scheduled?'2027-08-31':'2027-07-31',
            'jenis_skop'=>'global','dibuka'=>$open,'pernah_dibuka'=>true,'semakan'=>0]);
        $fasa->skop()->create(['jenis_skop'=>'global']);
        return [$cycle,$fasa];
    }

    private function bid(Kitaran $cycle): array
    {
        $definition=app(RujukanKadarBerkongsi::class)->forCycle('mystep',$cycle->tahun,$cycle->id);
        $bid=Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->activity->id,
            'diaktifkan'=>true,'semakan'=>1,'status'=>StatusBidaan::DalamPenyediaan]);
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->ptj->id,'rujukan_os_id'=>$this->os->id,'diaktifkan'=>true,'semakan'=>1]);
        $source=$definition->source(['kategori1'=>$definition->categories()[0],'tujuan'=>$definition->purposes()[0],
            'kategori2'=>'Setaraf Ijazah Sarjana Muda','tarikh_mula'=>$cycle->tahun.'-01-01',
            'tarikh_tamat'=>$cycle->tahun.'-03-31','bil_unit'=>'1']);
        $row=$estimate->butiran()->forceCreate(['ptj_id'=>$this->ptj->id,'tempat_bertugas_id'=>$this->place->id,'data_sumber'=>$source,'semakan'=>1]);
        return [$bid,$estimate,$row];
    }

    private function input(string $amount='2982.65'): array
    {
        return ['padanan'=>hash('sha256','Setaraf Ijazah Sarjana Muda'),'kadar'=>$amount,'alasan'=>'Ujian rujukan global'];
    }

    private function routeFor(string $action): string
    {
        return route('os-rates.'.$action,['kitaran'=>0,'os'=>$this->os->id]);
    }

    private function rate(Kitaran $cycle): string
    {
        return app(RujukanKadarBerkongsi::class)->rows('mystep',$cycle->id,$cycle->tahun)[$this->input()['padanan']]['amount'];
    }

    public function test_publication_passes_to_all_open_cycles_and_future_not_closed_and_stale_preview_is_rejected(): void
    {
        [$a,$aPhase]=$this->cycle(2028);
        [$b,$bPhase]=$this->cycle(2029);
        [$closed,$closedPhase]=$this->cycle(2026,false);
        [$scheduled]=$this->cycle(2030,true,true);
        [$aBid,$aEst,$aRow]=$this->bid($a);
        [$bBid,$bEst,$bRow]=$this->bid($b);
        [$cBid,$cEst,$cRow]=$this->bid($closed);
        $sourceBytes=$aRow->fresh()->getRawOriginal('data_sumber');
        $preview=$this->post($this->routeFor('preview'),$this->input())->assertOk()
            ->assertSee('2028')->assertSee('2029')->assertSee('2030')->assertSee('Akan Datang');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time()+3600).'"', $preview->getContent());
            file_put_contents($directory.'/global-rate-preview.html', str_replace(['http://localhost', 'http://127.0.0.1:3000'], 'http://127.0.0.1:4173', $html));
        }
        $result=$preview->viewData('result');
        $this->assertCount(3,$result['cycles']);
        $this->assertCount(2,$result['changes']);
        $this->assertSame('2065.80',$result['totals']['delta']);
        $this->assertSame(0, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
        $bEst->increment('semakan');
        $this->post($this->routeFor('publish'),['confirmation'=>$preview->viewData('confirmation')])->assertConflict();
        $this->assertSame(0, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
        $preview=$this->post($this->routeFor('preview'),$this->input())->assertOk();
        $this->post($this->routeFor('publish'),['confirmation'=>$preview->viewData('confirmation')])->assertRedirect();
        $this->assertSame(1, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE,3);
        $this->assertSame('2982.65',$this->rate($a));
        $this->assertSame('2982.65',$this->rate($b));
        $this->assertSame('2982.65',$this->rate($scheduled));
        $this->assertSame('2638.35',$this->rate($closed));
        $this->assertSame('8947.95',app(RujukanKadarBerkongsi::class)->forCycle('mystep',2028,$a->id)->preview($aRow->fresh()->data_sumber));
        $this->assertSame('8947.95',app(RujukanKadarBerkongsi::class)->forCycle('mystep',2029,$b->id)->preview($bRow->fresh()->data_sumber));
        $this->assertSame(1,$cEst->fresh()->semakan);
        $this->assertSame($sourceBytes,$aRow->fresh()->getRawOriginal('data_sumber'));
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'global.rate.published']);
        $this->post(route('cycles.store'),['tahun'=>2031])->assertRedirect();
        $future=Kitaran::where('tahun',2031)->sole();
        $this->assertSame('2982.65',$this->rate($future));
        $raw=app(RujukanKadarBerkongsi::class);
        $this->assertCount(42,$raw->rows('raw',$future->id,$future->tahun));
        $this->assertCount(37,$raw->rows('raw',$closed->id,$closed->tahun));
        $this->assertNotNull(DB::table(RujukanKadarBerkongsi::TABLE)->where('kitaran_id',$future->id)->value('global_rate_id'));

        // Previously closed cycle: open action must show and bind the catch-up impact.
        $url=route('phases.action',[$closed->id,$closedPhase->id,'buka-semula']);
        $form=$this->get($url)->assertOk()->assertSee('Semak Impak Penyelarasan Rujukan Global');
        $catchUp=$form->viewData('catchUp');
        $this->assertSame('1032.90',$catchUp['totals']['delta']);
        $this->assertSame('2638.35',$this->rate($closed));
        $this->assertSame(4, DB::table(RujukanKadarBerkongsi::TABLE)->where('keluarga','mystep')->count());
        $execute=route('phases.execute',[$closed->id,$closedPhase->id,'buka-semula']);
        $this->post($execute,['semakan'=>$closedPhase->semakan,'reason'=>'Buka ujian'])->assertConflict();
        $this->post($execute,['semakan'=>$closedPhase->semakan,'reason'=>'Buka ujian',
            'rujukan_fingerprint'=>$catchUp['fingerprint']])->assertRedirect();
        $this->assertSame('2982.65',$this->rate($closed));
        $this->assertSame(2,$cEst->fresh()->semakan);
        $this->assertSame(1, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
    }

    public function test_downward_global_preview_preserves_exact_signed_impact_without_publication(): void
    {
        [$a]=$this->cycle(2028);
        [$b]=$this->cycle(2029);
        $this->cycle(2030,true,true);
        $this->bid($a);
        $this->bid($b);

        $preview=$this->post($this->routeFor('preview'),$this->input('2500.00'))->assertOk()
            ->assertSee('RM -415.05')->assertSee('RM -830.10')
            ->assertSee('data-negative-amount',false);
        $result=$preview->viewData('result');
        $this->assertCount(3,$result['cycles']);
        $this->assertSame('-830.10',$result['totals']['delta']);
        $this->assertSame('2638.35',$this->rate($a));
        $this->assertSame('2638.35',$this->rate($b));
        $this->assertSame(0, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE,0);
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time()+3600).'"', $preview->getContent());
            file_put_contents($directory.'/global-rate-decrease.html', str_replace(['http://localhost', 'http://127.0.0.1:3000'], 'http://127.0.0.1:4173', $html));
        }
    }

    public function test_global_master_can_publish_without_open_cycle_then_new_cycle_inherits(): void
    {
        $response=$this->post($this->routeFor('preview'),$this->input())->assertOk();
        $this->assertSame([],$response->viewData('result')['cycles']);
        $this->post($this->routeFor('publish'),['confirmation'=>$response->viewData('confirmation')])->assertRedirect();
        $this->assertSame(1, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE,0);
        $this->post(route('cycles.store'),['tahun'=>2028])->assertRedirect();
        $this->assertSame('2982.65',$this->rate(Kitaran::where('tahun',2028)->sole()));
        $this->get(route('os-rates.index',['os'=>$this->os->id]))->assertOk()->assertSee('Rujukan Semasa (Global)')->assertSee('2,982.65');
        $this->get(route('os-rates.index',['os'=>$this->os->id,'kitaran'=>'asal']))->assertOk()->assertSee('2,638.35');
    }

    public function test_migration_bootstraps_actual_mystep_rates_without_republication_or_bid_mutation(): void
    {
        [$cycle]=$this->cycle(2028);
        [$bid,$estimate,$row]=$this->bid($cycle);
        $migration=require database_path('migrations/2026_12_24_080000_global_reference_rates.php');
        $migration->down();
        foreach ([
            'Setaraf Ijazah Sarjana Muda'=>'2982.65',
            'Setaraf Diploma/ Sijil Tinggi Pelajaran Malaysia'=>'2753.15',
            'Setaraf Sijil Pelajaran Malaysia'=>'2523.65',
            'Tiada Sijil Pelajaran Malaysia'=>'2294.15',
        ] as $key=>$amount) {
            DB::table(RujukanKadarBerkongsi::TABLE)->insert(['kitaran_id'=>$cycle->id,'keluarga'=>'mystep','padanan'=>$key,
                'kadar'=>$amount,'diterbitkan_pada'=>now()]);
        }
        $legacy=DB::table(RujukanKadarBerkongsi::TABLE)->orderBy('id')->get()->toArray();
        $before=$row->fresh()->getRawOriginal('data_sumber');
        $migration->up();
        $this->assertSame(4, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
        $this->assertSame(4, DB::table(RujukanKadarBerkongsi::TABLE)->where('keluarga','mystep')->count());
        $this->assertSame('2982.65',$this->rate($cycle));
        $after=DB::table(RujukanKadarBerkongsi::TABLE)->orderBy('id')->get()->map(function ($r) {unset($r->global_rate_id);return $r;})->toArray();
        $this->assertEquals($legacy,$after);
        $this->assertSame($before,$row->fresh()->getRawOriginal('data_sumber'));
        $this->assertSame(1,$estimate->fresh()->semakan);
        $this->assertSame(1,$bid->fresh()->semakan);
        $this->post(route('cycles.store'),['tahun'=>2029])->assertRedirect();
        $this->assertSame('2982.65',$this->rate(Kitaran::where('tahun',2029)->sole()));
    }

    public function test_migration_refuses_conflicting_legacy_cycle_rates_without_picking_one(): void
    {
        [$first]=$this->cycle(2028,false);
        [$second]=$this->cycle(2029,false);
        $migration=require database_path('migrations/2026_12_24_080000_global_reference_rates.php');
        $migration->down();
        foreach ([[$first,'2982.65'],[$second,'2990.00']] as [$c,$amount]) {
            DB::table(RujukanKadarBerkongsi::TABLE)->insert(['kitaran_id'=>$c->id,'keluarga'=>'mystep',
                'padanan'=>'Setaraf Ijazah Sarjana Muda','kadar'=>$amount,'diterbitkan_pada'=>now()]);
        }
        try {
            DB::transaction(fn ()=>$migration->up());
            $this->fail('Conflicting legacy rates must stop migration.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Konflik kadar antara kitaran',$e->getMessage());
        }
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable(RujukanKadarGlobal::TABLE));
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE,2);
    }


    public function test_failed_projection_rolls_back_global_and_all_cycle_publications(): void
    {
        [$first]=$this->cycle(2028);
        [$second]=$this->cycle(2029);
        [$aBid,$aEst]=$this->bid($first);
        [$bBid,$bEst]=$this->bid($second);
        $preview=$this->post($this->routeFor('preview'),$this->input())->assertOk();
        $before=DB::table('rekod_audit')->count();
        DB::unprepared('create function test_global_projection_failure() returns trigger language plpgsql as $$ begin if NEW.kitaran_id = '.$second->id.' then raise exception \'synthetic projection failure\'; end if; return NEW; end $$');
        DB::unprepared('create trigger test_global_projection_failure before insert on '.RujukanKadarBerkongsi::TABLE.' for each row execute function test_global_projection_failure()');
        $this->post($this->routeFor('publish'),['confirmation'=>$preview->viewData('confirmation')])->assertServerError();
        $this->assertSame(0, DB::table(RujukanKadarGlobal::TABLE)->where('keluarga','mystep')->count());
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE,0);
        $this->assertSame($before,DB::table('rekod_audit')->count());
        $this->assertSame(1,$aEst->fresh()->semakan);
        $this->assertSame(1,$bEst->fresh()->semakan);
        $this->assertSame('2638.35',$this->rate($first));
        $this->assertSame('2638.35',$this->rate($second));
    }
}