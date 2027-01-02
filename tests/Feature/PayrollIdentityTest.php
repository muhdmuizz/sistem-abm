<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\EkstrakWorkbook;
use App\Services\PengaktifanKewangan;
use App\Services\RumusanPdf;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

final class PayrollIdentityTest extends TestCase
{
    use RefreshDatabase;

    // Intentionally impossible birth-date segment: synthetic fixture, never an actual identity.
    private const IC_DIGITS = '000000001234';
    private const IC_FORMATTED = '000000-00-1234';

    private Ptj $ptj;
    private AktivitiKewangan $activity;
    private Kitaran $cycle;
    private TempatBertugas $school;
    private TempatBertugas $otherSchool;
    private User $operator;
    private Bidaan $bid;
    private RujukanOs $salary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2028-05-15 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->ptj=Ptj::create(['kod_ptj'=>'KP-001','nama'=>'PPD Sintetik','kategori'=>'PPD','daerah'=>'Kemaman']);
        $this->activity=AktivitiKewangan::create(['nama'=>'Aktiviti Sintetik']);
        $this->cycle=Kitaran::create(['tahun'=>2028]);
        $this->school=TempatBertugas::create(['ptj_id'=>$this->ptj->id,'nama'=>'Sekolah Sintetik A','jenis'=>'sekolah_non_ptj']);
        $this->otherSchool=TempatBertugas::create(['ptj_id'=>$this->ptj->id,'nama'=>'Sekolah Sintetik B','jenis'=>'sekolah_non_ptj']);
        $phase=Fasa::forceCreate(['kitaran_id'=>$this->cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>'2028-05-01','tarikh_tamat'=>'2028-05-31','jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
        $phase->skop()->create(['jenis_skop'=>'global']);
        TetapanAksesPtj::create(['kategori_ptj'=>'PPD','aktiviti_kewangan_id'=>$this->activity->id,
            'rujukan_os_id'=>null,'dibenarkan'=>true]);
        foreach (PengaktifanKewangan::PAYROLL_OS as $code) {
            $os=RujukanOs::create(['kod_objek'=>$code,'butiran_perbelanjaan'=>'Payroll '.$code]);
            if ($code==='11000') $this->salary=$os;
            PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,
                'singkatan_sumber'=>'Fixture','butiran_asal'=>'Payroll '.$code,'status_sumber'=>'Aktif']);
            TetapanAksesPtj::create(['kategori_ptj'=>'PPD','aktiviti_kewangan_id'=>$this->activity->id,
                'rujukan_os_id'=>$os->id,'dibenarkan'=>true]);
        }
        $this->operator=$this->user(Peranan::PenyediaBidaan);
        $this->operator->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaAnggaran,
            'ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->login($this->operator);
        $this->bid=Bidaan::forceCreate(['ptj_id'=>$this->ptj->id,'aktiviti_kewangan_id'=>$this->activity->id,
            'kitaran_id'=>$this->cycle->id,'diaktifkan'=>true,'semakan'=>1,'status'=>StatusBidaan::DalamPenyediaan])->fresh();
        app(PengaktifanKewangan::class)->aktifkanGaji($this->bid->id,1);
    }

    private function user(Peranan $role, ?TempatBertugas $place=null): User
    {
        $user=User::factory()->create();
        $user->forceFill(['is_active'=>true,'ptj_id'=>$this->ptj->id,'tempat_bertugas_id'=>($place??$this->school)->id,
            'google_subject'=>'payroll-identity-fixture-'.$user->id])->save();
        $preparer=in_array($role,[Peranan::PenyediaBidaan,Peranan::PenyediaAnggaran],true);
        $user->penugasanPeranan()->create(['peranan'=>$role,'ptj_id'=>$preparer?$this->ptj->id:null,
            'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$place?->id]);
        return $user->fresh();
    }

    private function login(User $user): void
    {
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,
            'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
    }

    private function legacyDraft(): array
    {
        $id='a1fe6ca1-9f2a-4bd4-a8f0-72ed29c8ce0d';
        return ['jik'=>[['AKAUNTAN','2','1',$id]],'wizard'=>[
            ['position'=>'AKAUNTAN','vacant'=>false,'fields'=>['PEGAWAI SINTETIK','5000','WA9','4','ITP',null,'100.05','BISH'],
                'other'=>[],'jikId'=>$id],
            ['position'=>'AKAUNTAN','vacant'=>true,'fields'=>[null,null,null,null,null,null,'100',null],
                'other'=>[],'jikId'=>$id],
        ],'ketua'=>null];
    }

    private function snapshot(array $draft): array
    {
        return ['included'=>[(string)$this->school->id],'workplaces'=>[$this->school->id=>$draft]];
    }

    private function save(array $draft,int $revision,bool $combined=true)
    {
        $payload=$combined?['revision'=>$revision,'snapshot'=>$this->snapshot($draft)]:
            ['revision'=>$revision,'tempat_bertugas_id'=>$this->school->id,'draft'=>$draft];
        return $this->putJson(route('gaji.draft-update',$this->bid->id),$payload);
    }

    private function open()
    {
        return $this->getJson(route('gaji.draft-show',['bid'=>$this->bid->id,'tempat_bertugas_id'=>$this->school->id]));
    }

    public function test_optional_identity_format_encryption_and_scope_preserve_legacy_payroll_values(): void
    {
        $legacy=$this->legacyDraft();
        $this->save($legacy,0)->assertOk()->assertJsonPath('revision',1);
        $this->open()->assertOk()->assertJsonMissingPath('draft.wizard.0.no_kp')->assertJsonPath('draft.wizard.0.fields.1','5000');
        $totals=DB::table('hasil_gaji_anggaran')->orderBy('anggaran_id')->pluck('amaun','anggaran_id')->all();
        $this->assertCount(3,$totals);
        $this->assertNotContains(null,$totals);
        $revision=$this->bid->fresh()->semakan;

        foreach (['000000-00-12','000000-001234','not-an-id',123456789012] as $invalid) {
            $draft=$legacy;$draft['wizard'][0]['no_kp']=$invalid;
            $this->save($draft,1)->assertUnprocessable()->assertJsonValidationErrors('draft.wizard.0.no_kp');
        }
        $vacant=$legacy;$vacant['wizard'][1]['no_kp']=self::IC_FORMATTED;
        $this->save($vacant,1,false)->assertUnprocessable()->assertJsonValidationErrors('draft.wizard.1.no_kp');
        $blank=$legacy;$blank['wizard'][0]['no_kp']=null;
        $this->save($blank,1)->assertOk()->assertJsonPath('revision',1);

        $draft=$legacy;$draft['wizard'][0]['no_kp']=self::IC_FORMATTED;
        $this->save($draft,1,false)->assertOk()->assertJsonPath('revision',2);
        $draft['wizard'][0]['no_kp']=self::IC_DIGITS;
        $this->save($draft,2)->assertOk()->assertJsonPath('revision',2);
        $this->open()->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertJsonPath('draft.wizard.0.no_kp',self::IC_DIGITS)
            ->assertJsonPath('draft.wizard.0.fields',$legacy['wizard'][0]['fields'])
            ->assertJsonMissingPath('draft.wizard.1.no_kp');

        $cipher=DB::table('draf_gaji_emolumen')->where('bidaan_id',$this->bid->id)->value('payload');
        $this->assertStringNotContainsString(self::IC_DIGITS,$cipher);
        $this->assertStringNotContainsString(self::IC_FORMATTED,$cipher);
        $stored=json_decode(Crypt::decryptString($cipher),true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(self::IC_DIGITS,$stored[$this->school->id]['wizard'][0]['no_kp']);
        $this->assertSame($totals,DB::table('hasil_gaji_anggaran')->orderBy('anggaran_id')->pluck('amaun','anggaran_id')->all());
        $this->assertSame($revision,$this->bid->fresh()->semakan);
        $audit=json_encode(DB::table('rekod_audit')->where('tindakan','payroll.draft_saved')->get(),JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString(self::IC_DIGITS,$audit);
        $this->assertStringNotContainsString(self::IC_FORMATTED,$audit);

        $this->login($this->user(Peranan::PenyediaAnggaran,$this->otherSchool));
        $this->open()->assertForbidden();
        $this->save($draft,2,false)->assertForbidden();
        $this->login($this->user(Peranan::PenyediaBidaan));
        $this->open()->assertForbidden();
        $this->save($draft,2)->assertForbidden();
        $this->login($this->operator);
        $this->assertSame($cipher,DB::table('draf_gaji_emolumen')->where('bidaan_id',$this->bid->id)->value('payload'));

        $environment=app()->environment();
        app()->instance('env','local');
        try {
            $page=$this->get(route('gaji.permanent',$this->bid->id))->assertOk()->assertHeader('Cache-Control','no-store, private')
                ->assertSee('No. Kad Pengenalan')->assertSee(self::IC_DIGITS)->assertDontSee('Pratonton');
            if (getenv('ABM_UI_CAPTURE')==='1') {
                $dir=storage_path('app/ui-qa');if(!is_dir($dir))mkdir($dir,0775,true);
                $html=preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+3600).'"',$page->getContent());
                file_put_contents($dir.'/payroll-identity.html',str_replace('http://localhost','http://127.0.0.1:4173',$html));
                foreach (['abm.js','abm.css','abm-money.js','anggaran-grid.css','gaji-calculation.js','gaji-preview.js','jata-negara.png'] as $asset) {
                    copy(public_path($asset),$dir.'/'.$asset);
                }
            }
        } finally {
            app()->instance('env',$environment);
        }
    }

    /** Normative pre-release audit probe: selected ASVS v5.0.0-2.3.5. */
    public function test_selected_l3_requires_distinct_submitter_and_finalising_actor(): void
    {
        $this->save($this->legacyDraft(),0)->assertOk()->assertJsonPath('revision',1);
        $hq=Ptj::create(['kod_ptj'=>'41620101','nama'=>'JPNT Sintetik','kategori'=>'JPNT','daerah'=>'Kuala Terengganu']);
        $admin=User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'audit-admin']);
        $admin->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $dual=User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'audit-dual-actor']);
        $this->login($admin);
        // Exercise the actual administrative assignment path rather than granting
        // an impossible combination directly in the probe's database fixture.
        $this->put('/pentadbiran/pengguna/'.$dual->id,[
            'name'=>$dual->name,'email'=>$dual->email,'is_active'=>'1','ptj_id'=>$hq->id,
            'access_revision'=>$dual->fresh()->access_revision,'reason'=>'Synthetic ASVS role scope probe',
            'roles'=>[
                'penyedia_bidaan'=>['enabled'=>'1','rows'=>[['selected'=>'1','ptj_id'=>$this->ptj->id,
                    'aktiviti_kewangan_id'=>$this->activity->id]]],
                'ketua_bidaan'=>['enabled'=>'1','rows'=>[['selected'=>'1','aktiviti_kewangan_id'=>$this->activity->id]]],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2,$dual->penugasanPeranan()->count());
        $this->login($dual);
        $this->postJson(route('bids.submit',$this->bid->id),[
            'semakan'=>$this->bid->fresh()->semakan,'semakan_gaji'=>1,
        ])->assertCreated()->assertJsonPath('versi',1);
        $submitted=DB::table('penghantaran_bidaan')->where('bidaan_id',$this->bid->id)->sole();
        $this->assertSame((int)$dual->id,(int)$submitted->penghantar_id);
        $this->assertSame(StatusBidaan::DalamSemakan,$this->bid->fresh()->status);

        // Official review begins after phase end; reset synthetic session age.
        $this->travelTo(CarbonImmutable::parse('2028-06-01 12:00:00','Asia/Kuala_Lumpur'));
        $this->login($dual);
        $response=$this->postJson(route('reviews.decision',$this->bid->id),[
            'versi'=>1,'semakan'=>$this->bid->fresh()->semakan,'tindakan'=>'muktamad','sahkan'=>'1',
        ]);
        $decisions=DB::table('keputusan_bidaan')->where('penghantaran_id',$submitted->id)->where('tindakan','muktamad');
        $sameActor=$decisions->where('pelaku_id',$dual->id)->exists();
        $audit=DB::table('rekod_audit')->where('tindakan','bid.review.muktamad')
            ->where('pelaku_id',$dual->id)->count();
        $this->assertFalse($sameActor,sprintf(
            'Selected ASVS V2.3.5: actual mixed-role actor submitted and finalised own synthetic bid; HTTP %d, final state %s, same-actor finalisation audit count %d.',
            $response->getStatusCode(),$this->bid->fresh()->status->value,$audit));
        $response->assertForbidden();
        $this->assertDatabaseMissing('keputusan_bidaan',['penghantaran_id'=>$submitted->id,'tindakan'=>'muktamad']);
        $this->assertSame(0,$audit);
        $this->assertSame(StatusBidaan::DalamSemakan,$this->bid->fresh()->status);
        $this->assertSame($submitted->snapshot,DB::table('penghantaran_bidaan')->where('id',$submitted->id)->value('snapshot'));

        // Distinct eligible reviewer is the positive control if denial succeeds.
        $reviewer=User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'audit-distinct-reviewer']);
        $reviewer->penugasanPeranan()->create(['peranan'=>Peranan::KetuaBidaan,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->login($reviewer);
        $this->postJson(route('reviews.decision',$this->bid->id),[
            'versi'=>1,'semakan'=>$this->bid->fresh()->semakan,'tindakan'=>'muktamad','sahkan'=>'1',
        ])->assertRedirect();
        $this->assertDatabaseHas('keputusan_bidaan',['penghantaran_id'=>$submitted->id,'pelaku_id'=>$reviewer->id,'tindakan'=>'muktamad']);
        $this->assertSame(StatusBidaan::Muktamad,$this->bid->fresh()->status);
    }

    public function test_identity_is_sealed_but_not_disclosed_in_review_reports_or_excel(): void
    {
        $draft=$this->legacyDraft();$draft['wizard'][0]['no_kp']=self::IC_FORMATTED;
        $this->save($draft,0)->assertOk()->assertJsonPath('revision',1);
        $this->postJson(route('bids.submit',$this->bid->id),['semakan'=>$this->bid->fresh()->semakan,'semakan_gaji'=>1])
            ->assertCreated()->assertJsonPath('versi',1);
        $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$this->bid->id)->sole();
        $this->assertStringNotContainsString(self::IC_DIGITS,$submission->snapshot);
        $snapshot=json_decode(Crypt::decryptString($submission->snapshot),true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(self::IC_DIGITS,$snapshot['gaji']['workplaces'][$this->school->id]['wizard'][0]['no_kp']);
        $this->assertArrayNotHasKey('no_kp',$snapshot['gaji']['workplaces'][$this->school->id]['wizard'][1]);
        $this->assertArrayHasKey('ekstrak',$snapshot);
        $this->assertStringNotContainsString(self::IC_DIGITS,json_encode($snapshot['ekstrak']['payroll'],JSON_THROW_ON_ERROR));

        $reviewer=$this->user(Peranan::PenyeliaBidaan);
        $this->login($reviewer);
        $salaryEstimate=$this->bid->anggaran()->where('rujukan_os_id',$this->salary->id)->sole();
        $this->get(route('reviews.show',['bid'=>$this->bid->id,'anggaran'=>$salaryEstimate->id]))->assertOk()
            ->assertSee('PEGAWAI SINTETIK')->assertDontSee(self::IC_DIGITS)->assertDontSee(self::IC_FORMATTED)->assertDontSee('No. Kad Pengenalan');
        $this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id]))->assertOk()->assertDontSee(self::IC_DIGITS)->assertDontSee(self::IC_FORMATTED);
        $service=app(RumusanPdf::class);
        $candidate=$service->candidates($reviewer,$this->cycle,'semasa')[$this->bid->id];
        $report=$service->generate($reviewer,$candidate,'semasa',[(string)$this->salary->id],'');
        $html=view('abm.pdf.rumusan',$report+['cycle'=>$this->cycle])->render();
        $this->assertStringNotContainsString(self::IC_DIGITS,$html);
        $this->assertStringNotContainsString(self::IC_FORMATTED,$html);
        $this->assertStringNotContainsString('No. Kad Pengenalan',$html);

        $file=$this->post(route('exports.download'),['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'os',
            'os_ids'=>[$this->salary->id]])->assertOk();
        $path=$file->baseResponse->getFile()->getPathname();
        try {
            $reader=new Reader;$reader->open($path);
            $sheets=[];
            foreach($reader->getSheetIterator() as $sheet) {
                $rows=[];foreach($sheet->getRowIterator() as $row)$rows[]=$row->toArray();
                $sheets[$sheet->getName()]=$rows;
            }
            $reader->close();
            $this->assertSame([EkstrakWorkbook::SUMMARY,EkstrakWorkbook::PAYROLL],array_keys($sheets));
            $this->assertSame('Nama',$sheets[EkstrakWorkbook::PAYROLL][0][8]);
            $this->assertSame('Gred',$sheets[EkstrakWorkbook::PAYROLL][0][9]);
            $this->assertSame('PEGAWAI SINTETIK',$sheets[EkstrakWorkbook::PAYROLL][1][8]);
            $all=json_encode($sheets,JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString(self::IC_DIGITS,$all);
            $this->assertStringNotContainsString(self::IC_FORMATTED,$all);
        } finally {
            @unlink($path);
        }
        $this->assertSame($submission->snapshot,DB::table('penghantaran_bidaan')->where('id',$submission->id)->value('snapshot'));
    }
}
