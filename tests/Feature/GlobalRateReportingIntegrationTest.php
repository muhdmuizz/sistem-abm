<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\KodAktiviti;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\EkstrakWorkbook;
use App\Services\KonteksEkstrakBidaan;
use App\Services\PerbelanjaanColumns;
use App\Services\RujukanKadarBerkongsi;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Cross-surface regression using isolated synthetic bids and sealed final versions. */
final class GlobalRateReportingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private AktivitiKewangan $activity;
    private RujukanOs $os;

    public function test_global_mystep_publication_reconciles_live_reporting_and_preserves_final_workbooks(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00', 'Asia/Kuala_Lumpur'));
        $hq = Ptj::create(['kod_ptj'=>'REPORT01','nama'=>'JPNT Ujian Sintetik','kategori'=>'JPNT']);
        $other = Ptj::create(['kod_ptj'=>'REPORT02','nama'=>'PPD Ujian Sintetik','kategori'=>'PPD']);
        $this->admin = User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'global-reporting-test']);
        $this->admin->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($this->admin->fresh())->withSession([
            'abm_access_revision'=>$this->admin->fresh()->access_revision,
            'abm_authenticated_at'=>now()->timestamp,
            'abm_last_activity'=>now()->timestamp,
        ]);
        $this->activity = AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $this->os = RujukanOs::create(['kod_objek'=>'29000','butiran_perbelanjaan'=>'MySTEP']);
        $code = KodAktiviti::create(['kod_aktiviti'=>'010812','aktiviti_kewangan_id'=>$this->activity->id]);
        PemetaanOs::create(['aktiviti_kewangan_id'=>$this->activity->id,'rujukan_os_id'=>$this->os->id,
            'kod_aktiviti_id'=>$code->id,'singkatan_sumber'=>'PPN','butiran_asal'=>$this->os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        foreach (['JPNT','PPD'] as $category) {
            foreach ([null,$this->os->id] as $id) {
                TetapanAksesPtj::create(['kategori_ptj'=>$category,'aktiviti_kewangan_id'=>$this->activity->id,
                    'rujukan_os_id'=>$id,'dibenarkan'=>true]);
            }
        }

        $a = $this->cycle(2028);
        $b = $this->cycle(2029);
        [$draft,$draftRow] = $this->bid($a,$hq,false);
        [$finalA,$finalRowA,$sealedA] = $this->bid($a,$other,true);
        [$finalB,$finalRowB,$sealedB] = $this->bid($b,$hq,true);
        $sourceBytes = collect([$draftRow,$finalRowA,$finalRowB])->mapWithKeys(
            fn ($row) => [$row->id=>$row->fresh()->getRawOriginal('data_sumber')]
        )->all();

        $this->assertMystepTotal($draft,'7915.05');
        $this->assertAnalysis($a,'semasa','15830.10','7915.05');
        $this->assertAnalysis($b,'semasa','7915.05','7915.05');

        $input = ['padanan'=>hash('sha256','Setaraf Ijazah Sarjana Muda'),'kadar'=>'2982.65','alasan'=>'Ujian rujukan global sintetik'];
        $preview = $this->post(route('os-rates.preview',['kitaran'=>0,'os'=>$this->os->id]),$input)->assertOk();
        $this->assertCount(2,$preview->viewData('result')['cycles']);
        $this->assertCount(3,$preview->viewData('result')['changes']);
        $this->assertSame('3098.70',$preview->viewData('result')['totals']['delta']);
        $this->post(route('os-rates.publish',['kitaran'=>0,'os'=>$this->os->id]),
            ['confirmation'=>$preview->viewData('confirmation')])->assertRedirect();

        $this->assertMystepTotal($draft,'8947.95');
        foreach ([$finalA,$finalB] as $bid) {
            $review = $this->get(route('reviews.show',$bid->id))->assertOk();
            $this->assertAmount('8947.95',$review->viewData('currentTotal'));
            $this->assertAmount('7915.05',$review->viewData('total'));
        }
        $this->assertAnalysis($a,'semasa','17895.90','7915.05');
        $this->assertAnalysis($a,'muktamad','17895.90','7915.05');
        $this->assertAnalysis($b,'semasa','8947.95','7915.05');
        $this->assertAnalysis($b,'muktamad','8947.95','7915.05');

        $allSheets = [EkstrakWorkbook::SUMMARY,EkstrakWorkbook::PAYROLL,EkstrakWorkbook::PROGRAMMES,EkstrakWorkbook::EXPENSES];
        $expenseSheets = [EkstrakWorkbook::PROGRAMMES,EkstrakWorkbook::EXPENSES];
        foreach ([
            [$a,'semasa','keseluruhan',$allSheets,2,'17895.90'],
            [$a,'muktamad','keseluruhan',$allSheets,1,'7915.05'],
            [$b,'semasa','os',$expenseSheets,1,'8947.95'],
            [$b,'muktamad','os',$expenseSheets,1,'7915.05'],
        ] as [$cycle,$perspective,$scope,$expectedSheets,$expectedCount,$expectedAmount]) {
            $sheets = $this->workbook($cycle,$perspective,$scope);
            $this->assertSame($expectedSheets,array_keys($sheets));
            $rows = $sheets[EkstrakWorkbook::EXPENSES];
            $this->assertSame(PerbelanjaanColumns::HEADERS,array_shift($rows));
            $this->assertCount($expectedCount,$rows);
            $sum = BigDecimal::zero();
            foreach ($rows as $row) {
                $sum = $sum->plus(BigDecimal::of((string)$row[26]));
            }
            $this->assertAmount($expectedAmount,$sum);
        }

        foreach ([$draftRow,$finalRowA,$finalRowB] as $row) {
            $this->assertSame($sourceBytes[$row->id],$row->fresh()->getRawOriginal('data_sumber'));
        }
        foreach ([$finalA->id=>$sealedA,$finalB->id=>$sealedB] as $bidId=>$sealed) {
            $this->assertSame($sealed,DB::table('penghantaran_bidaan')->where('bidaan_id',$bidId)->value('snapshot'));
        }
    }

    private function cycle(int $year): Kitaran
    {
        $cycle = Kitaran::create(['tahun'=>$year]);
        $phase = Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>$year,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>'2027-06-01','tarikh_tamat'=>'2027-07-31','jenis_skop'=>'global','dibuka'=>true,
            'pernah_dibuka'=>true,'semakan'=>0]);
        $phase->skop()->create(['jenis_skop'=>'global']);
        return $cycle;
    }

    private function bid(Kitaran $cycle, Ptj $ptj, bool $final): array
    {
        $place = TempatBertugas::firstOrCreate(['ptj_id'=>$ptj->id,'nama'=>'Pejabat Ujian Sintetik'],['jenis'=>'sektor']);
        $bid = Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$this->activity->id,
            'diaktifkan'=>true,'semakan'=>1,'status'=>$final ? StatusBidaan::Muktamad : StatusBidaan::DalamPenyediaan]);
        $estimate = Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$ptj->id,'rujukan_os_id'=>$this->os->id,'diaktifkan'=>true,'semakan'=>1]);
        $definition = app(RujukanKadarBerkongsi::class)->forCycle('mystep',$cycle->tahun,$cycle->id);
        $source = $definition->source(['kategori1'=>$definition->categories()[0],'tujuan'=>$definition->purposes()[0],
            'kategori2'=>'Setaraf Ijazah Sarjana Muda','tarikh_mula'=>$cycle->tahun.'-01-01',
            'tarikh_tamat'=>$cycle->tahun.'-03-31','bil_unit'=>'1']);
        $row = $estimate->butiran()->forceCreate(['ptj_id'=>$ptj->id,'tempat_bertugas_id'=>$place->id,'data_sumber'=>$source,'semakan'=>1]);
        if (!$final) {
            return [$bid,$row];
        }

        $snapshot = ['bidaan'=>['id'=>$bid->id,'semakan'=>1,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$this->activity->id,
            'kitaran_id'=>$cycle->id],'gaji'=>null,'anggaran'=>[['id'=>$estimate->id,'rujukan_os_id'=>$this->os->id,
            'kod_os'=>'29000','tajuk_os'=>'MySTEP','amaun_gaji'=>null,'butiran'=>[['id'=>$row->id,
                'tempat_bertugas_id'=>$place->id,'program_aktiviti_id'=>null,'semakan'=>1,'data_sumber'=>(array)$source,
                'hasil'=>[['turutan'=>1,'amaun'=>'7915.05','data_output'=>[]]]]]]]];
        $snapshot['ekstrak'] = app(KonteksEkstrakBidaan::class)->freeze($bid,$snapshot);
        $sealed = Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
        $submission = DB::table('penghantaran_bidaan')->insertGetId(['bidaan_id'=>$bid->id,'penghantar_id'=>$this->admin->id,
            'versi'=>1,'dihantar_pada'=>now(),'snapshot'=>$sealed]);
        DB::table('keputusan_bidaan')->insert(['penghantaran_id'=>$submission,'pelaku_id'=>$this->admin->id,
            'tindakan'=>'muktamad','berlaku_pada'=>now()]);
        return [$bid,$row,$sealed];
    }

    private function assertMystepTotal(Bidaan $bid, string $expected): void
    {
        $view = $this->get(route('mystep.show',$bid->id))->assertOk();
        $this->assertAmount($expected,$view->viewData('summary')['total']);
    }

    private function assertAnalysis(Kitaran $cycle, string $perspective, string $current, string $final): void
    {
        $view = $this->get(route('analysis.index',['kitaran_id'=>$cycle->id,'paparan'=>$perspective]))->assertOk();
        $report = $view->viewData('report');
        $selected = $perspective === 'semasa' ? $current : $final;
        $this->assertAmount($current,$report['rows']['29000']['semasa']);
        $this->assertAmount($final,$report['rows']['29000']['muktamad']);
        $this->assertAmount($selected,$report['rows']['29000']['selected']);
        $this->assertAmount($selected,$report['total']['selected']);
    }

    private function assertAmount(string $expected, mixed $actual): void
    {
        $this->assertTrue(BigDecimal::of((string)$actual)->isEqualTo($expected),"Expected RM {$expected}, received {$actual}");
    }

    private function workbook(Kitaran $cycle, string $perspective, string $scope): array
    {
        $filters = ['kitaran_id'=>$cycle->id,'paparan'=>$perspective,'skop'=>$scope,'alasan'=>'Ujian sintetik'];
        if ($scope === 'os') {
            $filters['os_ids'] = [$this->os->id];
        }
        $response = $this->post(route('exports.download'),$filters)->assertOk();
        $this->assertStringContainsString('private',$response->headers->get('Cache-Control'));
        $path = $response->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        try {
            $reader->open($path);
            $result = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $rows = [];
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
                $result[$sheet->getName()] = $rows;
            }
            $reader->close();
            return $result;
        } finally {
            @unlink($path);
        }
    }
}
