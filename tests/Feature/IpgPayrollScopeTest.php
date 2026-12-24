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
    private AktivitiKewangan $early;
    private Kitaran $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026,12,24));
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $this->ipg=Ptj::where('kod_ptj',RujukanIpg::CODE)->sole();
        $this->early=AktivitiKewangan::where('nama_kanonik','Pendidikan Awal')->sole();
        $this->cycle=Kitaran::create(['tahun'=>2028]);
        $phase=Fasa::forceCreate(['kitaran_id'=>$this->cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>'2026-12-01','tarikh_tamat'=>'2027-01-31','jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
        $phase->skop()->create(['jenis_skop'=>'global']);
    }

    private function actor(Ptj $ptj, array $roles): User
    {
        $place=$ptj->tempatBertugas()->firstOrFail();
        $actor=User::factory()->create(['is_active'=>true,'ptj_id'=>$ptj->id,'tempat_bertugas_id'=>$place->id,'google_subject'=>'ipg-test-'.uniqid()]);
        foreach($roles as $role) $actor->penugasanPeranan()->create($role);
        $this->actingAs($actor->fresh())->withSession(['abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp,'abm_access_revision'=>$actor->fresh()->access_revision]);
        return $actor;
    }

    public function test_new_reference_defaults_and_no_automatic_grants(): void
    {
        $this->assertSame('IPG',$this->ipg->kategori);
        $this->assertDatabaseCount('ptjs',70);
        $this->assertDatabaseCount('tempat_bertugas',580);
        $this->assertSame('ipg',$this->ipg->tempatBertugas()->sole()->jenis);
        $this->assertDatabaseCount('penugasan_peranan',0);
        $this->assertDatabaseCount('bidaan',0);
        $access=app(AksesPeruntukan::class);
        foreach (AktivitiKewangan::all() as $activity) {
            $this->assertSame($activity->id===$this->early->id,$access->bolehAksesAktiviti($this->ipg->id,$activity->id));
            foreach(RujukanOs::all() as $os) {
                $expected=$activity->id===$this->early->id && in_array($os->kod_objek,RujukanIpg::OBJECTS,true);
                $this->assertSame($expected,$access->bolehAksesOs($this->ipg->id,$activity->id,$os->id));
            }
        }
        $setting=TetapanAksesPtj::where('kategori_ptj','IPG')->where('aktiviti_kewangan_id',$this->early->id)->whereNotNull('rujukan_os_id')->firstOrFail();
        $setting->update(['dibenarkan'=>false]);
        RujukanIpg::upgradeExisting();
        $this->seed([OrganisationalReferenceSeeder::class,TempatBertugasReferenceSeeder::class,OsReferenceSeeder::class,AktivitiPermissionDefaultSeeder::class]);
        $this->assertFalse($setting->fresh()->dibenarkan);
        $this->assertSame($this->ipg->id,Ptj::where('kod_ptj',RujukanIpg::CODE)->sole()->id);
    }

    public function test_payroll_bid_activates_and_admin_cannot_override_scope(): void
    {
        $actor=$this->actor($this->ipg,[
            ['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$this->ipg->id,'aktiviti_kewangan_id'=>$this->early->id],
            ['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$this->ipg->id,'aktiviti_kewangan_id'=>$this->early->id],
        ]);
        $this->post(route('bids.activate',[$this->cycle->id,$this->ipg->id,$this->early->id]),['semakan'=>0])->assertRedirect();
        $bid=Bidaan::where('ptj_id',$this->ipg->id)->sole();
        $workspace=app(RuangBidaPeruntukan::class);
        $this->assertSame(RujukanIpg::OBJECTS,$workspace->catalogue($actor,$bid)->pluck('kod_objek')->all());
        app(PengaktifanKewangan::class)->aktifkanGaji($bid->id,$bid->semakan);
        $this->assertSame(3,$bid->anggaran()->where('diaktifkan',true)->count());
        $this->get(route('bids.show',$bid->id))->assertOk()->assertDontSee('Buka Program/ Aktiviti');
        $this->get(route('programs.index',$bid->id))->assertForbidden();
        $foreign=AktivitiKewangan::where('nama_kanonik','Pendidikan Menengah')->sole();
        $otherOs=RujukanOs::where('kod_objek','25000')->firstOrFail();
        // Even deliberate or stale additional toggles cannot expand the approved scope.
        TetapanAksesPtj::create(['kategori_ptj'=>'IPG','aktiviti_kewangan_id'=>$this->early->id,'rujukan_os_id'=>$otherOs->id,'dibenarkan'=>true]);
        $this->assertFalse(app(AksesPeruntukan::class)->bolehAksesOs($this->ipg->id,$this->early->id,$otherOs->id));
        $admin=$this->actor(Ptj::where('kategori','JPNT')->sole(),[['peranan'=>Peranan::Superadmin]]);
        $this->post(route('bids.activate',[$this->cycle->id,$this->ipg->id,$foreign->id]),['semakan'=>0,'reason'=>'Ujian'])->assertForbidden();
        $this->get(route('bids.os-form',[$bid->id,$otherOs->id]))->assertNotFound();
        $this->assertSame(RujukanIpg::OBJECTS,app(RuangBidaPeruntukan::class)->catalogue($admin,$bid)->pluck('kod_objek')->all());
        $pairs=app(SkopAnalisis::class)->pairs($admin,null);
        $this->assertArrayNotHasKey($foreign->id.':'.$this->ipg->id,$pairs);
        $this->assertSame(RujukanIpg::OBJECTS,$pairs[$this->early->id.':'.$this->ipg->id]['history']);
        $this->reject(fn()=>Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->ipg->id,'aktiviti_kewangan_id'=>$foreign->id]));
        $this->reject(fn()=>Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->ipg->id,'rujukan_os_id'=>$otherOs->id]));
        $this->reject(fn()=>TempatBertugas::create(['ptj_id'=>$this->ipg->id,'jenis'=>'sektor','nama'=>'Invalid IPG sector']));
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
            $revised=$service->pratonton($actor,$make(2025,[$row($hq,'11000',100),$row($this->ipg,'11000',25),$row($this->ipg,'12000',5)]),'after.xlsx',2025,'2025','Synthetic IPG inclusion');
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$revised,'bil_baris'=>3,'bil_ralat'=>0,'jumlah_belanja'=>'130.00']);
            $service->sahkan($actor,$revised,'Synthetic IPG inclusion');
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$initial,'status'=>'diganti']);
            $this->assertDatabaseHas(ImportPerbelanjaanSejarah::IMPORT,['id'=>$revised,'status'=>'disahkan','menggantikan_id'=>$initial]);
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
