<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\ButiranAnggaran;
use App\Models\Kitaran;
use App\Models\KodAktiviti;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\DefinisiPerhubunganUtiliti;
use App\Services\EkstrakWorkbook;
use App\Services\KonteksEkstrakBidaan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

final class EkstrakExcelTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private Ptj $hq;
    private Ptj $foreign;
    private AktivitiKewangan $activity;
    private Kitaran $cycle;
    private RujukanOs $utility;
    private RujukanOs $salary;
    private TempatBertugas $place;
    private TempatBertugas $otherPlace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hq=Ptj::create(['kod_ptj'=>'41620101','nama'=>'JPNT Ujian','kategori'=>'JPNT','daerah'=>'Kuala Terengganu']);
        $this->foreign=Ptj::create(['kod_ptj'=>'41620201','nama'=>'PPD Luar Skop','kategori'=>'PPD']);
        $this->activity=AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $code=KodAktiviti::create(['kod_aktiviti'=>'010801','aktiviti_kewangan_id'=>$this->activity->id]);
        $this->cycle=Kitaran::create(['tahun'=>2028]);
        $this->utility=RujukanOs::create(['kod_objek'=>'23000','butiran_perbelanjaan'=>'Perhubungan dan Utiliti']);
        $this->salary=RujukanOs::create(['kod_objek'=>'11000','butiran_perbelanjaan'=>'Gaji dan Upahan']);
        foreach([$this->utility,$this->salary] as $os)PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        foreach([null,$this->utility->id,$this->salary->id] as $id)TetapanAksesPtj::create(['kategori_ptj'=>'JPNT','aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$id,'dibenarkan'=>true]);
        $this->place=TempatBertugas::create(['ptj_id'=>$this->hq->id,'nama'=>'Sektor Ujian','jenis'=>'sektor']);
        $this->otherPlace=TempatBertugas::create(['ptj_id'=>$this->hq->id,'nama'=>'Sektor Luar Skop','jenis'=>'sektor']);
        $this->admin=$this->actor(Peranan::Superadmin);
    }

    private function actor(Peranan $role,array $scope=[]): User
    {
        $user=User::factory()->create(['is_active'=>true,'ptj_id'=>$this->hq->id,'tempat_bertugas_id'=>$this->place->id,'google_subject'=>'eksport-'.$role->value.'-'.uniqid()]);
        $user->penugasanPeranan()->create(['peranan'=>$role]+$scope);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
        return $user;
    }

    private function bid(Ptj $ptj): Bidaan
    {
        return Bidaan::forceCreate(['kitaran_id'=>$this->cycle->id,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$this->activity->id,'diaktifkan'=>true,'semakan'=>5,'status'=>StatusBidaan::DalamPenyediaan]);
    }

    private function graph(): array
    {
        $bid=$this->bid($this->hq);
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$this->hq->id,'rujukan_os_id'=>$this->utility->id,'diaktifkan'=>true]);
        $source=ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$this->hq->id,'tempat_bertugas_id'=>$this->place->id,
            'data_sumber'=>app(DefinisiPerhubunganUtiliti::class)->source(['kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>'100'])]);
        $second=ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$this->hq->id,'tempat_bertugas_id'=>$this->otherPlace->id,
            'data_sumber'=>app(DefinisiPerhubunganUtiliti::class)->source(['kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>'200'])]);
        return [$bid,$estimate,$source,$second];
    }

    private function workbook(array $filters): array
    {
        $response=$this->post(route('exports.download'),$filters+['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'keseluruhan','alasan'=>'Ujian sintetik']);
        $response->assertOk();$this->assertStringContainsString('private',$response->headers->get('Cache-Control'));
        $path=$response->baseResponse->getFile()->getPathname();
        try {
            $reader=new Reader;$reader->open($path);$result=[];
            foreach($reader->getSheetIterator() as $sheet) {
                $rows=[]; foreach($sheet->getRowIterator() as $row)$rows[]=$row->toArray();$result[$sheet->getName()]=$rows;
            }
            $reader->close();
            return $result;
        } finally { @unlink($path); }
    }

    public function test_actual_consolidated_and_selected_workbooks_use_canonical_data_and_reconcile(): void
    {
        [$bid,$estimate]=$this->graph();
        $salary=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$this->salary->id,'diaktifkan'=>true]);
        $id='a1fe6ca1-9f2a-4bd4-a8f0-72ed29c8ce0d';
        $work=['jik'=>[['AKAUNTAN',1,1,$id]],'wizard'=>[['position'=>'AKAUNTAN','vacant'=>false,'fields'=>['=Nama Ujian','5000','WA9','4','ITP',null,'100.05','BISH'],'other'=>[],'jikId'=>$id]],'ketua'=>null];
        DB::table('draf_gaji_emolumen')->insert(['bidaan_id'=>$bid->id,'revision'=>1,'payload'=>Crypt::encryptString(json_encode(['default'=>$work,'totals'=>['default'=>['os11000'=>'62025.00']]],JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('hasil_gaji_anggaran')->insert(['anggaran_id'=>$salary->id,'semakan_draf'=>1,'amaun'=>'62025.00']);
        $page=$this->get(route('exports.index',['kitaran_id'=>$this->cycle->id]))->assertOk()->assertViewHas('canExportAll',true)->assertSee('Ekstrak Excel')->assertSee('button primary export-excel',false)->assertSee('Keseluruhan Data')->assertSee('Kitaran ABM 2028')->assertDontSee('Kitaran belum ditetapkan');
        if(getenv('ABM_UI_CAPTURE')==='1'){
            $dir=storage_path('app/ui-qa');if(!is_dir($dir))mkdir($dir,0775,true);
            file_put_contents($dir.'/excel-export.html',preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$page->getContent())));
        }
        $sheets=$this->workbook([]);
        $this->assertSame([EkstrakWorkbook::SUMMARY,EkstrakWorkbook::PAYROLL,EkstrakWorkbook::PROGRAMMES,EkstrakWorkbook::EXPENSES],array_keys($sheets));
        $this->assertEquals(62025,$sheets[EkstrakWorkbook::SUMMARY][1][10]);
        $this->assertEquals(62025,$sheets[EkstrakWorkbook::PAYROLL][1][19]);
        $this->assertSame('=Nama Ujian',$sheets[EkstrakWorkbook::PAYROLL][1][8]);
        $this->assertEquals(1200,$sheets[EkstrakWorkbook::EXPENSES][1][26]);
        $this->assertEquals(2400,$sheets[EkstrakWorkbook::EXPENSES][2][26]);
        $selected=$this->workbook(['skop'=>'os','os_ids'=>[$this->utility->id]]);
        $this->assertSame([EkstrakWorkbook::PROGRAMMES,EkstrakWorkbook::EXPENSES],array_keys($selected));
        $pay=$this->workbook(['skop'=>'os','os_ids'=>[$this->salary->id]]);
        $this->assertSame([EkstrakWorkbook::SUMMARY,EkstrakWorkbook::PAYROLL],array_keys($pay));
        $this->assertSame('',(string)$pay[EkstrakWorkbook::PAYROLL][1][32]);
        $this->assertDatabaseCount('hasil_pengiraan',0);
        $this->assertDatabaseCount('penghantaran_bidaan',0);
        $this->assertSame(3,DB::table('rekod_audit')->where('tindakan','export.xlsx_generated')->count());
    }

    public function test_programme_only_exports_one_authorised_sheet_without_payroll_access_and_inherits_categories(): void
    {
        [$bid]=$this->graph();$foreign=$this->bid($this->foreign);
        $os=RujukanOs::create(['kod_objek'=>'24000','butiran_perbelanjaan'=>'Sewaan']);
        $code=KodAktiviti::where('kod_aktiviti','010801')->where('aktiviti_kewangan_id',$this->activity->id)->firstOrFail();
        PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>'Sewaan','status_sumber'=>'Aktif']);
        TetapanAksesPtj::create(['kategori_ptj'=>'JPNT','aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'dibenarkan'=>true]);
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$os->id,'diaktifkan'=>true]);
        $salary=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$this->salary->id,'diaktifkan'=>true]);
        // A programme-only extract must not even attempt to decrypt a payroll payload.
        DB::table('draf_gaji_emolumen')->insert(['bidaan_id'=>$bid->id,'revision'=>1,'payload'=>'not-a-payroll-cipher','created_at'=>now(),'updated_at'=>now()]);
        DB::table('hasil_gaji_anggaran')->insert(['anggaran_id'=>$salary->id,'semakan_draf'=>1,'amaun'=>'1000.00']);
        $this->seed(\Database\Seeders\RpmReferenceSeeder::class);
        $initiative=\App\Models\PrakarsaRpm::firstOrFail();$strategy=\App\Models\StrategiRpm::findOrFail($initiative->strategi_id);
        $programmeBase=['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'kitaran_id'=>$bid->kitaran_id,'tahun_kitaran'=>2028,
            'tempat_bertugas_id'=>$this->place->id,'teras_strategik_id'=>$strategy->teras_strategik_id,'strategi_id'=>$strategy->id,
            'prakarsa_id'=>$initiative->id,'created_by'=>$this->admin->id,'kategori'=>'Mesyuarat','peringkat'=>'Negeri','kaedah'=>'Bukan Pakej',
            'tarikh_mula'=>'2028-03-04','tarikh_tamat'=>'2028-03-05'];
        foreach(['Umum','Sukan','Kokurikulum'] as $kind) {
            $programme=\App\Models\ProgramAktiviti::forceCreate($programmeBase+['nama'=>'Program '.$kind,'jenis'=>$kind,'os_terpilih'=>[$os->id]]);
            ButiranAnggaran::forceCreate(['anggaran_id'=>$estimate->id,'ptj_id'=>$bid->ptj_id,'tempat_bertugas_id'=>$this->place->id,
                'program_aktiviti_id'=>$programme->id,'data_sumber'=>(new \App\Services\DefinisiSewaanUmum(2028))->source([
                    'tujuan'=>$programme->nama,'kategori1'=>'Tidak Berkontrak','kategori2'=>'Pelbagai','kategori3'=>'Dewan (Venue)',
                    'tarikh_mula'=>'2028-03-04','tarikh_tamat'=>'2028-03-05','bil_unit'=>'2','kadar'=>'100'])]);
        }
        \App\Models\ProgramAktiviti::forceCreate($programmeBase+['nama'=>'Program tanpa OS','jenis'=>'Umum','os_terpilih'=>[]]);
        $this->get(route('exports.index',['kitaran_id'=>$this->cycle->id]))->assertOk()->assertSee('Program/Aktiviti sahaja');
        $common=['skop'=>'program','kitaran_id'=>$this->cycle->id,'paparan'=>'semasa'];
        $this->postJson(route('exports.download'),$common)->assertUnprocessable()->assertJsonValidationErrors('bidaan_ids');
        $file=$this->workbook($common+['bidaan_ids'=>[$bid->id],'alasan'=>'']);
        $this->assertSame([EkstrakWorkbook::PROGRAMMES],array_keys($file));
        $this->assertCount(5,$file[EkstrakWorkbook::PROGRAMMES]);
        $this->assertSame('Program tanpa OS',$file[EkstrakWorkbook::PROGRAMMES][4][8]);
        foreach(['Umum','Sukan','Kokurikulum'] as $index=>$kind) {
            $row=$file[EkstrakWorkbook::PROGRAMMES][$index+1];
            $this->assertSame('Program '.$kind,$row[8]);
            $this->assertEquals(200,$row[20]);
        }
        $this->assertSame('',(string)($file[EkstrakWorkbook::PROGRAMMES][4][20]??''));
        $this->actor(Peranan::PenolongPenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->postJson(route('exports.download'),$common+['bidaan_ids'=>[$foreign->id]])->assertForbidden();
        $this->assertCount(5,$this->workbook($common+['bidaan_ids'=>[$bid->id]])[EkstrakWorkbook::PROGRAMMES]);
        $expense=$this->workbook(['skop'=>'os','os_ids'=>[$os->id]])[EkstrakWorkbook::EXPENSES];
        $this->assertSame(['Umum','Sukan','Kokurikulum'],array_column(array_slice($expense,1),28));
        $this->assertSame(array_fill(0,3,$this->activity->nama),array_column(array_slice($expense,1),27));
        $utility=$this->workbook(['skop'=>'os','os_ids'=>[$this->utility->id]])[EkstrakWorkbook::EXPENSES];
        $this->assertSame($this->activity->nama,$utility[1][27]);
        $this->assertSame('',(string)($utility[1][28]??''));

        // Preserve the category actually sealed with a final programme, not a later edited reference.
        $snapshot=['bidaan'=>['id'=>$bid->id,'kitaran_id'=>$bid->kitaran_id,'ptj_id'=>$bid->ptj_id,
            'aktiviti_kewangan_id'=>$bid->aktiviti_kewangan_id,'semakan'=>5],'gaji'=>null,'anggaran'=>[[
                'id'=>$estimate->id,'rujukan_os_id'=>$os->id,'kod_os'=>'24000','tajuk_os'=>'Sewaan','amaun_gaji'=>null,
                'butiran'=>$estimate->butiran()->orderBy('id')->get()->map(fn($source)=>[
                    'id'=>$source->id,'tempat_bertugas_id'=>$source->tempat_bertugas_id,'program_aktiviti_id'=>$source->program_aktiviti_id,
                    'semakan'=>$source->semakan,'data_sumber'=>(array)$source->data_sumber,
                    'hasil'=>[['turutan'=>1,'amaun'=>'200','data_output'=>[]]]])->all(),
            ]]];
        $snapshot['ekstrak']=app(KonteksEkstrakBidaan::class)->freeze($bid,$snapshot);
        $cipher=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
        $submission=DB::table('penghantaran_bidaan')->insertGetId(['bidaan_id'=>$bid->id,'penghantar_id'=>$this->admin->id,
            'versi'=>1,'dihantar_pada'=>now(),'snapshot'=>$cipher]);
        DB::table('keputusan_bidaan')->insert(['penghantaran_id'=>$submission,'pelaku_id'=>$this->admin->id,'tindakan'=>'muktamad','berlaku_pada'=>now()]);
        \App\Models\ProgramAktiviti::where('bidaan_id',$bid->id)->where('jenis','Sukan')->update(['jenis'=>'Umum','nama'=>'Nama Baharu']);
        $originalActivity=$this->activity->nama;$this->activity->update(['nama'=>'Aktiviti Baharu']);
        // Export downloads are limited to five per minute per actor. The final-view checks
        // represent a later request, not a reason to disable the actual throttle in tests.
        $this->travel(61)->seconds();
        $final=$this->workbook(['skop'=>'program','paparan'=>'muktamad','bidaan_ids'=>[$bid->id]]);
        $this->assertSame([EkstrakWorkbook::PROGRAMMES],array_keys($final));
        $this->assertSame('Program Sukan',$final[EkstrakWorkbook::PROGRAMMES][2][8]);
        $this->assertSame('Sukan',$final[EkstrakWorkbook::PROGRAMMES][2][12]);
        foreach(['Umum','Sukan','Kokurikulum'] as $index=>$kind) {
            $row=$final[EkstrakWorkbook::PROGRAMMES][$index+1];
            $this->assertSame('Program '.$kind,$row[8]);
            $this->assertEquals(200,$row[20]);
        }
        $this->assertSame('',(string)($final[EkstrakWorkbook::PROGRAMMES][4][20]??''));
        $expenseFinal=$this->workbook(['skop'=>'os','paparan'=>'muktamad','os_ids'=>[$os->id]])[EkstrakWorkbook::EXPENSES];
        $this->assertSame(['Umum','Sukan','Kokurikulum'],array_column(array_slice($expenseFinal,1),28));
        $this->assertSame(array_fill(0,3,$originalActivity),array_column(array_slice($expenseFinal,1),27));
        $this->assertSame($cipher,DB::table('penghantaran_bidaan')->where('id',$submission)->value('snapshot'));
        $this->assertDatabaseCount('hasil_pengiraan',0);
    }

    public function test_final_uses_latest_actual_final_snapshot_not_live_draft_or_later_submission(): void
    {
        [$bid,$estimate,$source]=$this->graph();
        $sealed=[];
        foreach([1=>6,2=>8,3=>9] as $version=>$months) {
            $data=(array)app(DefinisiPerhubunganUtiliti::class)->source(['kategori1'=>'Bukan Pukal','kategori2'=>'Air','kadar'=>'100','bil_bulan'=>$months]);
            $snapshot=['bidaan'=>['id'=>$bid->id,'semakan'=>1,'ptj_id'=>$bid->ptj_id,'aktiviti_kewangan_id'=>$bid->aktiviti_kewangan_id,'kitaran_id'=>$bid->kitaran_id],
                'gaji'=>null,'anggaran'=>[['id'=>$estimate->id,'rujukan_os_id'=>$this->utility->id,'kod_os'=>'23000','tajuk_os'=>'Perhubungan dan Utiliti',
                'amaun_gaji'=>null,'butiran'=>[['id'=>$source->id,'tempat_bertugas_id'=>$this->place->id,'program_aktiviti_id'=>null,'semakan'=>0,
                'data_sumber'=>$data,'hasil'=>[['turutan'=>1,'amaun'=>(string)($months*100),'data_output'=>[]]]]]]]];
            // Older versions lack the export context; newer ones freeze it once.
            if($version===2)$snapshot['ekstrak']=app(KonteksEkstrakBidaan::class)->freeze($bid,$snapshot);
            $sealed[$version]=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
            $sub=DB::table('penghantaran_bidaan')->insertGetId(['bidaan_id'=>$bid->id,'penghantar_id'=>$this->admin->id,'versi'=>$version,'dihantar_pada'=>now(),'snapshot'=>$sealed[$version]]);
            if($version<3)DB::table('keputusan_bidaan')->insert(['penghantaran_id'=>$sub,'pelaku_id'=>$this->admin->id,'tindakan'=>'muktamad','berlaku_pada'=>now()]);
        }
        $final=$this->workbook(['paparan'=>'muktamad','skop'=>'bidaan','bidaan_ids'=>[$bid->id]]);
        $this->assertCount(2,$final[EkstrakWorkbook::EXPENSES]);$this->assertEquals(800,$final[EkstrakWorkbook::EXPENSES][1][26]);
        $summary=app(\App\Services\RumusanPdf::class);
        $candidate=$summary->candidates($this->admin,$this->cycle,'muktamad')[$bid->id];
        $report=$summary->generate($this->admin,$candidate,'muktamad',[(string)$this->utility->id],'');
        $this->assertSame('800',(string)$report['sections'][0]['summary']['total']);
        $pdf=$this->post(route('reports.pdf'),['jenis'=>'rumusan','kitaran_id'=>$this->cycle->id,'paparan'=>'muktamad','bidaan_id'=>$bid->id,'os_ids'=>[$this->utility->id]])->assertOk();
        $this->assertStringStartsWith('%PDF-',$pdf->getContent());
        $this->assertSame($sealed,DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->orderBy('versi')->pluck('snapshot','versi')->all());
    }

    public function test_assistant_can_report_within_own_ptj_activity_but_not_export_all(): void
    {
        [$bid]=$this->graph();$foreign=$this->bid($this->foreign);
        $actor=$this->actor(Peranan::PenolongPenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id]))->assertOk()->assertDontSee('PPD Luar Skop');
        $this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->foreign->id]))->assertForbidden();
        $this->get(route('reports.index',['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->foreign->id]))->assertForbidden();
        $candidates=app(\App\Services\SkopEkstrak::class)->candidates($actor,$this->cycle,'semasa');
        $this->assertArrayNotHasKey($foreign->id,$candidates);
        $this->assertSame(Peranan::PenolongPenyediaBidaan,$candidates[$bid->id]['role']);
        $this->assertFalse($candidates[$bid->id]['payrollDetail']);
        $this->get(route('exports.index',['kitaran_id'=>$this->cycle->id]))->assertOk()->assertViewHas('canExportAll',false);
        $common=['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa'];
        $this->postJson(route('exports.download'),$common+['skop'=>'keseluruhan'])->assertForbidden();
        $this->postJson(route('exports.download'),$common+['skop'=>'bidaan','bidaan_ids'=>[$foreign->id]])->assertForbidden();
        $file=$this->workbook(['skop'=>'bidaan','bidaan_ids'=>[$bid->id]]);
        $this->assertEquals(3600,array_sum(array_column(array_slice($file[EkstrakWorkbook::EXPENSES],1),26)));
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'export.xlsx_generated','peranan'=>'penolong_penyedia_bidaan']);
        $this->post(route('reports.pdf'),$common+['jenis'=>'analisis','ptj_id'=>$this->hq->id])->assertOk();
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'export.pdf_generated','peranan'=>'penolong_penyedia_bidaan']);
        $actor->penugasanPeranan()->create(['peranan'=>Peranan::PemantauBidaan,'ptj_id'=>$this->foreign->id]);
        foreach ([null,$this->utility->id] as $id) TetapanAksesPtj::create(['ptj_id'=>$this->foreign->id,'aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$id,'dibenarkan'=>true]);
        $this->withSession(['abm_access_revision'=>$actor->fresh()->access_revision]);
        $this->get(route('analysis.index',['kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->foreign->id]))->assertOk();
        $this->get(route('reports.index',['jenis'=>'analisis','kitaran_id'=>$this->cycle->id,'ptj_id'=>$this->foreign->id]))->assertForbidden();
        $this->assertArrayNotHasKey($foreign->id,app(\App\Services\SkopEkstrak::class)->candidates($actor,$this->cycle,'semasa'));
    }

    public function test_reason_hint_is_advisory_and_matches_authorised_active_payroll_scope(): void
    {
        [$bid]=$this->graph();
        $other=$this->bid($this->foreign);
        Anggaran::forceCreate(['bidaan_id'=>$other->id,'ptj_id'=>$other->ptj_id,'rujukan_os_id'=>$this->salary->id,'diaktifkan'=>false]);
        $url=route('exports.index',['kitaran_id'=>$this->cycle->id]);
        $this->get($url)->assertOk()->assertViewHas('reasonBidIds',[])
            ->assertViewHas('reasonOsIds',[])->assertViewHas('adminCurrent',true);
        Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$this->salary->id,'diaktifkan'=>true]);
        $this->get($url)->assertOk()->assertViewHas('reasonBidIds',[$bid->id])
            ->assertViewHas('reasonOsIds',[$this->salary->id]);
        $common=['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'os'];
        $this->postJson(route('exports.download'),$common+['os_ids'=>[$this->salary->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('alasan');
        $this->postJson(route('exports.download'),$common+['os_ids'=>[]])
            ->assertUnprocessable()->assertJsonValidationErrors('os_ids');
        $response=$this->post(route('exports.download'),$common+['os_ids'=>[$this->utility->id]]);
        $response->assertOk();
        @unlink($response->baseResponse->getFile()->getPathname());
        $this->get(route('exports.index',['kitaran_id'=>$this->cycle->id,'paparan'=>'muktamad']))
            ->assertOk()->assertViewHas('adminCurrent',false)->assertViewHas('reasonBidIds',[]);
        $this->actor(Peranan::PenyediaAnggaran,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id]);
        $this->get($url)->assertForbidden();
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $this->get($url)->assertOk()->assertViewHas('adminCurrent',false)->assertViewHas('reasonOsIds',[])
            ->assertDontSee('data-export-reason-required',false);
    }

    public function test_scope_validation_and_workplace_level_export_excludes_other_records(): void
    {
        [$bid]=$this->graph();$foreign=$this->bid($this->foreign);
        $this->actor(Peranan::PenyediaAnggaran,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id]);
        $this->get(route('exports.index',['kitaran_id'=>$this->cycle->id]))->assertForbidden();
        $this->postJson(route('exports.download'),['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'os','os_ids'=>[$this->utility->id]])->assertForbidden();
        $this->assertFalse(app(\App\Services\SkopEkstrak::class)->canUse(auth()->user()));
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $page=$this->get(route('exports.index',['kitaran_id'=>$this->cycle->id]))->assertOk()
            ->assertViewHas('canExportAll',false)->assertDontSee('PPD Luar Skop')->assertDontSee('Keseluruhan Data')
            ->assertSee('Bidaan Lengkap')->assertSee('OS Terpilih');
        if(getenv('ABM_UI_CAPTURE')==='1'){
            $dir=storage_path('app/ui-qa');if(!is_dir($dir))mkdir($dir,0775,true);
            file_put_contents($dir.'/excel-export-nonadmin.html',preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$page->getContent())));
        }
        $this->post(route('exports.download'),['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'bidaan','bidaan_ids'=>[$foreign->id]])->assertForbidden();
        $file=$this->workbook(['skop'=>'os','os_ids'=>[$this->utility->id]]);
        $rows=$file[EkstrakWorkbook::EXPENSES];$this->assertCount(3,$rows);
        $this->assertEquals(3600,array_sum(array_column(array_slice($rows,1),26)));
    }

    public function test_mixed_scope_and_over_limit_export_requests_fail_before_output_or_audit(): void
    {
        [$allowed]=$this->graph();
        $foreign=$this->bid($this->foreign);
        $otherCycle=Kitaran::create(['tahun'=>2029]);
        $otherYear=Bidaan::forceCreate([
            'kitaran_id'=>$otherCycle->id,'ptj_id'=>$this->hq->id,
            'aktiviti_kewangan_id'=>$this->activity->id,'diaktifkan'=>true,'semakan'=>5,
            'status'=>StatusBidaan::DalamPenyediaan,
        ]);
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $url=route('exports.download');
        $base=['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'bidaan'];
        $files=fn()=>collect(glob(storage_path('app/private/abm-xlsx-*'))?:[])->sort()->values()->all();
        $before=$files();
        // Reject the entire selection; a permitted ID must not mask another scope.
        $this->postJson($url,$base+['bidaan_ids'=>[$allowed->id,$foreign->id]])->assertForbidden();
        $this->postJson($url,$base+['bidaan_ids'=>[$allowed->id,$otherYear->id]])->assertForbidden();
        $this->postJson($url,$base+['bidaan_ids'=>[$allowed->id,$allowed->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['bidaan_ids.0','bidaan_ids.1']);
        $this->postJson($url,$base+['bidaan_ids'=>range(1,351)])
            ->assertUnprocessable()->assertJsonValidationErrors('bidaan_ids');
        $this->assertSame($before,$files());
        $this->assertSame(0,DB::table('rekod_audit')->where('tindakan','export.xlsx_generated')->count());
        $this->assertDatabaseCount('hasil_pengiraan',0);
        $this->assertDatabaseCount('penghantaran_bidaan',0);
        $this->assertSame(3,Bidaan::count());
        // Fifth permitted request at the current per-actor throttle limit is a real control.
        $workbook=$this->workbook($base+['bidaan_ids'=>[$allowed->id]]);
        $rows=$workbook[EkstrakWorkbook::EXPENSES];
        $this->assertCount(3,$rows);
        $this->assertEquals(3600,array_sum(array_column(array_slice($rows,1),26)));
        $this->assertSame(1,DB::table('rekod_audit')->where('tindakan','export.xlsx_generated')->count());
        $this->assertSame($before,$files());
    }

    public function test_complete_export_is_denied_to_every_non_superadmin_role_before_export(): void
    {
        [$bid]=$this->graph();
        $common=['kitaran_id'=>$this->cycle->id,'skop'=>'keseluruhan'];
        foreach ([
            [Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]],
            [Peranan::PenyediaAnggaran,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id]],
            [Peranan::PenyeliaBidaan,['aktiviti_kewangan_id'=>$this->activity->id]],
            [Peranan::KetuaBidaan,['aktiviti_kewangan_id'=>$this->activity->id]],
            [Peranan::PemantauBidaan,['ptj_id'=>$this->hq->id]],
        ] as [$role,$scope]) {
            $this->actor($role,$scope);
            $page=$this->get(route('exports.index',['kitaran_id'=>$this->cycle->id]));
            if(in_array($role,[Peranan::PenyediaAnggaran,Peranan::PemantauBidaan],true)) $page->assertForbidden();
            else $page->assertOk()->assertViewHas('canExportAll',false)->assertDontSee('Keseluruhan Data');
            foreach(['semasa','muktamad'] as $perspective) $this->postJson(route('exports.download'),$common+['paparan'=>$perspective])->assertForbidden();
        }
        $this->assertSame(0,DB::table('rekod_audit')->where('tindakan','export.xlsx_generated')->count());
        $this->actor(Peranan::PenyediaAnggaran,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id]);
        $this->postJson(route('exports.download'),['kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','skop'=>'bidaan','bidaan_ids'=>[$bid->id]])->assertForbidden();
        $this->actor(Peranan::PenyediaBidaan,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id]);
        $permitted=$this->workbook(['skop'=>'bidaan','bidaan_ids'=>[$bid->id]]);
        $this->assertEquals(3600,array_sum(array_column(array_slice($permitted[EkstrakWorkbook::EXPENSES],1),26)));
        $this->assertCount(3,$permitted[EkstrakWorkbook::EXPENSES]);
    }

    public function test_rumusan_pdf_draft_scope_reconciliation_and_payroll_reason(): void
    {
        [$bid]=$this->graph();
        $pdfService=app(\App\Services\RumusanPdf::class);
        $candidate=$pdfService->candidates($this->admin,$this->cycle,'semasa')[$bid->id];
        $result=$pdfService->generate($this->admin,$candidate,'semasa',[(string)$this->utility->id],'');
        $this->assertSame('3600',(string)$result['sections'][0]['summary']['total']);
        $this->assertSame('grouped',$result['sections'][0]['kind']);
        $url=route('reports.index',['jenis'=>'rumusan','bidaan_id'=>$bid->id,'kitaran_id'=>$this->cycle->id]);
        $page=$this->get($url)->assertOk()->assertSee('Rumusan OS')->assertSee('Perhubungan dan Utiliti');
        if(getenv('ABM_UI_CAPTURE')==='1') {
            $dir=storage_path('app/ui-qa');
            if(!is_dir($dir))mkdir($dir,0775,true);
            file_put_contents($dir.'/jana-rumusan.html',preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',str_replace('http://localhost','http://127.0.0.1:4173',$page->getContent())));
        }
        $input=['jenis'=>'rumusan','kitaran_id'=>$this->cycle->id,'paparan'=>'semasa','bidaan_id'=>$bid->id,'os_ids'=>[$this->utility->id]];
        $response=$this->post(route('reports.pdf'),$input)->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertStringStartsWith('%PDF-',$response->getContent());
        if(getenv('ABM_UI_CAPTURE')==='1')file_put_contents(storage_path('app/ui-qa/jana-rumusan.pdf'),$response->getContent());
        Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$this->salary->id,'diaktifkan'=>true]);
        $this->postJson(route('reports.pdf'),array_replace($input,['os_ids'=>[$this->salary->id]]))->assertUnprocessable()->assertJsonValidationErrors('alasan');
        $actor=$this->actor(Peranan::PenyediaAnggaran,['ptj_id'=>$this->hq->id,'aktiviti_kewangan_id'=>$this->activity->id,'tempat_bertugas_id'=>$this->place->id]);
        $this->get($url)->assertForbidden();
        $this->postJson(route('reports.pdf'),$input)->assertForbidden();
        $this->postJson(route('reports.pdf'),array_replace($input,['os_ids'=>[999999]]))->assertForbidden();
        $this->assertDatabaseCount('hasil_pengiraan',0);
    }

    public function test_review_roles_can_generate_final_overtime_without_reading_live_programmes(): void
    {
        [$bid]=$this->graph();
        $os=RujukanOs::create(['kod_objek'=>'14000','butiran_perbelanjaan'=>'Bayaran Lebih Masa']);
        $code=KodAktiviti::where('kod_aktiviti','010801')->where('aktiviti_kewangan_id',$this->activity->id)->firstOrFail();
        PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$bid->ptj_id,'rujukan_os_id'=>$os->id,'diaktifkan'=>true]);
        $snapshot=['bidaan'=>['id'=>$bid->id,'kitaran_id'=>$bid->kitaran_id,'ptj_id'=>$bid->ptj_id,
            'aktiviti_kewangan_id'=>$bid->aktiviti_kewangan_id,'semakan'=>1],'gaji'=>null,'anggaran'=>[
            ['id'=>$estimate->id,'rujukan_os_id'=>$os->id,'kod_os'=>'14000','tajuk_os'=>'Bayaran Lebih Masa','amaun_gaji'=>null,
                'butiran'=>[['id'=>999,'tempat_bertugas_id'=>$this->place->id,'program_aktiviti_id'=>null,'semakan'=>0,
                    'data_sumber'=>['definition'=>\App\Services\DefinisiLebihMasa::VERSION,'nama'=>'NAMA SINTETIK TIDAK UNTUK LAPORAN','jam'=>'2','bil_bulan'=>'3'],
                    'hasil'=>[['turutan'=>1,'amaun'=>'445.25','data_output'=>['bil_hari_sebulan'=>'4']]]]]]
        ]];
        $cipher=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
        $sub=DB::table('penghantaran_bidaan')->insertGetId(['bidaan_id'=>$bid->id,'penghantar_id'=>$this->admin->id,'versi'=>1,'dihantar_pada'=>now(),'snapshot'=>$cipher]);
        DB::table('keputusan_bidaan')->insert(['penghantaran_id'=>$sub,'pelaku_id'=>$this->admin->id,'tindakan'=>'muktamad','berlaku_pada'=>now()]);
        foreach([Peranan::PenyeliaBidaan,Peranan::KetuaBidaan] as $role) {
            $actor=$this->actor($role,['aktiviti_kewangan_id'=>$this->activity->id]);
            $service=app(\App\Services\RumusanPdf::class);
            $candidate=$service->candidates($actor,$this->cycle,'muktamad')[$bid->id];
            $report=$service->generate($actor,$candidate,'muktamad',[(string)$os->id],'');
            $this->assertSame('445.25',$report['sections'][0]['summary']['total']);
            $this->assertSame('24',$report['sections'][0]['summary']['hours']);
            $html=view('abm.pdf.rumusan',$report+['cycle'=>$this->cycle])->render();
            $this->assertStringNotContainsString('NAMA SINTETIK TIDAK UNTUK LAPORAN',$html);
            $this->post(route('reports.pdf'),['jenis'=>'rumusan','kitaran_id'=>$this->cycle->id,'paparan'=>'muktamad','bidaan_id'=>$bid->id,'os_ids'=>[$os->id]])->assertOk();
        }
        $this->assertSame($cipher,DB::table('penghantaran_bidaan')->where('id',$sub)->value('snapshot'));
    }

}
