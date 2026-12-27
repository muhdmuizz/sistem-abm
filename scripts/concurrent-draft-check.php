<?php

declare(strict_types=1);

// Standalone integration check: real, independent PostgreSQL connections contend
// on the same transaction lock. Never run against a working or production database.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\Peranan;
use App\Models\{AktivitiKewangan,Anggaran,Bidaan,Fasa,Kitaran,KodAktiviti,PemetaanOs,Ptj,RujukanOs,TempatBertugas,TetapanAksesPtj,User};
use App\Services\{DrafKonflik,DrafSimpanSelamat,EditorAnggaran};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

if (!$app->environment('testing') || config('database.default') !== 'pgsql'
    || DB::scalar('select current_database()') !== 'sistem_abm_testing'
    || config('security-alerts.enabled') !== false) {
    throw new RuntimeException('Unsafe concurrent test database.');
}

function check(bool $ok, string $message): void {if (!$ok) throw new RuntimeException($message);}
function signIn(User $actor, string $clock): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse($clock,'Asia/Kuala_Lumpur'));
    Illuminate\Support\Carbon::setTestNow(CarbonImmutable::parse($clock,'Asia/Kuala_Lumpur'));
    Auth::setUser($actor);
    session()->put(['abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp,'abm_access_revision'=>$actor->fresh()->access_revision]);
}
if (($argv[1] ?? '') === 'worker') {
    $task=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
    signIn(User::findOrFail($task['actor']),$task['clock']);
    file_put_contents($task['ready'],'ready');
    $until=microtime(true)+20;
    while (!is_file($task['release'])) {
        if (microtime(true)>$until) throw new RuntimeException('Barrier timed out.');
        usleep(20_000);
    }
    try {
        if (($task['action'] ?? '') === 'submit') {
            app(\App\Services\HantarBidaan::class)->hantar($task['bid'],$task['revision'],0);
        } else {
            app(EditorAnggaran::class)->save($task['estimate'],$task['payload']);
        }
        echo json_encode(['result'=>'committed'],JSON_THROW_ON_ERROR);
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
        if ($exception->getStatusCode() !== 409) throw $exception;
        echo json_encode(['result'=>'conflict','ids'=>$exception instanceof DrafKonflik ? array_column($exception->conflicts,'butiran_id') : []],JSON_THROW_ON_ERROR);
    }
    exit(0);
}

// This script runs after PHPUnit against the ephemeral CI database. Commit
// test-only fixtures so each independent PHP process can see them.
$year=2030;
while (Kitaran::where('tahun',$year)->exists()) $year++;
$clock="$year-05-15 12:00:00";
$cycle=Kitaran::create(['tahun'=>$year]);
$ptj=Ptj::create(['kod_ptj'=>'RACE'.substr((string)Str::uuid(),0,7),'nama'=>'PPD Ujian Perlumbaan','kategori'=>'PPD']);
$activity=AktivitiKewangan::where('singkatan','PPN')->first() ?? AktivitiKewangan::create(['nama'=>'Pengurusan Pentadbiran Negeri','singkatan'=>'PPN']);
$phase=Fasa::forceCreate(['kitaran_id'=>$cycle->id,'tahun_kitaran'=>$year,'jenis'=>'bidaan_awal',
    'tarikh_mula'=>"$year-05-01",'tarikh_tamat'=>"$year-05-31",'jenis_skop'=>'global','dibuka'=>true,'pernah_dibuka'=>true]);
$phase->skop()->create(['jenis_skop'=>'global']);
$code=KodAktiviti::where('aktiviti_kewangan_id',$activity->id)->where('kod_aktiviti','010801')->first()
    ?? KodAktiviti::create(['aktiviti_kewangan_id'=>$activity->id,'kod_aktiviti'=>'010801']);
$os=RujukanOs::firstOrCreate(['kod_objek'=>'23000','butiran_perbelanjaan'=>'Perhubungan dan Utiliti']);
if (!PemetaanOs::where('aktiviti_kewangan_id',$activity->id)->where('rujukan_os_id',$os->id)->exists())
    PemetaanOs::create(['aktiviti_kewangan_id'=>$activity->id,'rujukan_os_id'=>$os->id,'kod_aktiviti_id'=>$code->id,
        'singkatan_sumber'=>'PPN','butiran_asal'=>$os->butiran_perbelanjaan,'status_sumber'=>'Aktif']);
foreach ([null,$os->id] as $osId) TetapanAksesPtj::create(['ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$activity->id,
    'rujukan_os_id'=>$osId,'dibenarkan'=>true]);
$bid=Bidaan::forceCreate(['kitaran_id'=>$cycle->id,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$activity->id,'diaktifkan'=>true,'semakan'=>1])->fresh();
$estimate=Anggaran::forceCreate(['bidaan_id'=>$bid->id,'ptj_id'=>$ptj->id,'rujukan_os_id'=>$os->id,'diaktifkan'=>true,'semakan'=>1])->fresh();

$places=[];$actors=[];
for($i=0;$i<14;$i++){
    $place=TempatBertugas::create(['ptj_id'=>$ptj->id,'nama'=>'Sektor Ujian '.($i+1),'jenis'=>'sektor']);
    $actor=User::factory()->create(['name'=>'Penyedia Sintetik '.($i+1)]);
    $actor->forceFill(['is_active'=>true,'ptj_id'=>$ptj->id,'tempat_bertugas_id'=>$place->id,'google_subject'=>'race-'.Str::uuid()])->save();
    $actor->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$ptj->id,
        'aktiviti_kewangan_id'=>$activity->id,'tempat_bertugas_id'=>$place->id]);
    $places[]=$place;$actors[]=$actor;
}
function payload(User $actor, Bidaan $bid, Anggaran $estimate,array $row,string $clock): array {
    signIn($actor,$clock);$bid->refresh();$estimate->refresh();
    return ['draft_context'=>app(DrafSimpanSelamat::class)->issue($bid,[$estimate]),
        'operation_id'=>(string)Str::uuid(),'semakan_bidaan'=>$bid->semakan,'semakan_anggaran'=>$estimate->semakan,'rekod'=>[$row],'padam'=>[]];
}
function race(array $tasks): array {
    $dir=sys_get_temp_dir().'/abm-race-'.Str::uuid();
    check(mkdir($dir,0700),'Cannot create test barrier.');
    $workers=[];$locked=false;
    try {
        DB::select('select pg_advisory_lock(41620101, 8010)');
        $locked=true;
        foreach ($tasks as $i=>$task) {
            $task['ready']=$dir.'/ready-'.$i;
            $task['release']=$dir.'/release';
            $p=new Process([PHP_BINARY,__FILE__,'worker'],dirname(__DIR__),null,json_encode($task,JSON_THROW_ON_ERROR),45);
            $workers[]=$p;$p->start();
        }
        $until=microtime(true)+20;
        do {
            $ready=true;
            foreach($workers as $i=>$p) if (!is_file($dir.'/ready-'.$i)) {$ready=false;if(!$p->isRunning()) throw new RuntimeException('Worker exited before barrier. '.$p->getErrorOutput());}
            if($ready) break;
            usleep(20_000);
        } while(microtime(true)<$until);
        check($ready,'Workers did not reach barrier.');
        file_put_contents($dir.'/release','go');
        // Prove workers actually overlapped, not merely two sequential HTTP calls.
        $until=microtime(true)+15;
        do {
            $waiting=(int)DB::scalar("select count(*) from pg_locks where locktype='advisory' and classid=41620101 and objid=8010 and not granted");
            if($waiting>=count($workers))break;
            usleep(20_000);
        } while(microtime(true)<$until);
        check($waiting>=count($workers),'Expected simultaneous writers blocked on PostgreSQL lock.');
        DB::select('select pg_advisory_unlock(41620101, 8010)');$locked=false;
        $results=[];
        foreach($workers as $p) {
            $p->wait();
            check($p->isSuccessful(),'Child save failed: '.$p->getErrorOutput().$p->getOutput());
            $results[]=json_decode($p->getOutput(),true,flags:JSON_THROW_ON_ERROR);
        }
        return $results;
    }finally {
        if($locked)DB::select('select pg_advisory_unlock(41620101, 8010)');
        foreach($workers as $p) if($p->isRunning())$p->stop(1);
        foreach(glob($dir.'/*')?:[] as $file) unlink($file);
        rmdir($dir);
    }
}
$tasks=[];
foreach($actors as $i=>$actor){
    $row=['tempat_bertugas_id'=>$places[$i]->id,'kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>(string)(100+$i)];
    $tasks[]=['actor'=>$actor->id,'estimate'=>$estimate->id,'clock'=>$clock,'payload'=>payload($actor,$bid,$estimate,$row,$clock)];
}
$results=race($tasks);
check(count(array_filter($results,fn($r)=>$r['result']==='committed'))===14,'All independent sector rows must commit.');
check($estimate->butiran()->count()===14,'Independent record count mismatch.');
check($estimate->butiran()->pluck('tempat_bertugas_id')->unique()->count()===14,'Distinct workplaces must survive.');
// A second near-simultaneous wave works on 14 already-saved, distinct records.
$tasks=[];
foreach($actors as $i=>$actor){
    $original=$estimate->butiran()->where('tempat_bertugas_id',$places[$i]->id)->sole();
    $edit=['butiran_id'=>$original->id,'semakan_butiran'=>$original->semakan,'tempat_bertugas_id'=>$places[$i]->id,
        'kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>(string)(200+$i)];
    $tasks[]=['actor'=>$actor->id,'estimate'=>$estimate->id,'clock'=>$clock,'payload'=>payload($actor,$bid,$estimate,$edit,$clock)];
}
$results=race($tasks);
check(count(array_filter($results,fn($r)=>$r['result']==='committed'))===14,'All independent existing records must commit.');
check($estimate->butiran()->count()===14,'Existing edits must preserve source identities.');
$wide=User::factory()->create(['name'=>'Penyedia PTJ Sintetik']);
$wide->forceFill(['is_active'=>true,'ptj_id'=>$ptj->id,'google_subject'=>'race-wide-'.Str::uuid()])->save();
$wide->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaAnggaran,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$activity->id]);
$row=$estimate->butiran()->where('tempat_bertugas_id',$places[0]->id)->sole();
$tasks=[];
foreach([$actors[0],$wide] as $i=>$actor) {
    $edit=['butiran_id'=>$row->id,'semakan_butiran'=>$row->semakan,'tempat_bertugas_id'=>$places[0]->id,
        'kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>(string)(350+$i)];
    $tasks[]=['actor'=>$actor->id,'estimate'=>$estimate->id,'clock'=>$clock,'payload'=>payload($actor,$bid,$estimate,$edit,$clock)];
}
$results=race($tasks);$out=array_column($results,'result');sort($out);
check($out===['committed','conflict'],'Exactly one same-row writer must commit.');
check(in_array($row->fresh()->data_sumber->kadar,['350','351'],true),'Same-row value incorrect.');
check($estimate->butiran()->count()===14,'Same-row edit must not alter row count.');
// Prove submission and a concurrent late draft cannot both consume the same revision.
$wide->penugasanPeranan()->create(['peranan'=>Peranan::PenyediaBidaan,'ptj_id'=>$ptj->id,'aktiviti_kewangan_id'=>$activity->id]);
$wide->refresh();
$late=['tempat_bertugas_id'=>$places[1]->id,'kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>'999'];
$latePayload=payload($actors[1],$bid,$estimate,$late,$clock);
$tasks=[
    ['actor'=>$wide->id,'action'=>'submit','bid'=>$bid->id,'revision'=>$bid->fresh()->semakan,'clock'=>$clock],
    ['actor'=>$actors[1]->id,'estimate'=>$estimate->id,'clock'=>$clock,'payload'=>$latePayload],
];
$res=race($tasks);$out=array_column($res,'result');sort($out);
check($out===['committed','conflict'],'Submission and late save must not both commit the same baseline.');
if($res[0]['result']==='conflict'){
    check($estimate->butiran()->count()===15,'Committed late save disappeared.');
    signIn($wide,$clock);
    app(\App\Services\HantarBidaan::class)->hantar($bid->id,$bid->fresh()->semakan,0);
}else{
    check($estimate->butiran()->count()===14,'A late save altered the sealed submission.');
}
check(DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->count()===1,'Exactly one submission required.');
echo "Concurrent PostgreSQL integration: 14 independent new and 14 existing sector entries committed; same-row and submission/late-save contention each yielded one commit and one conflict.\n";
