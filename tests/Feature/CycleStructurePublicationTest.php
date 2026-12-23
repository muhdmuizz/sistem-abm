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
use App\Models\User;
use App\Services\BidaanSemasa;
use App\Services\KiraDrafGaji;
use App\Services\RujukanStrukturBerkitaran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CycleStructurePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_structure_preview_preserves_closed_cycles_and_requires_fresh_confirmation(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00', 'Asia/Kuala_Lumpur'));
        $closed=Kitaran::create(['tahun'=>2027]);
        $active=Kitaran::create(['tahun'=>2028]);
        $future=Kitaran::create(['tahun'=>2029]);
        foreach ([$closed,$active] as $cycle) {
            $phase=Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>$cycle->tahun,'jenis'=>'bidaan_awal',
                'tarikh_mula'=>$cycle->id===$active->id?'2027-06-01':'2026-06-01','tarikh_tamat'=>$cycle->id===$active->id?'2027-07-31':'2026-07-31',
                'jenis_skop'=>'global','dibuka'=>$cycle->id===$active->id,'pernah_dibuka'=>true]);
            $phase->skop()->create(['jenis_skop'=>'global']);
        }
        // A future Kitaran may have been opened and closed for a rehearsal.
        $rehearsal=Fasa::forceCreate(['kitaran_id'=>$future->id,'tahun_kitaran'=>$future->tahun,'jenis'=>'bidaan_awal',
            'tarikh_mula'=>'2027-06-01','tarikh_tamat'=>'2027-07-31','jenis_skop'=>'global','dibuka'=>false,'pernah_dibuka'=>true]);
        $rehearsal->skop()->create(['jenis_skop'=>'global']);
        $activity=AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
        $hq=Ptj::create(['kod_ptj'=>'41620101','nama'=>'JPNT Ujian','kategori'=>'JPNT','daerah'=>'JPNT']);
        $owner=Ptj::create(['kod_ptj'=>'41620201','nama'=>'PTJ Ujian','kategori'=>'PPD','daerah'=>'Kuala Terengganu']);
        Ptj::create(['kod_ptj'=>'41620301','nama'=>'PPD Besut','kategori'=>'PPD','daerah'=>'Besut']);
        $workplace=TempatBertugas::create(['nama'=>'Sektor Ujian','jenis'=>'sektor','ptj_id'=>$owner->id]);
        $user=User::factory()->create(['is_active'=>true,'ptj_id'=>$hq->id,'google_subject'=>'structure-fixture']);
        $user->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$hq->id,'aktiviti_kewangan_id'=>$activity->id]);
        $session=['abm_access_revision'=>$user->fresh()->access_revision,'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp];
        $this->actingAs($user)->withSession($session);
        $route=fn($action,$kind='ptj',$id=null)=>route('structure.'.$action,[$kind,$id??$owner->id]);
        $input=['kod_ptj'=>'41620202','kategori'=>'PPD','daerah'=>'Besut','alasan'=>'Pembetulan rujukan ujian'];
        $this->post($route('preview'),$input)->assertForbidden();
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision]+$session);
        $os=RujukanOs::create(['kod_objek'=>'12000','butiran_perbelanjaan'=>'Elaun/ Imbuhan Tetap']);
        $code=KodAktiviti::create(['aktiviti_kewangan_id'=>$activity->id,'kod_aktiviti'=>'010801']);
        $mapping=PemetaanOs::create(['aktiviti_kewangan_id'=>$activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,
            'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
        $jik='60397387-1b35-44b3-a108-5d3ff5c5a543';
        $draft=['jik'=>[['AKAUNTAN',2,1,$jik]],'wizard'=>[
            ['position'=>'AKAUNTAN','vacant'=>false,'fields'=>['Pegawai Ujian','5000','WA9','1','ITP',null,'200','BISH'],'other'=>[['Elaun Ujian','10']],'jikId'=>$jik],
            ['position'=>'AKAUNTAN','vacant'=>true,'fields'=>[null,null,null,null,null,null,'100',null],'other'=>[],'jikId'=>$jik],
        ],'ketua'=>null];
        $old=app(KiraDrafGaji::class)->kira($draft,'Kuala Terengganu');
        $new=app(KiraDrafGaji::class)->kira($draft,'Besut');
        $this->assertNotSame($old['os12000'],$new['os12000']);
        $rows=[];
        foreach ([$closed,$active,$future] as $cycle) {
            $bid=Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$owner->id,'aktiviti_kewangan_id'=>$activity->id,
                'diaktifkan'=>true,'semakan'=>1,'status'=>$cycle->id===$future->id?StatusBidaan::DalamPenyediaan:StatusBidaan::Muktamad]);
            $estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$owner->id,'rujukan_os_id'=>$os->id,'diaktifkan'=>true,'semakan'=>1]);
            DB::table('draf_gaji_emolumen')->insert(['bidaan_id'=>$bid->id,'revision'=>1,'payload'=>Crypt::encryptString(json_encode(['default'=>$draft,'totals'=>['default'=>$old]],JSON_THROW_ON_ERROR)),'created_at'=>now(),'updated_at'=>now()]);
            DB::table('hasil_gaji_anggaran')->insert(['anggaran_id'=>$estimate->id,'semakan_draf'=>1,'amaun'=>$old['os12000']]);
            $snapshot=['gaji'=>['revision'=>1,'included'=>['default'],'workplaces'=>['default'=>$draft]],'anggaran'=>[
                ['id'=>$estimate->id,'rujukan_os_id'=>$os->id,'kod_os'=>'12000','tajuk_os'=>$os->butiran_perbelanjaan,'amaun_gaji'=>$old['os12000'],'butiran'=>[]]]];
            $sealed=Crypt::encryptString(json_encode($snapshot,JSON_THROW_ON_ERROR));
            if ($cycle->id!==$future->id) DB::table('penghantaran_bidaan')->insert(['bidaan_id'=>$bid->id,'penghantar_id'=>$user->id,'versi'=>1,'dihantar_pada'=>now(),'snapshot'=>$sealed]);
            $rows[$cycle->id]=[$bid,$estimate,$snapshot,$sealed];
        }
        $this->get($route('form'))->assertOk()->assertSee('Semak Impak');
        $preview=$this->post($route('preview'),$input)->assertOk()->assertSee('Kitaran Tidak Aktif Dikekalkan')->assertSee('Versi penghantaran asal');
        $impact=$preview->viewData('impact');
        $this->assertSame([$active->id=>2028],$impact['scope']['active']);
        $this->assertSame([$future->id=>2029],$impact['scope']['future']);
        $this->assertSame([$closed->id=>2027],$impact['scope']['closed']);
        $this->assertSame(1,$impact['closed']);
        $this->assertSame([],$impact['blocked']);
        $this->assertCount(2,$impact['rows']);
        $this->assertSame($new['os12000'],$impact['rows'][0]['after']);
        $this->assertDatabaseCount(RujukanStrukturBerkitaran::TABLE,0);
        $rows[$active->id][0]->increment('semakan');
        $this->post($route('publish'),['confirmation'=>$preview->viewData('confirmation'),'disahkan'=>1])->assertConflict();
        $preview=$this->post($route('preview'),$input)->assertOk();
        $this->post($route('publish'),['confirmation'=>$preview->viewData('confirmation'),'disahkan'=>1])->assertRedirect();
        $resolver=app(RujukanStrukturBerkitaran::class);
        $this->assertSame('41620201',$owner->fresh()->kod_ptj);
        $later=Kitaran::create(['tahun'=>2030]);
        $this->assertSame('41620201',$resolver->ptj($owner,$closed->id)['kod_ptj']);
        foreach ([$active,$future,$later] as $cycle) $this->assertSame('41620202',$resolver->ptj($owner,$cycle->id)['kod_ptj']);
        foreach ($rows as $cycleId=>[$bid,$estimate,$snapshot,$sealed]) {
            $want=$cycleId===$closed->id?$old['os12000']:$new['os12000'];
            $this->assertSame($want,(string)DB::table('hasil_gaji_anggaran')->where('anggaran_id',$estimate->id)->value('amaun'));
            if ($cycleId!==$future->id) {
                $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->first();
                $this->assertSame($sealed,$submission->snapshot);
                $this->assertSame($want,app(BidaanSemasa::class)->project($bid,$submission,$snapshot)['anggaran'][0]['amaun_gaji']);
            }
        }
        $this->get(route('references',['section'=>'ptj','daerah'=>'Besut','q'=>'41620202']))->assertOk()->assertSee('41620202');
        $mappingList=$this->get(route('structure.index'))->assertOk()->assertSee('010801')->assertSee('data-live-filter="structure-list-results"',false);
        $mappingEmpty=$this->get(route('structure.index',['q'=>'Tiada padanan 987654']))->assertOk()->assertSee('Tiada pemetaan sepadan.');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            foreach (['structure-live-list'=>$mappingList,'structure-live-empty'=>$mappingEmpty] as $name=>$response) {
                file_put_contents($directory.'/'.$name.'.html', preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 1800).'"', str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
            }
        }
        $mapRoute=fn($action)=>$route($action,'pemetaan',$mapping->id);
        $mappingForm=$this->get($mapRoute('form'))->assertOk()->assertSee('Kod asal (kanonik)')->assertSee('Objek');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            // Browser fixtures use wall-clock session deadlines, not the frozen financial-cycle clock.
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            file_put_contents($directory.'/structure-mapping-form.html', preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 1800).'"', str_replace('http://localhost', 'http://127.0.0.1:4173', $mappingForm->getContent())));
        }
        $preview=$this->post($mapRoute('preview'),['kod_aktiviti'=>'019999','alasan'=>'Pembetulan kod ujian'])->assertOk()->assertSee('Kod pengiraan kanonik dikekalkan');
        $this->assertSame([],$preview->viewData('impact')['blocked']);
        $this->post($mapRoute('publish'),['confirmation'=>$preview->viewData('confirmation'),'disahkan'=>1])->assertRedirect();
        $this->assertSame($code->id,$mapping->fresh()->kod_aktiviti_id);
        $resolver=app(RujukanStrukturBerkitaran::class);
        $this->assertSame('010801',$resolver->mapping($mapping,$closed->id)['kod_aktiviti']);
        $this->assertSame('019999',$resolver->mapping($mapping,$active->id)['kod_aktiviti']);
        $this->assertSame('019999',$resolver->mapping($mapping,$later->id)['kod_aktiviti']);
        [$bid,$estimate,$snapshot,$sealed]=$rows[$active->id];
        $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->first();
        $current=app(BidaanSemasa::class)->project($bid,$submission,$snapshot);
        $this->assertSame(['010801'=>'019999'],$current['anggaran'][0]['pemetaan_kod_aktiviti_semasa']);
        $this->assertSame($sealed,$submission->snapshot);
        $blocked=$this->post($route('preview'),array_replace($input,['kategori'=>'SMK PTJ','kod_ptj'=>'41620203']))->assertOk()->assertSee('Penerbitan disekat');
        $this->post($route('publish'),['confirmation'=>$blocked->viewData('confirmation'),'disahkan'=>1])->assertConflict();
        // Begin a fresh rate-limit window; do not bypass the publication throttle.\n        $this->travel(61)->seconds();\n        $blocked=$this->post($route('preview','tempat-bertugas',$workplace->id),['jenis'=>'sektor','ptj_id'=>$hq->id,'alasan'=>'Ujian perpindahan'])->assertOk()->assertSee('Penerbitan disekat')->assertSee('PTJ: PTJ Ujian')->assertSee('PTJ: JPNT Ujian')->assertDontSee('Ptj Id:');
        $this->post($route('publish','tempat-bertugas',$workplace->id),['confirmation'=>$blocked->viewData('confirmation'),'disahkan'=>1])->assertConflict();
        $this->assertSame($owner->id,$workplace->fresh()->ptj_id);
        $this->assertDatabaseHas('rekod_audit',['tindakan'=>'reference.structure.published','alasan'=>'Pembetulan kod ujian']);
    }
}
