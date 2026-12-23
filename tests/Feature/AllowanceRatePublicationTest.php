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
use App\Models\User;
use App\Services\BidaanSemasa;
use App\Services\KiraDrafGaji;
use App\Services\KiraElaunGaji;
use App\Services\RujukanKadarBerkongsi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AllowanceRatePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_allowance_updates_every_active_cycle_payroll_projection_and_keeps_manual_values(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00', 'Asia/Kuala_Lumpur'));
        $cycle=Kitaran::create(['tahun'=>2028]);
        $other=Kitaran::create(['tahun'=>2029]);
        $phase=Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>2028,'jenis'=>'bidaan_awal','tarikh_mula'=>'2027-06-01','tarikh_tamat'=>'2027-07-31','jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
        $phase->skop()->create(['jenis_skop'=>'global']);
        $activity=AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $hq=Ptj::create(['kod_ptj'=>'ELAUN-HQ','nama'=>'JPNT Ujian','kategori'=>'JPNT']);
        $user=User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'elaun-fixture']);
        $user->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$hq->id,'aktiviti_kewangan_id'=>$activity->id]);
        $catalogue=[];
        foreach (['11000'=>'Gaji dan Upahan','12000'=>'Elaun/ Imbuhan Tetap','13000'=>'Sumbangan Berkanun Untuk Kakitangan'] as $code=>$title) {
            $catalogue[$code]=RujukanOs::create(['kod_objek'=>(string)$code,'butiran_perbelanjaan'=>$title]);
        }
        $jik='60397387-1b35-44b3-a108-5d3ff5c5a543';
        $workplace=['jik'=>[['AKAUNTAN',2,1,$jik]],'wizard'=>[
            ['position'=>'AKAUNTAN','vacant'=>false,'fields'=>['Pegawai Ujian','5000','WA9','1','ITP',null,'200','BISH'],'other'=>[['Elaun Ujian','10']],'jikId'=>$jik],
            ['position'=>'AKAUNTAN','vacant'=>true,'fields'=>[null,null,null,null,null,null,'100',null],'other'=>[],'jikId'=>$jik],
        ],'ketua'=>null];
        $base=app(KiraDrafGaji::class)->kira($workplace,'Kuala Terengganu');
        $this->assertSame(['os11000'=>'82740.00','os12000'=>'12870.00','os13000'=>'2700.00'],$base);
        $rows=[];
        foreach ([StatusBidaan::DalamPenyediaan,StatusBidaan::DalamSemakan,StatusBidaan::Muktamad,StatusBidaan::DalamPenyediaan] as $i=>$status) {
            $owner=Ptj::create(['kod_ptj'=>'ELAUN-'.$i,'nama'=>'PTJ Ujian '.$i,'kategori'=>'JPNT']);
            $bid=Bidaan::forceCreate(['kitaran_id'=>$i===3?$other->id:$cycle->id,'ptj_id'=>$owner->id,'aktiviti_kewangan_id'=>$activity->id,'diaktifkan'=>true,'semakan'=>1,'status'=>$status]);
            $entries=[];$estimates=[];
            foreach ($catalogue as $code=>$os) {
                $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$owner->id,'rujukan_os_id'=>$os->id,'diaktifkan'=>true,'semakan'=>1]);
                $estimates[$code]=$estimate;
                DB::table('hasil_gaji_anggaran')->insert(['anggaran_id'=>$estimate->id,'semakan_draf'=>1,'amaun'=>$base['os'.$code]]);
                $entries[]=['id'=>$estimate->id,'rujukan_os_id'=>$os->id,'kod_os'=>(string)$code,'tajuk_os'=>$os->butiran_perbelanjaan,'amaun_gaji'=>$base['os'.$code],'butiran'=>[]];
            }
            DB::table('draf_gaji_emolumen')->insert(['bidaan_id'=>$bid->id,'revision'=>1,'payload'=>Crypt::encryptString(json_encode(['default'=>$workplace,'totals'=>['default'=>$base]],JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()]);
            $snapshot=['gaji'=>['revision'=>1,'included'=>['default'],'workplaces'=>['default'=>$workplace]],'anggaran'=>$entries];
            $sealed=null;
            if ($i===1||$i===2) {
                $sealed=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
                DB::table('penghantaran_bidaan')->insert(['bidaan_id'=>$bid->id,'penghantar_id'=>$user->id,'versi'=>1,'dihantar_pada'=>now(),'snapshot'=>$sealed]);
            }
            $rows[]=[$bid,$estimates,$snapshot,$sealed];
        }
        $session=['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp];
        $this->actingAs($user)->withSession($session);
        $route=fn($action,?Kitaran $k=null)=>route('os-rates.'.$action,['os'=>$catalogue[12000]->id,'kitaran'=>$k??$cycle]);
        $key=hash('sha256',KiraElaunGaji::rateKey('Imbuhan Tetap Perumahan','9','Tidak berkenaan'));
        $input=fn($amount)=>['padanan'=>$key,'kadar'=>$amount,'alasan'=>'Ujian kadar ITP'];
        $this->post($route('preview'),$input('325.00'))->assertForbidden();
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision]+$session);
        $this->get(route('os-rates.index',['os'=>$catalogue[12000]->id,'kitaran'=>$cycle->id]))->assertOk()->assertSee('OS12000')->assertSee('Elaun Lain');
        $this->get(route('os-rates.index',['os'=>$catalogue[13000]->id]))->assertNotFound();
        $allowanceRows=app(RujukanKadarBerkongsi::class)->rows('allowance',$cycle->id,2028);
        $this->assertCount(137,array_filter($allowanceRows,fn($row)=>$row['mapped']));
        $this->assertCount(477,$allowanceRows);
        $this->post($route('preview',$other),$input('325.00'))->assertConflict();
        $stale=$this->post($route('preview'),$input('325.00'))->assertOk();
        $this->assertCount(3,$stale->viewData('result')['changes']);
        $rows[0][0]->increment('semakan');
        $this->post($route('publish'),['confirmation'=>$stale->viewData('confirmation')])->assertConflict();
        $publish=function($amount)use($route,$input){
            $p=$this->post($route('preview'),$input($amount))->assertOk();
            $this->post($route('publish'),['confirmation'=>$p->viewData('confirmation')])->assertRedirect();
        };
        $publish('325.00');
        $check=function(string $amount)use($rows,$base){
            foreach($rows as $i=>[$bid,$estimates,$snapshot,$sealed]){
                foreach($estimates as $code=>$estimate){
                    $want=$code===12000&&$i!==3?$amount:$base['os'.$code];
                    $this->assertSame($want,(string)DB::table('hasil_gaji_anggaran')->where('anggaran_id',$estimate->id)->value('amaun'));
                }
                if($sealed!==null){
                    $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->first();
                    $this->assertSame($sealed,$submission->snapshot);
                    $current=app(BidaanSemasa::class)->project($bid,$submission,$snapshot);
                    $this->assertSame('82740.00',$current['anggaran'][0]['amaun_gaji']);
                    $this->assertSame($amount,$current['anggaran'][1]['amaun_gaji']);
                    $this->assertSame('2700.00',$current['anggaran'][2]['amaun_gaji']);
                }
            }
        };
        $check('13245.00');
        $newer=app(BidaanSemasa::class)->project($rows[1][0],DB::table('penghantaran_bidaan')->where('bidaan_id',$rows[1][0]->id)->first(),$rows[1][2]);
        $publish('300.00');
        $check('12870.00');
        $returned=app(BidaanSemasa::class)->project($rows[1][0],DB::table('penghantaran_bidaan')->where('bidaan_id',$rows[1][0]->id)->first(),$newer);
        $this->assertSame('12870.00',$returned['anggaran'][1]['amaun_gaji']);
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE,2);
        $unmapped=collect($allowanceRows)->first(fn($r)=>!$r['mapped'] && str_contains($r['label'],'Elaun Warden Asrama'));
        $this->assertNotNull($unmapped);
        $this->get(route('os-rates.edit',[$cycle,'padanan'=>$unmapped['key'],'os'=>$catalogue[12000]->id]))->assertOk()->assertDontSee('@else')->assertDontSee('Diisi dalam bidaan');
        $preview=$this->post($route('preview'),['padanan'=>$unmapped['key'],'kadar'=>'999.00','alasan'=>'Ujian rujukan tanpa padanan'])->assertOk()->assertSee('belum mempunyai padanan');
        $this->assertSame([],$preview->viewData('result')['changes']);
        $this->post($route('publish'),['confirmation'=>$preview->viewData('confirmation')])->assertRedirect();
        $check('12870.00');
        $this->assertSame('999.00',app(RujukanKadarBerkongsi::class)->rows('allowance',$cycle->id,2028)[$unmapped['key']]['amount']);
        $this->assertSame($unmapped['amount'],app(RujukanKadarBerkongsi::class)->rows('allowance',$other->id,2029)[$unmapped['key']]['amount']);

    }
}
