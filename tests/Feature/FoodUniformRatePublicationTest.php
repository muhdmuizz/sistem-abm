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
use App\Services\DefinisiAnggaran;
use App\Services\DefinisiPakaianSeragam;
use App\Services\KatalogDefinisiAnggaran;
use App\Services\PakaianSeragamJik;
use App\Services\RujukanKadarBerkongsi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoodUniformRatePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_food_and_uniform_rates_preserve_jik_formula_and_original_submissions(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00','Asia/Kuala_Lumpur'));
        $cycle=Kitaran::create(['tahun'=>2028]); $other=Kitaran::create(['tahun'=>2029]);
        $phase=Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal','tarikh_mula'=>'2027-06-01','tarikh_tamat'=>'2027-07-31','jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
        $phase->skop()->create(['jenis_skop'=>'global']);
        $activity=AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $hq=Ptj::create(['kod_ptj'=>'FIXED-HQ','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $user=User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'fixed-fixture']);
        $user->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$hq->id,'aktiviti_kewangan_id'=>$activity->id]);
        $food=RujukanOs::create(['kod_objek'=>'25000','butiran_perbelanjaan'=>'Bahan-bahan Makanan dan Minuman']);
        $uniform=RujukanOs::create(['kod_objek'=>'27000','butiran_perbelanjaan'=>'Pakaian Seragam']);
        foreach ([[$food,'010801'],[$uniform,'010808']] as [$os,$code]) {
            $mapping=\App\Models\KodAktiviti::create(['aktiviti_kewangan_id'=>$activity->id,'kod_aktiviti'=>$code]);
            \App\Models\PemetaanOs::create(['aktiviti_kewangan_id'=>$activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$mapping->id,
                'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        }
        $foodSource=(new DefinisiAnggaran)->source(['kategori1'=>'Air Minuman','bil_unit'=>'10']);
        $uniformSource=(new DefinisiPakaianSeragam)->source(['kategori1'=>'Pakaian Seragam','jawatan'=>'PEMBANTU KHIDMAT AM','bil_unit'=>'2']);
        $rows=[];
        foreach ([StatusBidaan::DalamPenyediaan,StatusBidaan::DalamSemakan,StatusBidaan::Muktamad,StatusBidaan::DalamPenyediaan,StatusBidaan::DalamPenyediaan] as $i=>$status) {
            $owner=Ptj::create(['kod_ptj'=>'FIXED-'.$i,'nama'=>'PTJ Ujian '.$i,'kategori'=>$i===4?'PPD':'JPNT']);
            $place=TempatBertugas::create(['ptj_id'=>$owner->id,'nama'=>'Pejabat','jenis'=>'sektor']);
            $bid=Bidaan::forceCreate(['kitaran_id'=>$i===3?$other->id:$cycle->id,'ptj_id'=>$owner->id,'aktiviti_kewangan_id'=>$activity->id,'diaktifkan'=>true,'semakan'=>1,'status'=>$status]);
            $foodEstimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$owner->id,'rujukan_os_id'=>$food->id,'diaktifkan'=>true,'semakan'=>1]);
            $uniformEstimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$owner->id,'rujukan_os_id'=>$uniform->id,'diaktifkan'=>true,'semakan'=>1]);
            $detail=$foodEstimate->butiran()->forceCreate(['ptj_id'=>$owner->id,'tempat_bertugas_id'=>$place->id,'data_sumber'=>$foodSource,'semakan'=>1]);
            if ($i===4) {
                $uniformEstimate->butiran()->forceCreate(['ptj_id'=>$owner->id,'tempat_bertugas_id'=>$place->id,'data_sumber'=>$uniformSource,'semakan'=>1]);
            } else {
                DB::table('draf_gaji_emolumen')->insert(['bidaan_id'=>$bid->id,'revision'=>1,
                    'payload'=>Crypt::encryptString(json_encode(['default'=>['jik'=>[['PEMBANTU KHIDMAT AM',2,1,'60397387-1b35-44b3-a108-5d3ff5c5a543']]]],JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()]);
            }
            $snapshot=['gaji'=>null,'anggaran'=>[
                ['id'=>$foodEstimate->id,'rujukan_os_id'=>$food->id,'kod_os'=>'25000','tajuk_os'=>$food->butiran_perbelanjaan,'amaun_gaji'=>null,
                    'butiran'=>[['id'=>$detail->id,'tempat_bertugas_id'=>$place->id,'program_aktiviti_id'=>null,'semakan'=>1,'data_sumber'=>$foodSource,
                        'hasil'=>[['turutan'=>1,'amaun'=>'150','data_output'=>[]]]]]],
                ['id'=>$uniformEstimate->id,'rujukan_os_id'=>$uniform->id,'kod_os'=>'27000','tajuk_os'=>$uniform->butiran_perbelanjaan,'amaun_gaji'=>null,
                    'butiran'=>[],'hasil_jik_pakaian'=>[
                        ['jawatan'=>'PEMBANTU KHIDMAT AM','kategori1'=>'Pakaian Seragam','unit'=>'Pasang','bil_unit'=>2,'kekerapan'=>3,'kadar'=>'230.00','amaun'=>'1380.00'],
                        ['jawatan'=>'PEMBANTU KHIDMAT AM','kategori1'=>'Kasut','unit'=>'Pasang','bil_unit'=>2,'kekerapan'=>2,'kadar'=>'150.00','amaun'=>'600.00'],
                    ],'semakan_jik_pakaian'=>1],
            ]];
            $snapshot=json_decode(json_encode($snapshot,JSON_THROW_ON_ERROR),true,flags:JSON_THROW_ON_ERROR);
            $sealed=null;
            if ($i===1||$i===2) {
                $sealed=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
                DB::table('penghantaran_bidaan')->insert(['bidaan_id'=>$bid->id,'penghantar_id'=>$user->id,'versi'=>1,'dihantar_pada'=>now(),'snapshot'=>$sealed]);
            }
            $rows[]=[$bid,$snapshot,$sealed];
        }
        $session=['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp];
        $this->actingAs($user)->withSession($session);
        $route=fn($action,$os,?Kitaran $k=null)=>route('os-rates.'.$action,['os'=>$os->id,'kitaran'=>$k??$cycle]);
        $foodKey=hash('sha256','Air Minuman');
        $uniformKey=hash('sha256',RujukanKadarBerkongsi::pathKey('Pakaian Seragam','PEMBANTU KHIDMAT AM'));
        $input=fn($key,$amount)=>['padanan'=>$key,'kadar'=>$amount,'alasan'=>'Ujian kadar makanan dan pakaian seragam'];
        $this->post($route('preview',$food),$input($foodKey,'16.00'))->assertForbidden();
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision]+$session);
        $this->get(route('os-rates.index',['os'=>$food->id,'kitaran'=>$cycle->id]))->assertOk()->assertSee('Air Minuman');
        $this->get(route('os-rates.index',['os'=>$uniform->id,'kitaran'=>$cycle->id]))->assertOk()->assertSee('PEMBANTU KHIDMAT AM');
        $this->assertCount(4,app(RujukanKadarBerkongsi::class)->rows('food',$cycle->id,2028));
        $this->assertCount(4,app(RujukanKadarBerkongsi::class)->rows('uniform',$cycle->id,2028));
        $this->post($route('preview',$uniform,$other),$input($uniformKey,'250.00'))->assertConflict();
        $publish=function($os,$key,$amount)use($route,$input){
            $p=$this->post($route('preview',$os),$input($key,$amount))->assertOk();
            $this->post($route('publish',$os),['confirmation'=>$p->viewData('confirmation')])->assertRedirect();
            return $p->viewData('result');
        };
        $this->assertCount(4,$publish($food,$foodKey,'16.00')['changes']);
        $this->assertCount(4,$publish($uniform,$uniformKey,'250.00')['changes']);
        $check=function($foodAmount,$uniformAmount,$jikTotal,$jikRate,$jieAmount)use($rows,$food,$uniform,$foodSource,$uniformSource){
            $catalogue=app(KatalogDefinisiAnggaran::class);
            $projection=app(PakaianSeragamJik::class);
            foreach($rows as $i=>[$bid,$snapshot,$sealed]){
                $this->assertSame($i===3?'150':$foodAmount,$catalogue->untuk($food,$bid)->preview($foodSource));
                if($i===4){
                    $this->assertSame($uniformAmount,$catalogue->untuk($uniform,$bid)->preview($uniformSource));
                }else{
                    $this->assertSame($i===3?'1980.00':$jikTotal,$projection->forBid($bid)['total']);
                }
                if($sealed!==null){
                    $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->first();
                    $this->assertSame($sealed,$submission->snapshot);
                    $current=app(BidaanSemasa::class)->project($bid,$submission,$snapshot);
                    $this->assertSame($foodAmount,$current['anggaran'][0]['butiran'][0]['hasil'][0]['amaun']);
                    $this->assertSame($jikRate,$current['anggaran'][1]['hasil_jik_pakaian'][0]['kadar']);
                    $this->assertSame($jieAmount,$current['anggaran'][1]['hasil_jik_pakaian'][0]['amaun']);
                    $this->assertSame('600.00',$current['anggaran'][1]['hasil_jik_pakaian'][1]['amaun']);
                }
            }
        };
        $check('160','1000','2100.00','250.00','1500.00');
        $publish($food,$foodKey,'15.00');
        $publish($uniform,$uniformKey,'230.00');
        $check('150','920','1980.00','230.00','1380.00');
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE,4);
    }
}
