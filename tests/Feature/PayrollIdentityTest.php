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

    public function test_tampered_encrypted_payroll_fails_closed_without_echoing_or_changing_records(): void
    {
        $draft=$this->legacyDraft();$draft['wizard'][0]['no_kp']=self::IC_FORMATTED;
        $this->save($draft,0)->assertOk()->assertJsonPath('revision',1);
        $table=DB::table('draf_gaji_emolumen')->where('bidaan_id',$this->bid->id);
        $original=$table->sole();
        $totals=DB::table('hasil_gaji_anggaran')->orderBy('anggaran_id')->get()->all();
        $auditCount=DB::table('rekod_audit')->where('tindakan','payroll.draft_saved')->count();
        $bidRevision=$this->bid->fresh()->semakan;
        // Synthetic isolated fault injection: corrupt the authentication MAC,
        // not a real key, real payload, production database or stored session.
        $decoded=json_decode(base64_decode($original->payload,true),true,flags:JSON_THROW_ON_ERROR);
        $decoded['mac'][0]=$decoded['mac'][0]==='a'?'b':'a';
        $tampered=base64_encode(json_encode($decoded,JSON_THROW_ON_ERROR));
        $table->update(['payload'=>$tampered]);
        config(['app.debug'=>false]);
        foreach([$this->open(),$this->save($draft,1)] as $response) {
            $response->assertStatus(500)->assertDontSee(self::IC_DIGITS)->assertDontSee(self::IC_FORMATTED)
                ->assertDontSee('PEGAWAI SINTETIK')->assertDontSee('DecryptException')->assertDontSee($tampered);
        }
        $after=DB::table('draf_gaji_emolumen')->where('bidaan_id',$this->bid->id)->sole();
        $this->assertTrue(hash_equals($tampered,$after->payload),'Injected synthetic ciphertext changed unexpectedly');
        $this->assertSame((int)$original->revision,(int)$after->revision);
        $this->assertEquals($totals,DB::table('hasil_gaji_anggaran')->orderBy('anggaran_id')->get()->all());
        $this->assertSame($bidRevision,$this->bid->fresh()->semakan);
        $this->assertSame($auditCount,DB::table('rekod_audit')->where('tindakan','payroll.draft_saved')->count());
        $this->assertDatabaseCount('penghantaran_bidaan',0);
        // Restore only our injected disposable fixture, prove authorised read
        // succeeds again with the original authenticated ciphertext.
        DB::table('draf_gaji_emolumen')->where('bidaan_id',$this->bid->id)->update(['payload'=>$original->payload]);
        $this->open()->assertOk()->assertJsonPath('revision',1)
            ->assertJsonPath('draft.wizard.0.no_kp',self::IC_DIGITS);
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
