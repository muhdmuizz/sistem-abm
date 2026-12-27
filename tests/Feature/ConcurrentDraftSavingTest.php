<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\{AktivitiKewangan,Anggaran,Bidaan,ButiranAnggaran,Fasa,Kitaran,KodAktiviti,PemetaanOs,Ptj,RujukanOs,TempatBertugas,TetapanAksesPtj,User};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConcurrentDraftSavingTest extends TestCase
{
    use RefreshDatabase;

    private Bidaan $bid;
    private Ptj $ptj;
    private AktivitiKewangan $activity;
    private Anggaran $utility;
    private Anggaran $transport;
    private TempatBertugas $a;
    private TempatBertugas $b;
    private User $alice;
    private User $bob;
    private User $wide;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2028-05-15 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->ptj = Ptj::create(['kod_ptj'=>'AC-PPD','nama'=>'PPD Ujian Konflik','kategori'=>'PPD']);
        $this->activity = AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $cycle = Kitaran::create(['tahun'=>2028]);
        $phase = Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>'2028-05-01','tarikh_tamat'=>'2028-05-31','jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
        $phase->skop()->create(['jenis_skop'=>'global']);
        $code = KodAktiviti::create(['aktiviti_kewangan_id'=>$this->activity->id,'kod_aktiviti'=>'010801']);
        $transportCode = KodAktiviti::create(['aktiviti_kewangan_id'=>$this->activity->id,'kod_aktiviti'=>'010809']);
        $this->bid = Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$this->ptj->id,
            'aktiviti_kewangan_id'=>$this->activity->id,'diaktifkan'=>true,'semakan'=>1])->fresh();
        TetapanAksesPtj::create(['kategori_ptj'=>'PPD','aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>null,'dibenarkan'=>true]);
        foreach ([['23000','Perhubungan dan Utiliti','utility'],['27000','Bekalan dan Bahan-bahan Lain','transport']] as [$codeOs,$label,$property]) {
            $os = RujukanOs::create(['kod_objek'=>$codeOs,'butiran_perbelanjaan'=>$label]);
            PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,
                'kod_aktiviti_id'=>($property === 'transport' ? $transportCode : $code)->id,'singkatan_sumber'=>'PPN','butiran_asal'=>$label,'status_sumber'=>'Aktif']);
            TetapanAksesPtj::create(['kategori_ptj'=>'PPD','aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'dibenarkan'=>true]);
            $this->$property = Anggaran::forceCreate(['bidaan_id'=>$this->bid->id,'ptj_id'=>$this->ptj->id,
                'rujukan_os_id'=>$os->id,'diaktifkan'=>true,'semakan'=>1])->fresh();
        }
        $this->a = TempatBertugas::create(['ptj_id'=>$this->ptj->id,'nama'=>'Sektor A','jenis'=>'sektor']);
        $this->b = TempatBertugas::create(['ptj_id'=>$this->ptj->id,'nama'=>'Sektor B','jenis'=>'sektor']);
        $this->alice = $this->preparer('Alice',$this->a);
        $this->bob = $this->preparer('Bob',$this->b);
        $this->wide = $this->preparer('PTJ preparer',null);
    }

    private function preparer(string $name, ?TempatBertugas $place): User
    {
        $u = User::factory()->create(['name'=>$name]);
        $u->forceFill(['is_active'=>true,'ptj_id'=>$this->ptj->id,'tempat_bertugas_id'=>$place?->id,
            'google_subject'=>'anti-conflict-'.Str::uuid()])->save();
        $u->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$this->ptj->id,
            'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$place?->id]);
        return $u->fresh();
    }

    private function signIn(User $u): void
    {
        $this->actingAs($u)->withSession(['abm_access_revision'=>$u->fresh()->access_revision,
            'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        $this->withCookie(session()->getName(),session()->getId());
    }

    private function open(User $u, Anggaran $estimate): array
    {
        $this->signIn($u);
        $page = $this->get(route('estimates.editor',[$this->bid->id,$estimate->id]))->assertOk();
        $ticket = $page->viewData('draftContext');
        $this->assertIsString($ticket);
        return ['draft_context'=>$ticket,'operation_id'=>(string) Str::uuid(),
            'semakan_bidaan'=>$page->viewData('bid')->semakan,'semakan_anggaran'=>$page->viewData('estimate')->semakan];
    }

    private function save(User $u, Anggaran $estimate, array $context, array $rows, array $delete = [])
    {
        $this->signIn($u);
        return $this->postJson(route('estimates.editor-save',[$this->bid->id,$estimate->id]),
            $context+['rekod'=>$rows,'padam'=>$delete]);
    }

    private function utilityRow(TempatBertugas $place, string $rate, array $extra = []): array
    {
        return array_replace(['tempat_bertugas_id'=>$place->id,'kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>$rate],$extra);
    }

    public function test_stale_views_of_different_os_and_different_sector_rows_save_independently(): void
    {
        $a = $this->open($this->alice,$this->utility);
        $b = $this->open($this->bob,$this->transport);
        $bSame = $this->open($this->bob,$this->utility);
        $this->save($this->alice,$this->utility,$a,[$this->utilityRow($this->a,'100')])->assertOk();
        $this->save($this->bob,$this->transport,$b,[['tempat_bertugas_id'=>$this->b->id,'tujuan'=>'Van PPD',
            'bil_unit'=>'2','kadar'=>'100','bil_bulan'=>'12']])->assertOk();
        $this->save($this->bob,$this->utility,$bSame,[$this->utilityRow($this->b,'200')])->assertOk();
        $this->assertDatabaseCount('butiran_anggaran',3);
        $this->assertDatabaseCount('resit_simpan_draf',3);
        $this->assertSame(['100','200'],$this->utility->butiran()->orderBy('id')->get()->map(fn($r)=>$r->data_sumber->kadar)->all());
        $this->assertGreaterThan($a['semakan_bidaan'],$this->bid->fresh()->semakan);
        $definition=app(\App\Services\DefinisiPerhubunganUtiliti::class);
        $this->assertSame(['1200','2400'],$this->utility->butiran()->orderBy('id')->get()->map(fn($r)=>$definition->preview($r->data_sumber))->all());
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $this->signIn($this->wide);
            $response=$this->get(route('estimates.editor',[$this->bid->id,$this->utility->id]))->assertOk();
            $dir=storage_path('app/ui-qa');if(!is_dir($dir)) mkdir($dir,0775,true);
            $html=preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+3600).'"',$response->getContent());
            file_put_contents($dir.'/draft-concurrent-grid.html',str_replace('http://localhost','http://127.0.0.1:4173',$html));
            foreach(['abm.css','abm.js','abm-money.js','abm-draft.js','anggaran-grid.css','anggaran-grid.js'] as $asset) copy(public_path($asset),$dir.'/'.$asset);
        }
    }

    public function test_same_row_conflict_rejects_atomic_batch_and_exposes_only_authorised_current_values(): void
    {
        $this->save($this->alice,$this->utility,$this->open($this->alice,$this->utility),[$this->utilityRow($this->a,'100')])->assertOk();
        $source=$this->utility->butiran()->sole();
        $a=$this->open($this->alice,$this->utility);$b=$this->open($this->wide,$this->utility);
        $identity=['butiran_id'=>$source->id,'semakan_butiran'=>$source->semakan];
        $this->save($this->alice,$this->utility,$a,[$this->utilityRow($this->a,'150',$identity)])->assertOk();
        $audit=DB::table('rekod_audit')->count();
        $r=$this->save($this->wide,$this->utility,$b,[$this->utilityRow($this->a,'175',$identity),$this->utilityRow($this->b,'999')])
            ->assertConflict()->assertJsonPath('conflicts.0.butiran_id',$source->id)
            ->assertJsonPath('conflicts.0.saved.kadar','150');
        $this->assertSame('150',$source->fresh()->data_sumber->kadar);
        $this->assertDatabaseCount('butiran_anggaran',1);
        $this->assertSame($audit,DB::table('rekod_audit')->count());
        $this->assertDatabaseMissing('resit_simpan_draf',['user_id'=>$this->wide->id,'operation_id'=>$b['operation_id']]);
        // A reviewed, intentional retry with the returned row revision still checks
        // the editing context, role and exact source on the server.
        $identity['semakan_butiran']=$r->json('conflicts.0.semakan_butiran');
        $this->save($this->wide,$this->utility,$b,[$this->utilityRow($this->a,'175',$identity)])->assertOk();
        $this->assertSame('175',$source->fresh()->data_sumber->kadar);
    }

    public function test_lost_response_retry_is_idempotent_but_changed_payload_is_not_a_replay(): void
    {
        $ticket=$this->open($this->alice,$this->utility);
        $row=$this->utilityRow($this->a,'100');
        $this->save($this->alice,$this->utility,$ticket,[$row])->assertOk();
        $audit=DB::table('rekod_audit')->count();$rev=$this->bid->fresh()->semakan;
        $this->save($this->alice,$this->utility,$ticket,[$row])->assertOk();
        $this->assertDatabaseCount('butiran_anggaran',1);
        $this->assertSame($audit,DB::table('rekod_audit')->count());
        $this->assertSame($rev,$this->bid->fresh()->semakan);
        $this->save($this->alice,$this->utility,$ticket,[$this->utilityRow($this->a,'200')])->assertConflict();
        $this->assertDatabaseCount('butiran_anggaran',1);
        // Intentionally creating an identical second expense is permitted with a new operation.
        $ticket['operation_id']=(string)Str::uuid();
        $this->save($this->alice,$this->utility,$ticket,[$row])->assertOk();
        $this->assertDatabaseCount('butiran_anggaran',2);
    }

    public function test_stale_lifecycle_round_trip_and_scope_violation_fail_closed(): void
    {
        $ticket=$this->open($this->alice,$this->utility);
        $this->save($this->alice,$this->utility,$ticket,[$this->utilityRow($this->b,'100')])->assertForbidden();
        $this->assertDatabaseCount('butiran_anggaran',0);
        $this->utility->forceFill(['diaktifkan'=>false])->save();
        $this->utility->forceFill(['diaktifkan'=>true])->save();
        $this->assertGreaterThan(0,$this->utility->fresh()->draft_epoch);
        $this->save($this->alice,$this->utility,$ticket,[$this->utilityRow($this->a,'100')])->assertConflict();
        $fresh=$this->open($this->alice,$this->utility);
        // Submission/return generation invalidates a previous editor even if the status cycles back.
        DB::table('bidaan')->where('id',$this->bid->id)->update(['status'=>'dalam_semakan']);
        DB::table('bidaan')->where('id',$this->bid->id)->update(['status'=>'dalam_penyediaan']);
        $this->save($this->alice,$this->utility,$fresh,[$this->utilityRow($this->a,'100')])->assertConflict();
        $this->assertDatabaseCount('butiran_anggaran',0);
        $this->assertDatabaseCount('resit_simpan_draf',0);
    }

    public function test_deleted_previously_visible_row_is_reported_as_unavailable_without_disclosing_foreign_ids(): void
    {
        $this->save($this->alice,$this->utility,$this->open($this->alice,$this->utility),[$this->utilityRow($this->a,'100')])->assertOk();
        $source=$this->utility->butiran()->sole();
        $a=$this->open($this->alice,$this->utility);$b=$this->open($this->wide,$this->utility);
        $id=['butiran_id'=>$source->id,'semakan_butiran'=>$source->semakan];
        $this->save($this->alice,$this->utility,$a,[],[$id])->assertOk();
        $this->save($this->wide,$this->utility,$b,[$this->utilityRow($this->a,'150',$id)])
            ->assertConflict()->assertJsonPath('conflicts.0.unavailable',true);
        $this->assertDatabaseCount('butiran_anggaran',0);
    }
    public function test_save_before_submission_invalidates_old_submission_and_submission_before_save_blocks_new_draft(): void
    {
        $this->transport->forceFill(['diaktifkan'=>false])->save();
        $this->wide->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,
            'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->wide->refresh();
        $a=$this->open($this->alice,$this->utility);
        $this->save($this->alice,$this->utility,$a,[$this->utilityRow($this->a,'100')])->assertOk();
        $staleSubmission=$this->bid->fresh()->semakan;
        $b=$this->open($this->bob,$this->utility);
        $this->save($this->bob,$this->utility,$b,[$this->utilityRow($this->b,'200')])->assertOk();
        $this->signIn($this->wide);
        try {
            app(\App\Services\HantarBidaan::class)->hantar($this->bid->id,$staleSubmission,0);
            $this->fail('An old summary may not be submitted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(409,$exception->getStatusCode());
        }
        $this->assertDatabaseCount('penghantaran_bidaan',0);
        $pending=$this->open($this->alice,$this->utility);
        $this->signIn($this->wide);
        $this->assertSame(1,app(\App\Services\HantarBidaan::class)->hantar($this->bid->id,$this->bid->fresh()->semakan,0));
        $this->save($this->alice,$this->utility,$pending,[$this->utilityRow($this->a,'300')])->assertConflict();
        $this->assertDatabaseCount('penghantaran_bidaan',1);
        $this->assertDatabaseCount('butiran_anggaran',2);
        $this->assertDatabaseMissing('resit_simpan_draf',['user_id'=>$this->alice->id,'operation_id'=>$pending['operation_id']]);
    }
}
