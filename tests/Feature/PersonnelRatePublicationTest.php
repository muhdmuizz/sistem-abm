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
use App\Services\BidaanSemasa;
use App\Services\DefinisiFaedah;
use App\Services\RujukanJawatan;
use App\Services\RujukanKadarBerkongsi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonnelRatePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_personnel_reference_reprices_payroll_and_bips_without_rewriting_submissions(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00', 'Asia/Kuala_Lumpur'));
        $cycle = Kitaran::create(['tahun' => 2028]);
        $other = Kitaran::create(['tahun' => 2029]);
        $phase = Fasa::forceCreate(['kitaran_id' => $cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2027-06-01', 'tarikh_tamat' => '2027-07-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $phase->skop()->create(['jenis_skop' => 'global']);
        $activity = AktivitiKewangan::create(['nama' => 'Pengurusan Pentadbiran Negeri', 'singkatan' => 'PPN']);
        $ptj = Ptj::create(['kod_ptj' => 'PERSONEL-HQ', 'nama' => 'JPNT Ujian', 'kategori' => 'JPNT']);
        $user = User::factory()->create(['is_active' => true, 'ptj_id' => $ptj->id, 'google_subject' => 'personnel-fixture']);
        $user->penugasanPeranan()->create(['peranan' => Peranan::PenyediaBidaan, 'ptj_id' => $ptj->id, 'aktiviti_kewangan_id' => $activity->id]);
        $salary = RujukanOs::create(['kod_objek' => '11000', 'butiran_perbelanjaan' => 'Gaji dan Upahan']);
        $benefit = RujukanOs::create(['kod_objek' => '15000', 'butiran_perbelanjaan' => DefinisiFaedah::LABEL]);
        $overtime = RujukanOs::create(['kod_objek' => '14000', 'butiran_perbelanjaan' => 'Bayaran Lebih Masa']);
        $otSource = (new \App\Services\DefinisiLebihMasa(2028))->source(['tujuan' => \App\Services\DefinisiLebihMasa::PURPOSES[0],
            'nama' => 'Pegawai Ujian', 'jawatan' => 'AKAUNTAN', 'gred' => 'WA9', 'jam' => '2', 'kekerapan' => '5', 'bil_bulan' => '12']);
        $code = \App\Models\KodAktiviti::create(['aktiviti_kewangan_id' => $activity->id, 'kod_aktiviti' => '010801']);
        foreach ([$salary, $benefit, $overtime] as $os) {
            \App\Models\PemetaanOs::create(['aktiviti_kewangan_id' => $activity->id, 'rujukan_os_id' => $os->id,
                'kod_aktiviti_id' => $code->id, 'singkatan_sumber' => 'PPN', 'butiran_asal' => $os->butiran_perbelanjaan, 'status_sumber' => 'Aktif']);
        }
        $source = (new DefinisiFaedah)->source(['kategori1' => DefinisiFaedah::BIPS, 'nama' => 'Pegawai Ujian',
            'jawatan' => 'AKAUNTAN', 'gred' => 'WA9']);
        $jikId = '60397387-1b35-44b3-a108-5d3ff5c5a543';
        $workplace = ['jik' => [['AKAUNTAN', 2, 1, $jikId]], 'wizard' => [
            ['position' => 'AKAUNTAN', 'vacant' => false, 'fields' => ['Pegawai Ujian', '5000', 'WA9', '1', null, null, null, null], 'other' => [], 'jikId' => $jikId],
            ['position' => 'AKAUNTAN', 'vacant' => true, 'fields' => [null, null, null, null, null, null, null, null], 'other' => [], 'jikId' => $jikId],
        ], 'ketua' => null];
        $base = app(\App\Services\KiraDrafGaji::class)->kira($workplace, 'Kuala Terengganu');
        $this->assertSame('82740.00', $base['os11000']);
        $rows = [];
        foreach ([StatusBidaan::DalamPenyediaan, StatusBidaan::DalamSemakan, StatusBidaan::Muktamad, StatusBidaan::DalamPenyediaan] as $i => $status) {
            $owner = Ptj::create(['kod_ptj' => 'PERSONEL-'.$i, 'nama' => 'PTJ Ujian '.$i, 'kategori' => 'JPNT']);
            $place = TempatBertugas::create(['ptj_id' => $owner->id, 'nama' => 'Pejabat', 'jenis' => 'sektor']);
            $bid = Bidaan::forceCreate(['kitaran_id' => $i === 3 ? $other->id : $cycle->id, 'ptj_id' => $owner->id,
                'aktiviti_kewangan_id' => $activity->id, 'diaktifkan' => true, 'semakan' => 1, 'status' => $status]);
            $estimate = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $owner->id, 'rujukan_os_id' => $salary->id,
                'diaktifkan' => true, 'semakan' => 1]);
            $bips = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $owner->id, 'rujukan_os_id' => $benefit->id,
                'diaktifkan' => true, 'semakan' => 1]);
            $ot = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $owner->id, 'rujukan_os_id' => $overtime->id,
                'diaktifkan' => true, 'semakan' => 1]);
            $otDetail = $ot->butiran()->forceCreate(['ptj_id' => $owner->id, 'tempat_bertugas_id' => $place->id,
                'data_sumber' => $otSource, 'semakan' => 1]);
            $detail = $bips->butiran()->forceCreate(['ptj_id' => $owner->id, 'tempat_bertugas_id' => $place->id,
                'data_sumber' => $source, 'semakan' => 1]);
            DB::table('draf_gaji_emolumen')->insert(['bidaan_id' => $bid->id, 'revision' => 1,
                'payload' => Crypt::encryptString(json_encode(['default' => $workplace, 'totals' => ['default' => $base]], JSON_THROW_ON_ERROR)),
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('hasil_gaji_anggaran')->insert(['anggaran_id' => $estimate->id, 'semakan_draf' => 1, 'amaun' => '82740.00']);
            $snapshot = ['gaji' => ['revision' => 1, 'included' => ['default'], 'workplaces' => ['default' => $workplace]],
                'anggaran' => [
                    ['id' => $estimate->id, 'rujukan_os_id' => $salary->id, 'kod_os' => '11000', 'tajuk_os' => $salary->butiran_perbelanjaan,
                        'amaun_gaji' => '82740.00', 'butiran' => []],
                    ['id' => $bips->id, 'rujukan_os_id' => $benefit->id, 'kod_os' => '15000', 'tajuk_os' => DefinisiFaedah::LABEL,
                        'amaun_gaji' => null, 'butiran' => [['id' => $detail->id, 'tempat_bertugas_id' => $place->id,
                            'program_aktiviti_id' => null, 'semakan' => 1, 'data_sumber' => $source,
                            'hasil' => [['turutan' => 1, 'amaun' => '225', 'data_output' => []]]]],
                    ],
                    ['id' => $ot->id, 'rujukan_os_id' => $overtime->id, 'kod_os' => '14000', 'tajuk_os' => 'Bayaran Lebih Masa',
                        'amaun_gaji' => null, 'butiran' => [['id' => $otDetail->id, 'tempat_bertugas_id' => $place->id,
                            'program_aktiviti_id' => null, 'semakan' => 1, 'data_sumber' => $otSource,
                            'hasil' => [['turutan' => 1, 'amaun' => '3841.53', 'data_output' => ['bil_hari_sebulan' => '5']]]]],
                    ],
                ]];
            $snapshot = json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
            $sealed = null;
            if ($i === 1 || $i === 2) {
                $sealed = Crypt::encryptString(json_encode($snapshot, JSON_THROW_ON_ERROR));
                DB::table('penghantaran_bidaan')->insert(['bidaan_id' => $bid->id, 'penghantar_id' => $user->id,
                    'versi' => 1, 'dihantar_pada' => now(), 'snapshot' => $sealed]);
            }
            $rows[] = [$bid, $estimate, $snapshot, $sealed];
        }
        $session = ['abm_access_revision' => $user->fresh()->access_revision, 'abm_authenticated_at' => now()->timestamp,
            'abm_last_activity' => now()->timestamp];
        $this->actingAs($user)->withSession($session);
        $route = fn ($action, ?Kitaran $k = null) => route('os-rates.'.$action, ['os' => $salary->id, 'kitaran' => $k ?? $cycle]);
        $key = fn ($field) => hash('sha256', RujukanJawatan::rateKey($field, 'AKAUNTAN', 'WA9'));
        $input = fn ($field, $amount) => ['padanan' => $key($field), 'kadar' => $amount, 'alasan' => 'Ujian kadar personel'];
        $this->post($route('preview'), $input('kgt', '250.00'))->assertForbidden();
        $user->penugasanPeranan()->create(['peranan' => Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision' => $user->fresh()->access_revision] + $session);
        $this->get(route('os-rates.index', ['os' => $salary->id, 'kitaran' => $cycle->id]))->assertOk()->assertSee('Gaji Median')->assertDontSee('@else')->assertDontSee('Diisi dalam bidaan');
        $this->get(route('os-rates.index', ['os' => $overtime->id, 'kitaran' => $cycle->id]))->assertOk()->assertSee('Gaji Median')->assertSee('Rujukan bersama');
        $this->get(route('os-rates.index', ['os' => $benefit->id, 'kitaran' => $cycle->id]))->assertOk()->assertSee('Rujukan Jawatan, Gred, Gaji dan KGT');
        $this->assertCount(525, app(RujukanKadarBerkongsi::class)->rows('personnel', $cycle->id, 2028));
        $this->post($route('preview', $other), $input('kgt', '250.00'))->assertConflict();
        $proposal = $this->post($route('preview'), $input('kgt', '250.00'))->assertOk();
        $this->assertCount(6, $proposal->viewData('result')['changes']);
        $rows[0][0]->increment('semakan');
        $this->post($route('publish'), ['confirmation' => $proposal->viewData('confirmation')])->assertConflict();
        $publish = function ($field, $amount) use ($route, $input) {
            $proposal = $this->post($route('preview'), $input($field, $amount))->assertOk();
            $this->post($route('publish'), ['confirmation' => $proposal->viewData('confirmation')])->assertRedirect();
            return $proposal->viewData('result');
        };
        $publish('kgt', '250.00');
        $check = function (string $salaryAmount, string $bipsAmount, string $overtimeAmount) use ($rows, $cycle, $other, $source, $overtime, $otSource) {
            foreach ($rows as $i => [$bid, $estimate, $snapshot, $sealed]) {
                $wanted = $i === 3 ? '82740.00' : $salaryAmount;
                $this->assertSame($wanted, (string) DB::table('hasil_gaji_anggaran')->where('anggaran_id', $estimate->id)->value('amaun'));
                if ($sealed !== null) {
                    $submission = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->first();
                    $this->assertSame($sealed, $submission->snapshot);
                    $current = app(BidaanSemasa::class)->project($bid, $submission, $snapshot);
                    $this->assertSame($salaryAmount, $current['anggaran'][0]['amaun_gaji']);
                    $this->assertSame($bipsAmount, $current['anggaran'][1]['butiran'][0]['hasil'][0]['amaun']);
                    $this->assertSame($overtimeAmount, $current['anggaran'][2]['butiran'][0]['hasil'][0]['amaun']);
                }
            }
            $this->assertSame($bipsAmount, app(RujukanKadarBerkongsi::class)->forCycle('benefit', 2028, $cycle->id)->preview($source));
            $this->assertSame('225', app(RujukanKadarBerkongsi::class)->forCycle('benefit', 2029, $other->id)->preview($source));
            $catalogue = app(\App\Services\KatalogDefinisiAnggaran::class);
            $this->assertSame($overtimeAmount, $catalogue->untuk($overtime, $rows[0][0])->preview($otSource));
            $this->assertSame('3841.53', $catalogue->untuk($overtime, $rows[3][0])->preview($otSource));
        };
        $check('83040.00', '250', '3841.53');
        $this->assertSame(2, (int) DB::table('draf_gaji_emolumen')->where('bidaan_id', $rows[0][0]->id)->value('revision'));
        $median = $publish('median', '6700.00');
        $this->assertCount(6, $median['changes']);
        $check('83100.00', '250', '3853.04');
        $newerSnapshot = app(BidaanSemasa::class)->project($rows[1][0], DB::table('penghantaran_bidaan')->where('bidaan_id', $rows[1][0]->id)->first(), $rows[1][2]);
        // A return to the baseline must also be reflected in a current snapshot submitted after a prior publication.
        $publish('kgt', '225.00');
        $check('82800.00', '225', '3853.04');
        $publish('median', '6680.00');
        $check('82740.00', '225', '3841.53');
        $returned = app(BidaanSemasa::class)->project($rows[1][0], DB::table('penghantaran_bidaan')->where('bidaan_id', $rows[1][0]->id)->first(), $newerSnapshot);
        $this->assertSame('82740.00', $returned['anggaran'][0]['amaun_gaji']);
        $this->assertSame('225', $returned['anggaran'][1]['butiran'][0]['hasil'][0]['amaun']);
        $this->assertSame('3841.53', $returned['anggaran'][2]['butiran'][0]['hasil'][0]['amaun']);
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE, 4);
        // A VU7 percentage is a separate typed reference, not a fixed RM KGT. Reprice current salary only.
        $vu7=RujukanJawatan::VU7_JOB;
        $vu7Workplace=['jik'=>[[$vu7,1,1,$jikId]],'wizard'=>[['position'=>$vu7,'vacant'=>false,'fields'=>['Pegawai Ujian','10000','VU7','1',null,null,null,null],'other'=>[],'jikId'=>$jikId]],'ketua'=>null];
        $vu7Base=app(\App\Services\KiraDrafGaji::class)->kira($vu7Workplace,'Kuala Terengganu');
        $this->assertSame('130800.00',$vu7Base['os11000']);
        $vu7Rows=[];
        foreach ([StatusBidaan::DalamPenyediaan,StatusBidaan::DalamSemakan,StatusBidaan::Muktamad,StatusBidaan::DalamPenyediaan] as $i=>$status) {
            $owner=Ptj::create(['kod_ptj'=>'VU7-'.$i,'nama'=>'VU7 Ujian '.$i,'kategori'=>'JPNT']);
            $bid=Bidaan::forceCreate(['kitaran_id'=>$i===3?$other->id:$cycle->id,'ptj_id'=>$owner->id,'aktiviti_kewangan_id'=>$activity->id,'diaktifkan'=>true,'semakan'=>1,'status'=>$status]);
            $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$owner->id,'rujukan_os_id'=>$salary->id,'diaktifkan'=>true,'semakan'=>1]);
            DB::table('draf_gaji_emolumen')->insert(['bidaan_id'=>$bid->id,'revision'=>1,'payload'=>Crypt::encryptString(json_encode(['default'=>$vu7Workplace,'totals'=>['default'=>$vu7Base]],JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()]);
            DB::table('hasil_gaji_anggaran')->insert(['anggaran_id'=>$estimate->id,'semakan_draf'=>1,'amaun'=>'130800.00']);
            $snapshot=['gaji'=>['revision'=>1,'included'=>['default'],'workplaces'=>['default'=>$vu7Workplace]],'anggaran'=>[['id'=>$estimate->id,'rujukan_os_id'=>$salary->id,'kod_os'=>'11000','tajuk_os'=>$salary->butiran_perbelanjaan,'amaun_gaji'=>'130800.00','butiran'=>[]]]];
            $sealed=null;
            if ($i===1||$i===2) { $sealed=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));DB::table('penghantaran_bidaan')->insert(['bidaan_id'=>$bid->id,'penghantar_id'=>$user->id,'versi'=>1,'dihantar_pada'=>now(),'snapshot'=>$sealed]); }
            $vu7Rows[]=[$bid,$estimate,$snapshot,$sealed];
        }
        $vu7Key=hash('sha256',RujukanJawatan::rateKey('vu7_percent',$vu7,'VU7'));
        $this->get(route('os-rates.edit',[$cycle,'padanan'=>$vu7Key,'os'=>$salary->id]))->assertOk()->assertSee('9.00%')->assertDontSee('@else')->assertDontSee('Diisi dalam bidaan');
        $proposal=$this->post($route('preview'),['padanan'=>$vu7Key,'kadar'=>'10.00','alasan'=>'Ujian parameter VU7'])->assertOk()->assertSee('10.00%');
        $this->assertCount(3,$proposal->viewData('result')['changes']);
        $this->post($route('publish'),['confirmation'=>$proposal->viewData('confirmation')])->assertRedirect();
        foreach ($vu7Rows as $i=>[$bid,$estimate,$snapshot,$sealed]) {
            $this->assertSame($i===3?'130800.00':'132000.00',(string)DB::table('hasil_gaji_anggaran')->where('anggaran_id',$estimate->id)->value('amaun'));
            if ($sealed!==null) {
                $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->first();$this->assertSame($sealed,$submission->snapshot);
                $this->assertSame('132000.00',app(BidaanSemasa::class)->project($bid,$submission,$snapshot)['anggaran'][0]['amaun_gaji']);
            }
        }

    }
}
