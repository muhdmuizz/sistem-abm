<?php

namespace App\Http\Controllers;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Kitaran;
use App\Models\RujukanOs;
use App\Services\EkstrakGaji;
use App\Services\EkstrakWorkbook;
use App\Services\JejakAudit;
use App\Services\KonteksEkstrakBidaan;
use App\Services\SkopEkstrak;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

final class EkstrakExcelController extends Controller
{
    public function index(Request $request,SkopEkstrak $scope)
    {
        abort_unless($scope->canUse($request->user()),403);
        $filters=$request->validate(['kitaran_id'=>'nullable|integer|min:1','paparan'=>'nullable|in:semasa,muktamad']);
        $cycles=Kitaran::orderByDesc('tahun')->get();
        $cycle=isset($filters['kitaran_id'])?$cycles->firstWhere('id',(int)$filters['kitaran_id']):$cycles->first();
        abort_if(isset($filters['kitaran_id'])&&!$cycle,404);
        $perspective=$filters['paparan']??'semasa';
        $candidates=$cycle?$scope->candidates($request->user(),$cycle,$perspective):[];
        // Presentation order only; the export selection and snapshot logic are unchanged.
        $activityOrder=AktivitiKewangan::whereIn('id',collect($candidates)->pluck('bid.aktiviti_kewangan_id')->unique())->susunHierarki()->pluck('id')->flip();
        $candidates=collect($candidates)->sort(fn($a,$b)=>($a['bid']->ptj->hierarchyKey() <=> $b['bid']->ptj->hierarchyKey())
            ?: ($activityOrder[$a['bid']->aktiviti_kewangan_id] <=> $activityOrder[$b['bid']->aktiviti_kewangan_id]) ?: ($a['bid']->id <=> $b['bid']->id))->all();
        $refs=collect($candidates)->flatMap(fn($c)=>$c['refs'])->unique()->all();
        $objects=RujukanOs::whereIn('id',$refs)->orderBy('kod_objek')->orderBy('butiran_perbelanjaan')->get();
        // Advisory UI metadata only: derive the reason condition from already-authorised
        // candidate/OS identities, without opening any payroll payload. POST rechecks it.
        $canExportAll=$scope->canExportAll($request->user());
        $adminCurrent=$perspective==='semasa'&&$canExportAll;
        $reasonBidIds=[];$reasonOsIds=[];
        if($adminCurrent) {
            $drafts=array_filter($candidates,fn($c)=>$c['draft']&&$c['payrollDetail']);
            $payrollIds=$objects->filter(fn($o)=>in_array((string)$o->kod_objek,EkstrakGaji::CODES,true))->modelKeys();
            if($drafts&&$payrollIds) {
                $active=DB::table('anggaran')->whereIn('bidaan_id',array_keys($drafts))
                    ->whereIn('rujukan_os_id',$payrollIds)->where('diaktifkan',true)->get(['bidaan_id','rujukan_os_id']);
                foreach($active as $estimate) {
                    if(!in_array($estimate->rujukan_os_id,$drafts[$estimate->bidaan_id]['refs']))continue;
                    $reasonBidIds[]=(int)$estimate->bidaan_id;
                    $reasonOsIds[]=(int)$estimate->rujukan_os_id;
                }
            }
        }
        return response()->view('abm.ekstrak-excel',compact('cycles','cycle','perspective','candidates','objects','canExportAll','adminCurrent','reasonBidIds','reasonOsIds'))
            ->header('Cache-Control','private, no-store');
    }

    public function download(Request $request,SkopEkstrak $scope,KonteksEkstrakBidaan $context,EkstrakWorkbook $file,JejakAudit $audit)
    {
        abort_unless($scope->canUse($request->user()),403);
        $data=$request->validate([
            'kitaran_id'=>'required|integer|min:1','paparan'=>'required|in:semasa,muktamad',
            'skop'=>'required|in:keseluruhan,bidaan,os,program',
            'bidaan_ids'=>'nullable|array|max:350','bidaan_ids.*'=>'required|integer|min:1|distinct',
            'os_ids'=>'nullable|array|max:50','os_ids.*'=>'required|integer|min:1|distinct',
            'alasan'=>'nullable|string|max:1000',
        ]);
        abort_if($data['skop']==='keseluruhan'&&!$scope->canExportAll($request->user()),403);
        $path=tempnam(storage_path('app/private'),'abm-xlsx-');
        abort_unless($path!==false,503,'Fail ekstrak tidak dapat disediakan.');
        try {
            $cycle=DB::transaction(function() use($request,$scope,$context,$file,$audit,$data,$path) {
                if(DB::transactionLevel()===1&&DB::connection()->getDriverName()==='pgsql')DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                // Recheck the full-export permission using the transaction snapshot before reading financial payloads.
                abort_if($data['skop']==='keseluruhan'&&!$scope->canExportAll($request->user()),403);
                $cycle=Kitaran::findOrFail($data['kitaran_id']);
                $candidates=$scope->candidates($request->user(),$cycle,$data['paparan']);
                $chosenBids=array_map('intval',$data['bidaan_ids']??[]);
                $chosenOs=array_map('intval',$data['os_ids']??[]);
                if(in_array($data['skop'],['bidaan','program'],true)) {
                    if($chosenBids===[])throw ValidationException::withMessages(['bidaan_ids'=>'Pilih sekurang-kurangnya satu Bidaan.']);
                    abort_if(array_diff($chosenBids,array_keys($candidates))!==[],403);
                    $candidates=array_intersect_key($candidates,array_flip($chosenBids));
                } elseif($chosenBids!==[]) abort(422,'Pilihan Bidaan tidak sepadan dengan skop.');
                if($data['skop']==='os') {
                    if($chosenOs===[])throw ValidationException::withMessages(['os_ids'=>'Pilih sekurang-kurangnya satu OS.']);
                    abort_if(array_diff($chosenOs,collect($candidates)->flatMap(fn($c)=>$c['refs'])->all())!==[],403);
                    foreach($candidates as &$candidate)$candidate['refs']=array_values(array_intersect($candidate['refs'],$chosenOs));
                    unset($candidate);
                    $candidates=array_filter($candidates,fn($c)=>$c['refs']!==[]);
                } elseif($chosenOs!==[]) abort(422,'Pilihan OS tidak sepadan dengan skop.');
                if($candidates===[])throw ValidationException::withMessages(['skop'=>'Tiada Bidaan dalam skop dan paparan ini.']);
                $objects=RujukanOs::whereIn('id',collect($candidates)->flatMap(fn($c)=>$c['refs'])->unique())->pluck('kod_objek','id');
                $programmesOnly=$data['skop']==='program';
                $payroll=!$programmesOnly&&($data['skop']!=='os'||$objects->contains(fn($code)=>in_array((string)$code,EkstrakGaji::CODES,true)));
                $expenses=!$programmesOnly&&($data['skop']!=='os'||$objects->contains(fn($code)=>!in_array((string)$code,EkstrakGaji::CODES,true)));
                // Existing Superadmin reason requirement for opening working payroll data.
                $adminReason=$request->user()->penugasanPeranan()->where('peranan',Peranan::Superadmin)->exists()
                    && collect($candidates)->contains(fn($c)=>$c['draft']&&$c['payrollDetail']&&$payroll
                        &&$c['bid']->anggaran()->where('diaktifkan',true)->whereIn('rujukan_os_id',
                            collect($c['refs'])->filter(fn($id)=>in_array((string)($objects[$id]??''),EkstrakGaji::CODES,true))->values()->all())->exists());
                $reason=trim($data['alasan']??'');
                if($adminReason&&$reason==='')throw ValidationException::withMessages(['alasan'=>'Nyatakan alasan akses Superadmin bagi ekstrak draf Gaji & Emolumen.']);
                $bundles=(function() use($candidates,$context,$data,$programmesOnly,$objects) {
                    foreach($candidates as $candidate) {
                        $bid=$candidate['bid'];$refs=$candidate['refs'];
                        if($programmesOnly)$refs=array_values(array_filter($refs,fn($id)=>!in_array((string)($objects[$id]??''),EkstrakGaji::CODES,true)));
                        if($candidate['draft'])$result=$context->draft($bid,$refs,!$programmesOnly&&$candidate['payrollDetail'],$candidate['place'],$programmesOnly);
                        else {
                            // Reuse the already authorised submission identity, not a client supplied snapshot.
                            $submission=DB::table('penghantaran_bidaan')->where('bidaan_id',$bid->id)->where('id',$candidate['submission']->id)->first();
                            abort_unless($submission,409);
                            $result=$context->submitted($bid,$submission,$refs,$data['paparan']==='muktamad',!$programmesOnly&&$candidate['payrollDetail'],$candidate['place']);
                        }
                        yield ['bid'=>$bid,'refs'=>$refs,'wholeBid'=>$data['skop']!=='os','data'=>$result];
                    }
                })();
                $counts=$file->write($path,$bundles,$payroll,$expenses,$programmesOnly);
                // Audit only scope and counts, never export contents/names/salaries.
                $role=reset($candidates)['role'];
                $audit->jalankan($role,fn()=>new PeristiwaAudit('export.xlsx_generated','kitarans',(string)$cycle->id,
                    selepas:['skop'=>$data['skop'],'paparan'=>$data['paparan'],'bilangan_bidaan'=>count($candidates),
                    'bidaan'=>array_keys($candidates),'os'=>$chosenOs,'bilangan_baris'=>$counts],
                    alasan:$reason?:null,kitaranId:$cycle->id));
                return $cycle;
            });
        } catch(DomainException|DecryptException|JsonException $exception) {
            @unlink($path);
            // Do not expose encrypted or private source content in errors.
            $message=$exception instanceof DomainException?$exception->getMessage():'Snapshot atau sumber tidak dapat disahkan. Pilih skop lain atau semak rekod.';
            throw ValidationException::withMessages(['skop'=>$message]);
        } catch(Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
        return response()->download($path,'ABM-'.$cycle->tahun.'-'.$data['paparan'].'-'.$data['skop'].'.xlsx',
            ['Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff',
                'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }
}
