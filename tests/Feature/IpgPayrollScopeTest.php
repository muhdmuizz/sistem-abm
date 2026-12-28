<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\AksesPeruntukan;
use App\Services\BacaPerbelanjaanSejarah;
use App\Services\ImportPerbelanjaanSejarah;
use App\Services\PengaktifanKewangan;
use App\Services\RuangBidaPeruntukan;
use App\Services\RujukanIpg;
use App\Services\SkopAnalisis;
use Database\Seeders\AktivitiPermissionDefaultSeeder;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\OsReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

final class IpgPayrollScopeTest extends TestCase
{
    use RefreshDatabase;
    private Ptj $ipg;
    private Ptj $parent;
    private TempatBertugas $campus;
    private AktivitiKewangan $early;
    private Kitaran $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026,12,24));
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $this->ipg=Ptj::where('kod_ptj',RujukanIpg::CODE)->sole();
        $this->parent=Ptj::where('kod_ptj',RujukanIpg::PARENT_PPD_CODE)->sole();
        $this->campus=$this->parent->tempatBertugas()->where('jenis','ipg')->sole();
        $this->early=AktivitiKewangan::where('nama_kanonik','Pendidikan Awal')->sole();
        $this->cycle=Kitaran::create(['tahun'=>2028]);
        $phase=Fasa::forceCreate(['kitaran_id'=>$this->cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>'2026-12-01','tarikh_tamat'=>'2027-01-31','jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
        $phase->skop()->create(['jenis_skop'=>'global']);
    }

    private function actor(Ptj $ptj, array $roles, ?TempatBertugas $place = null): User
    {
        $place=$place ?? $ptj->tempatBertugas()->firstOrFail();
        $actor=User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'tempat_bertugas_id'=>$place->id,'google_subject'=>'ipg-test-'.uniqid()]);
        foreach($roles as $role) $actor->penugasanPeranan()->create($role);
        $this->actingAs($actor->fresh())->withSession(['abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp,'abm_access_revision'=>$actor->fresh()->access_revision]);
        return $actor;
    }

    private function enablePayrollAtParent(): void
    {
        foreach (RujukanIpg::filterCatalogue(RujukanOs::untukPelaksanaan(),$this->early)->get() as $os)
            TetapanAksesPtj::firstOrCreate(['ptj_id'=>$this->parent->id,'aktiviti_kewangan_id'=>$this->early->id,
                'rujukan_os_id'=>$os->id],['dibenarkan'=>true]);
    }

    public function test_new_reference_rollup_and_no_automatic_grants(): void
    {
        $this->assertSame('IPG',$this->ipg->kategori);
        $this->assertNotNull($this->ipg->nyahaktif_pada);
        $this->assertDatabaseCount('ptjs',70);
        $this->assertSame(69,Ptj::untukBidaan()->count());
        $this->assertDatabaseCount('tempat_bertugas',581);
        $this->assertNotNull($this->ipg->tempatBertugas()->sole()->nyahaktif_pada);
        $this->assertSame(RujukanIpg::NAME,$this->campus->namaKanonik());
        $this->assertDatabaseHas(RujukanIpg::HISTORY_MAP,['ptj_sumber_id'=>$this->ipg->id,'ptj_pelaporan_id'=>$this->parent->id,
            'tempat_bertugas_id'=>$this->campus->id]);
        $this->assertDatabaseCount('penugasan_peranan',0);
        $this->assertDatabaseCount('bidaan',0);
        $access=app(AksesPeruntukan::class);
        $this->assertFalse($access->bolehAksesAktiviti($this->ipg->id,$this->early->id));
        $this->assertTrue($access->bolehAksesAktiviti($this->parent->id,$this->early->id,$this->campus->id));
        $this->enablePayrollAtParent();
        foreach (AktivitiKewangan::all() as $activity) {
            $this->assertSame($activity->id===$this->early->id,$access->bolehAksesAktiviti($this->parent->id,$activity->id,$this->campus->id));
            foreach(RujukanOs::all() as $os) {
                $expected=$activity->id===$this->early->id && in_array($os->kod_objek,RujukanIpg::OBJECTS,true);
                $this->assertSame($expected,$access->bolehAksesOs($this->parent->id,$activity->id,$os->id,$this->campus->id));
            }
        }
        $setting=TetapanAksesPtj::where('ptj_id',$this->parent->id)->where('aktiviti_kewangan_id',$this->early->id)->whereNotNull('rujukan_os_id')->firstOrFail();
        $setting->update(['dibenarkan'=>false]);
        RujukanIpg::relocateOperationalWorkplace();
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $this->assertFalse($setting->fresh()->dibenarkan);
        $this->assertSame($this->ipg->id,Ptj::where('kod_ptj',RujukanIpg::CODE)->sole()->id);
        $this->assertSame($this->campus->id,$this->parent->tempatBertugas()->where('jenis','ipg')->sole()->id);
        $this->assertDatabaseCount(RujukanIpg::HISTORY_MAP,1);
    }

    public function test_payroll_preparer_is_scoped_to_ipg_campus_inside_consolidated_ppd_bid(): void
    {
        $this->enablePayrollAtParent();
        $coordinator=$this->actor($this->parent,[
            ['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$this->parent->id,'aktiviti_kewangan_id'=>$this->early->id],
            ['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$this->parent->id,'aktiviti_kewangan_id'=>$this->early->id],
        ]);
        $this->post(route('bids.activate',[$this->cycle->id,$this->parent->id,$this->early->id]),['semakan'=>0])->assertRedirect();
        $bid=Bidaan::where('ptj_id',$this->parent->id)->sole();
        app(PengaktifanKewangan::class)->aktifkanGaji($bid->id,$bid->semakan);
        $this->assertSame(3,$bid->anggaran()->where('diaktifkan',true)->count());
        $actor=$this->actor($this->parent,[
            ['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$this->parent->id,'aktiviti_kewangan_id'=>$this->early->id,
                'tempat_bertugas_id'=>$this->campus->id],
        ],$this->campus);
        $workspace=app(RuangBidaPeruntukan::class);
        $this->assertSame(RujukanIpg::OBJECTS,$workspace->catalogue($actor,$bid)->pluck('kod_objek')->all());
        $this->get(route('bids.show',$bid->id))->assertOk()->assertDontSee('Buka Program/ Aktiviti');
        $this->get(route('programs.index',$bid->id))->assertForbidden();
        $this->getJson(route('gaji.draft-show',['bid'=>$bid->id,'tempat_bertugas_id'=>$this->campus->id]))->assertOk();
        $other=$this->parent->tempatBertugas()->where('jenis','sekolah_non_ptj')->firstOrFail();
        $this->getJson(route('gaji.draft-show',['bid'=>$bid->id,'tempat_bertugas_id'=>$other->id]))->assertForbidden();
        $this->putJson(route('gaji.draft-update',$bid->id),['tempat_bertugas_id'=>$this->campus->id,'revision'=>0,
            'draft'=>['jik'=>[],'wizard'=>[],'ketua'=>null]])->assertOk()->assertJsonPath('revision',1);
        $this->getJson(route('gaji.draft-show',['bid'=>$bid->id,'tempat_bertugas_id'=>$this->campus->id]))->assertOk()->assertJsonPath('revision',1);
        $otherOs=RujukanOs::untukPelaksanaan()->whereNotIn('kod_objek',RujukanIpg::OBJECTS)
            ->whereHas('pemetaan',fn($q)=>$q->where('aktiviti_kewangan_id',$this->early->id))->firstOrFail();
        TetapanAksesPtj::firstOrCreate(['ptj_id'=>$this->parent->id,'aktiviti_kewangan_id'=>$this->early->id,'rujukan_os_id'=>$otherOs->id],['dibenarkan'=>true]);
        $this->assertFalse(app(AksesPeruntukan::class)->bolehAksesOs($this->parent->id,$this->early->id,$otherOs->id,$this->campus->id));
        $admin=$this->actor(Ptj::where('kategori','JPNT')->sole(),[['peranan'=>Peranan::Superadmin]]);
        $this->get(route('bids.show',$bid->id))->assertOk()->assertSee('Buka Program/ Aktiviti');
        $pairs=app(SkopAnalisis::class)->pairs($admin,null);
        $this->assertArrayNotHasKey($this->early->id.':'.$this->ipg->id,$pairs);
        $this->assertArrayHasKey($this->early->id.':'.$this->parent->id,$pairs);
        $this->assertFalse(app(RuangBidaPeruntukan::class)->ptjs($admin)->contains('id',$this->ipg->id));
        $this->reject(fn()=>Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->ipg->id,'aktiviti_kewangan_id'=>$this->early->id]));
        $otherEstimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->parent->id,'rujukan_os_id'=>$otherOs->id]);
        $this->reject(fn()=>\App\Models\ButiranAnggaran::forceCreate(['anggaran_id'=>$otherEstimate->id,'ptj_id'=>$this->parent->id,'tempat_bertugas_id'=>$this->campus->id]));
    }

    private function reject(callable $callback): void
    {
        try { DB::transaction($callback); $this->fail('Restricted write accepted.'); }
        catch(QueryException $e) { $this->assertSame('23514',(string)$e->getCode()); }
    }

    public function test_import_replaces_confirmed_year_with_ipg_and_keeps_current_year_draft(): void
    {
        $hq=Ptj::where('kategori','JPNT')->sole();
        $actor=$this->actor($hq,[['peranan'=>Peranan::Superadmin]]);
        $service=app(ImportPerbelanjaanSejarah::class);
        $row=fn($ptj,$code,$amount)=>['Pendidikan Awal',$ptj->kod_ptj,$ptj->nama,'030101',$code,'Ujian',12,null,null,$amount,null];
        $paths=[];
        $make=function($year,$rows)use(&$paths) {
            $path=tempnam(sys_get_temp_dir(),'ipg-history-');$paths[]=$path;
            $writer=new Writer;$writer->openToFile($path);$writer->getCurrentSheet()->setName((string)$year);
            $writer->addRow(Row::fromValues(BacaPerbelanjaanSejarah::HEADERS));
            foreach($rows as $r)$writer->addRow(Row::fromValues($r));
            $writer->close();return $path;
        };
        try {
            $initial=$service->pratonton($actor,$make(2025,[$row($hq,'11000',100)]),'before.xlsx',2025,'2025','Synthetic');
            $service->sahkan($actor,$initial,'Synthetic');
            $revised=$service->pratonton($actor,$make(2025,[$row($hq,'11000',100),$row($this->parent,'11000',40),$row($this->ipg,'11000',25),$row($this->ipg,'12000',5)]),'after.xlsx',2025,'2025','Synthetic IPG inclusion');
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$revised,'bil_baris'=>4,'bil_ralat'=>0,'jumlah_belanja'=>'170.00']);
            $service->sahkan($actor,$revised,'Synthetic IPG inclusion');
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$initial,'status'=>'diganti']);
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$revised,'status'=>'disahkan','menggantikan_id'=>$initial]);
            $this->assertSame('30.00',(string)$service->disahkan()->where('detail.ptj_id',$this->ipg->id)->sum('detail.belanja_bersih'));
            $parentReport=$this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id,
                'aktiviti_kewangan_id'=>$this->early->id,'ptj_id'=>$this->parent->id,'banding'=>2025,'butiran'=>'semua']))->assertOk()->viewData('report');
            $this->assertSame('65.00',(string)$parentReport['rows']['11000']['history'][2025]);
            $this->assertSame('5.00',(string)$parentReport['rows']['12000']['history'][2025]);
            $this->assertTrue(collect($parentReport['rows']['11000']['detailRows'])->contains(fn ($row)=>str_contains($row['label'],RujukanIpg::CODE)));
            $allReport=$this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id,
                'aktiviti_kewangan_id'=>$this->early->id,'banding'=>2025]))->assertOk()->viewData('report');
            $this->assertSame('170.00',(string)$allReport['total']['history'][2025]);
            $this->assertSame('30.00',(string)$service->disahkan()->where('detail.ptj_id',$this->ipg->id)->sum('detail.belanja_bersih'));
            $current=$service->pratonton($actor,$make(2026,[$row($this->ipg,'12000',40)]),'current.xlsx',2026,'2026','Synthetic provisional');
            try{$service->sahkan($actor,$current,'Synthetic');$this->fail('Current year confirmed.');}catch(ValidationException $e){$this->assertArrayHasKey('pengesahan',$e->errors());}
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$current,'status'=>'draf','bil_ralat'=>0]);
            $bad=$service->pratonton($actor,$make(2025,[$row($this->ipg,'25000',50)]),'bad.xlsx',2025,'2025','Invalid IPG OS');
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$bad,'status'=>'draf','bil_baris'=>0]);
            $this->assertDatabaseCount('bidaan',0);
        }finally{foreach($paths as $path) if(is_file($path))unlink($path);}
    }
}
