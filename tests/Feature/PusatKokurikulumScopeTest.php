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
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\AksesPeruntukan;
use App\Services\BacaPerbelanjaanSejarah;
use App\Services\ImportPerbelanjaanSejarah;
use App\Services\RuangBidaPeruntukan;
use App\Services\RuangProgramAktiviti;
use App\Services\RujukanPusatKokurikulum;
use App\Services\SkopAnalisis;
use App\Services\SkopEkstrak;
use App\Services\SkopPeranan;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\OsReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

final class PusatKokurikulumScopeTest extends TestCase
{
    use RefreshDatabase;

    private AktivitiKewangan $scope;
    private Ptj $ptj;
    private Ptj $ppd;
    private TempatBertugas $place;
    private TempatBertugas $otherPlace;
    private Kitaran $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027,6,1));
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class]);
        $this->scope = AktivitiKewangan::whereNotNull('aktiviti_induk_id')->sole();
        $this->ptj = Ptj::findOrFail($this->scope->ptj_terhad_id);
        $this->ppd = Ptj::where('kategori','PPD')->firstOrFail();
        $this->place = TempatBertugas::findOrFail($this->scope->tempat_bertugas_terhad_id);
        $this->otherPlace = TempatBertugas::where('ptj_id',$this->ptj->id)->whereKeyNot($this->place->id)->firstOrFail();
        $this->cycle = Kitaran::create(['tahun'=>2028]);
        $phase = Fasa::forceCreate(['kitaran_id'=>$this->cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>'2027-06-01','tarikh_tamat'=>'2027-07-31','jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
        $phase->skop()->create(['jenis_skop'=>'global']);
    }

    private function actor(TempatBertugas $place, array $roles): User
    {
        $user = User::factory()->create(['is_active'=>true,'ptj_id'=>$place->ptj_id,
            'tempat_bertugas_id'=>$place->id,'google_subject'=>'pk-synthetic-'.uniqid()]);
        foreach ($roles as $role) $user->penugasanPeranan()->create($role);
        $this->actingAs($user->fresh())->withSession(['abm_authenticated_at'=>now()->timestamp,
            'abm_last_activity'=>now()->timestamp,'abm_access_revision'=>$user->fresh()->access_revision]);
        return $user;
    }

    private function bid(): Bidaan
    {
        return Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->ptj->id,
            'aktiviti_kewangan_id'=>$this->scope->id,'diaktifkan'=>true,'status'=>StatusBidaan::DalamPenyediaan]);
    }

    public function test_bootstrap_is_separate_idempotent_and_only_owner_has_eight_existing_os(): void
    {
        $this->assertSame('010802',KodAktiviti::where('aktiviti_kewangan_id',$this->scope->id)->sole()->kod_aktiviti);
        $this->assertSame('Pusat Kokurikulum Negeri',$this->place->nama_kanonik);
        $this->assertDatabaseCount('penugasan_peranan',0);
        $this->assertDatabaseCount('bidaan',0);
        $ids = \App\Models\PemetaanOs::where('aktiviti_kewangan_id',$this->scope->id)->pluck('rujukan_os_id');
        $this->assertSame(RujukanPusatKokurikulum::OBJECTS,RujukanOs::whereIn('id',$ids)->orderBy('kod_objek')->pluck('kod_objek')->all());
        $access = app(AksesPeruntukan::class);
        $this->assertTrue($access->bolehAksesAktiviti($this->ptj->id,$this->scope->id));
        $this->assertFalse($access->bolehAksesAktiviti($this->ppd->id,$this->scope->id));
        foreach ($ids as $id) {
            $this->assertTrue($access->bolehAksesOs($this->ptj->id,$this->scope->id,$id));
            $this->assertFalse($access->bolehAksesOs($this->ppd->id,$this->scope->id,$id));
        }
        TetapanAksesPtj::where('ptj_id',$this->ptj->id)->where('aktiviti_kewangan_id',$this->scope->id)
            ->where('rujukan_os_id',$ids->first())->update(['dibenarkan'=>false]);
        RujukanPusatKokurikulum::ensure();
        $this->assertFalse($access->bolehAksesOs($this->ptj->id,$this->scope->id,$ids->first()));
        $this->assertSame(8,\App\Models\PemetaanOs::where('aktiviti_kewangan_id',$this->scope->id)->count());
        $this->assertSame(5,AktivitiKewangan::whereNull('aktiviti_induk_id')->count());
    }

    public function test_ordinary_ppn_and_global_monitor_cannot_see_restricted_bid_analysis_or_export(): void
    {
        $bid=$this->bid();
        $parentBid=Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->ptj->id,
            'aktiviti_kewangan_id'=>$this->scope->aktiviti_induk_id,'diaktifkan'=>true]);
        TetapanAksesPtj::firstOrCreate(['ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->scope->aktiviti_induk_id,
            'rujukan_os_id'=>null],['dibenarkan'=>true]);
        $ordinary=$this->actor($this->otherPlace,[
            ['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->scope->aktiviti_induk_id],
            ['peranan'=>Peranan::PenyeliaBidaan,'aktiviti_kewangan_id'=>$this->scope->aktiviti_induk_id],
            ['peranan'=>Peranan::PemantauBidaan],
        ]);
        $this->get(route('bids.show',$parentBid->id))->assertOk();
        $this->assertFalse(app(RuangBidaPeruntukan::class)->canView($ordinary,$this->ptj->id,$this->scope->id));
        $this->get(route('bids.show',$bid->id))->assertForbidden();
        $this->get(route('reviews.show',$bid->id))->assertForbidden();
        $this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id,'aktiviti_kewangan_id'=>$this->scope->id]))->assertForbidden();
        $this->assertArrayNotHasKey($bid->id,app(SkopEkstrak::class)->candidates($ordinary,$this->cycle,'semasa'));
        $this->post(route('exports.download'),['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'bidaan','bidaan_ids'=>[$bid->id]])->assertForbidden();
        // Even a misconfigured explicit preparer at the wrong workplace is denied.
        $ordinary->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->scope->id]);
        $this->assertFalse(app(SkopPeranan::class)->meliputi($ordinary->id,Peranan::PenyediaBidaan,$this->ptj->id,$this->scope->id));
    }

    public function test_explicit_preparers_activate_independent_bid_and_see_only_own_workplace_and_eight_os(): void
    {
        $actor=$this->actor($this->place,[
            ['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->scope->id],
            ['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->scope->id,
                'tempat_bertugas_id'=>$this->place->id],
        ]);
        $parent=Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->scope->aktiviti_induk_id]);
        $this->post(route('bids.activate',[$this->cycle->id,$this->ptj->id,$this->scope->id]),['semakan'=>0])->assertRedirect();
        $bid=Bidaan::where('aktiviti_kewangan_id',$this->scope->id)->sole();
        $this->assertTrue($bid->diaktifkan);
        $this->assertNotSame($parent->id,$bid->id);
        $this->assertFalse($parent->fresh()->diaktifkan);
        $workspace=app(RuangBidaPeruntukan::class);
        $this->assertSame(RujukanPusatKokurikulum::OBJECTS,$workspace->catalogue($actor,$bid)->pluck('kod_objek')->all());
        foreach ($workspace->catalogue($actor,$bid)->whereNotIn('kod_objek',['11000','12000','13000']) as $os) {
            $this->assertNotNull(app(\App\Services\KatalogDefinisiAnggaran::class)->untuk($os,$bid),$os->kod_objek);
        }
        $this->assertSame([$this->place->id],app(RuangProgramAktiviti::class)->workplaces($actor,$bid)->pluck('id')->all());
        $this->get(route('bids.show',$bid->id))->assertOk()->assertSee('Pusat Kokurikulum');
        $this->get(route('bids.show',$parent->id))->assertForbidden();
        $this->post(route('bids.activate',[$this->cycle->id,$this->ppd->id,$this->scope->id]),['semakan'=>0])->assertForbidden();
        $notMapped=RujukanOs::where('kod_objek','23000')->firstOrFail();
        $this->get(route('bids.os-form',[$bid->id,$notMapped->id]))->assertNotFound();
        $this->assertArrayHasKey($this->scope->id.':'.$this->ptj->id,app(SkopAnalisis::class)->pairs($actor,null));
    }

    public function test_explicit_review_and_monitor_roles_can_only_see_the_restricted_scope_when_assigned(): void
    {
        $bid=$this->bid();
        $reviewer=$this->actor($this->place,[['peranan'=>Peranan::PenyeliaBidaan,'aktiviti_kewangan_id'=>$this->scope->id]]);
        $scope=app(SkopPeranan::class);
        $this->assertTrue($scope->meliputi($reviewer->id,Peranan::PenyeliaBidaan,$this->ptj->id,$this->scope->id));
        $this->assertFalse($scope->meliputi($reviewer->id,Peranan::PenyeliaBidaan,$this->ppd->id,$this->scope->id));
        $this->assertArrayHasKey($this->scope->id.':'.$this->ppd->id,app(SkopAnalisis::class)->pairs($reviewer,null));
        $monitor=$this->actor($this->place,[['peranan'=>Peranan::PemantauBidaan,'aktiviti_kewangan_id'=>$this->scope->id]]);
        $this->get(route('bids.show',$bid->id))->assertOk();
        $this->assertTrue($scope->meliputi($monitor->id,Peranan::PemantauBidaan,$this->ptj->id,$this->scope->id));
        $this->assertFalse($scope->meliputi($monitor->id,Peranan::PemantauBidaan,$this->ppd->id,$this->scope->id));
        $pairs=app(SkopAnalisis::class)->pairs($monitor,null);
        $this->assertTrue($pairs[$this->scope->id.':'.$this->ptj->id]['work']);
        $this->assertFalse($pairs[$this->scope->id.':'.$this->ppd->id]['work']);
        $this->assertArrayNotHasKey($this->scope->aktiviti_induk_id.':'.$this->ptj->id,$pairs);
        $this->assertFalse(app(SkopEkstrak::class)->canUse($monitor));
        $this->get(route('reports.index'))->assertForbidden();
        $this->get(route('exports.index'))->assertForbidden();
    }

    public function test_even_explicit_010802_assignment_is_denied_to_other_jpnt_ppd_and_smk_users(): void
    {
        $bid=$this->bid();
        $smk=Ptj::where('kategori','SMK PTJ')->firstOrFail();
        $places=[$this->otherPlace,TempatBertugas::where('ptj_id',$this->ppd->id)->firstOrFail(),
            TempatBertugas::where('ptj_id',$smk->id)->firstOrFail()];
        foreach($places as $place) {
            $actor=$this->actor($place,[
                ['peranan'=>Peranan::PenyeliaBidaan,'aktiviti_kewangan_id'=>$this->scope->id],
                ['peranan'=>Peranan::PemantauBidaan,'aktiviti_kewangan_id'=>$this->scope->id],
            ]);
            $this->assertFalse(app(SkopPeranan::class)->meliputi($actor->id,Peranan::PenyeliaBidaan,$this->ptj->id,$this->scope->id));
            $this->assertFalse(app(SkopPeranan::class)->meliputi($actor->id,Peranan::PemantauBidaan,$this->ptj->id,$this->scope->id));
            $this->assertNotContains($this->scope->id,app(\App\Services\AliranSemakanBidaan::class)->queueActivities($actor));
            $this->get(route('bids.show',$bid->id))->assertForbidden();
            $this->get(route('reviews.show',$bid->id))->assertForbidden();
            $this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id,'aktiviti_kewangan_id'=>$this->scope->id]))->assertForbidden();
            $this->assertArrayNotHasKey($bid->id,app(SkopEkstrak::class)->candidates($actor,$this->cycle,'semasa'));
        }
        $admin=$this->actor($this->otherPlace,[['peranan'=>Peranan::Superadmin]]);
        $this->get(route('bids.show',$bid->id))->assertOk();
        $this->assertArrayHasKey($bid->id,app(SkopEkstrak::class)->candidates($admin,$this->cycle,'semasa'));
    }

    public function test_storage_rejects_wrong_ptj_os_and_workplace_even_if_request_guard_is_bypassed(): void
    {
        $bid=$this->bid();
        $wrong=RujukanOs::where('kod_objek','23000')->firstOrFail();
        $ordinary=RujukanOs::where('kod_objek','26000')->firstOrFail();
        $this->reject(fn()=>Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->ppd->id,'aktiviti_kewangan_id'=>$this->scope->id]));
        $this->reject(fn()=>Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->ptj->id,'rujukan_os_id'=>$wrong->id]));
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->ptj->id,'rujukan_os_id'=>$ordinary->id]);
        $this->reject(fn()=>ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$this->ptj->id,'tempat_bertugas_id'=>$this->otherPlace->id]));
        $valid=ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$this->ptj->id,'tempat_bertugas_id'=>$this->place->id]);
        $this->assertSame($this->place->id,$valid->tempat_bertugas_id);
    }

    private function reject(callable $callback): void
    {
        try { DB::transaction($callback); $this->fail('Restricted write was accepted.'); }
        catch (QueryException $e) { $this->assertSame('23514',(string)$e->getCode()); }
    }

    public function test_historical_ppn_010802_resolves_to_protected_child_and_allows_historical_ppd_without_bidding(): void
    {
        $this->actor($this->otherPlace,[['peranan'=>Peranan::Superadmin]]);
        $path=tempnam(sys_get_temp_dir(),'pk-history-');
        try {
            $writer=new Writer; $writer->openToFile($path);$writer->getCurrentSheet()->setName('2024');
            $writer->addRow(Row::fromValues(BacaPerbelanjaanSejarah::HEADERS));
            foreach ([$this->ptj,$this->ppd] as $ptj) $writer->addRow(Row::fromValues(['PPN',$ptj->kod_ptj,$ptj->nama,'010802','21000','Perjalanan Sara Hidup',12,null,null,123.45,null]));
            $writer->close();
            $this->post(route('historical.store'),['tahun'=>2024,'catatan_sumber'=>'Sintetik',
                'fail'=>new UploadedFile($path,'source.xlsx',null,null,true)])->assertSessionHasNoErrors()->assertRedirect();
            $id=DB::table(ImportPerbelanjaanSejarah::IMPORT)->value('id');
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$id,'bil_baris'=>2,'bil_ralat'=>0,'jumlah_belanja'=>'246.90']);
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::DETAIL,['import_id'=>$id,'aktiviti_kewangan_id'=>$this->scope->id,
                'ptj_id'=>$this->ppd->id,'program_asal'=>'PPN','kod_aktiviti_asal'=>'010802','belanja_bersih'=>'123.45']);
            $this->post(route('historical.verify',$id),['lengkap'=>1,'alasan'=>'Sintetik lengkap'])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertDatabaseCount('bidaan',0);
        } finally { @unlink($path); }
    }

    public function test_provisional_2026_report_cannot_expand_restricted_pusat_kokurikulum_scope(): void
    {
        $admin=$this->actor($this->otherPlace,[['peranan'=>Peranan::Superadmin]]);
        $path=tempnam(sys_get_temp_dir(),'pk-preview-');
        try {
            $writer=new Writer; $writer->openToFile($path);$writer->getCurrentSheet()->setName('2026');
            $writer->addRow(Row::fromValues(BacaPerbelanjaanSejarah::HEADERS));
            $writer->addRow(Row::fromValues(['PPN',$this->ptj->kod_ptj,$this->ptj->nama,'010802','21000','Perjalanan Sara Hidup',12,null,null,654321.98,null]));
            $writer->close();
            $id=app(ImportPerbelanjaanSejarah::class)->pratonton($admin,$path,'preview.xlsx',2026,'2026','Sintetik');
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$id,'status'=>'draf','bil_ralat'=>0]);
            $url=route('analysis.index',['kitaran_id'=>$this->cycle->id,'banding'=>2026]);
            $restricted=route('analysis.index',['kitaran_id'=>$this->cycle->id,'aktiviti_kewangan_id'=>$this->scope->id,'ptj_id'=>$this->ptj->id,'os'=>'21000','banding'=>2026]);
            $this->get($restricted)->assertOk()->assertSee('654,321.98');
            $this->actor($this->place,[['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->scope->id]]);
            $this->get($restricted)->assertOk()->assertSee('654,321.98');
            $this->actor($this->otherPlace,[['peranan'=>Peranan::PemantauBidaan]]);
            $this->get($url)->assertOk()->assertDontSee('654,321.98')->assertDontSee('Pusat Kokurikulum');
            $this->get($restricted)->assertForbidden();
            $this->postJson(route('reports.pdf'),['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'aktiviti_kewangan_id'=>$this->scope->id,'ptj_id'=>$this->ptj->id,'os'=>'21000','banding'=>2026])->assertForbidden();
            $ppdPlace=TempatBertugas::where('ptj_id',$this->ppd->id)->firstOrFail();
            $this->actor($ppdPlace,[['peranan'=>Peranan::PemantauBidaan,'ptj_id'=>$this->ppd->id]]);
            $this->get($url)->assertOk()->assertDontSee('654,321.98');
            $this->get($restricted)->assertForbidden();
            $this->postJson(route('reports.pdf'),['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'aktiviti_kewangan_id'=>$this->scope->id,'ptj_id'=>$this->ptj->id,'os'=>'21000','banding'=>2026])->assertForbidden();
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$id,'status'=>'draf']);
        } finally { @unlink($path); }
    }
}
