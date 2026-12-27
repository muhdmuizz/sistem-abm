<?php

namespace App\Http\Controllers;

use App\Audit\PeristiwaAudit;
use App\Models\Kitaran;
use App\Services\AnalisisBidaan;
use App\Services\JejakAudit;
use App\Services\KonteksAnalisis;
use App\Services\PenjanaPdf;
use App\Services\RumusanPdf;
use App\Services\SkopAnalisis;
use App\Services\SkopEkstrak;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;

final class JanaLaporanController extends Controller
{
    public function index(Request $request, SkopAnalisis $scope, AnalisisBidaan $analysis, KonteksAnalisis $context, RumusanPdf $summary)
    {
        abort_unless($scope->canUse($request->user()),403);
        $jenis=$request->validate(['jenis'=>'nullable|in:analisis,rumusan'])['jenis']??'analisis';
        if($jenis==='analisis') {
            $view=$context->resolve($request,$scope,$analysis,false,true,'laporan');
        } else {
            $view=$this->summaryContext($request,$summary);
        }
        return response()->view('abm.jana-laporan',$view+compact('jenis'))->header('Cache-Control','private, no-store');
    }

    private function summaryContext(Request $request, RumusanPdf $summary, bool $download=false): array
    {
        $filters=$request->validate(['kitaran_id'=>($download?'required':'nullable').'|integer|min:1',
            'paparan'=>'nullable|in:semasa,muktamad','bidaan_id'=>'nullable|integer|min:1']);
        $cycles=Kitaran::orderByDesc('tahun')->get();
        $cycle=isset($filters['kitaran_id'])?$cycles->firstWhere('id',(int)$filters['kitaran_id']):$cycles->first();
        abort_if(isset($filters['kitaran_id'])&&!$cycle,404);
        $perspective=$filters['paparan']??'semasa';
        $candidates=$cycle?$summary->candidates($request->user(),$cycle,$perspective):[];
        $candidate=isset($filters['bidaan_id'])?($candidates[(int)$filters['bidaan_id']]??null):null;
        abort_if(isset($filters['bidaan_id'])&&!$candidate,403);
        $options=$candidate?$summary->options($candidate):[];
        return compact('cycles','cycle','perspective','candidates','candidate','options');
    }

    public function download(Request $request, SkopAnalisis $scope, AnalisisBidaan $analysis, KonteksAnalisis $context,
        RumusanPdf $summary, PenjanaPdf $pdf, JejakAudit $audit)
    {
        abort_unless($scope->canUse($request->user()),403);
        $data=$request->validate(['jenis'=>'required|in:analisis,rumusan','kitaran_id'=>'required|integer|min:1',
            'alasan'=>'nullable|string|max:1000','os_ids'=>'nullable|array|max:50',
            'os_ids.*'=>['required','distinct','regex:/^(mystep|[1-9][0-9]{0,15})$/D']]);
        $reason=trim($data['alasan']??'');
        try {
            if($data['jenis']==='analisis') {
                $view=$context->resolve($request,$scope,$analysis,true,false,'laporan');
                abort_unless($view['cycle']&&$view['pairs'],403);
                $role=$request->user()->penugasanPeranan()->whereIn('peranan',array_map(fn($role)=>$role->value,app(\App\Services\AksesModulLaporan::class)->roles('laporan')))->firstOrFail()->peranan;
                $html=view('abm.pdf.analisis',$view)->render();
                $cycle=$view['cycle'];$perspective=$view['perspective'];
                $metadata=['jenis'=>'analisis','paparan'=>$perspective,'tahun_perbandingan'=>$view['compare'],
                    'penapis'=>$view['query'],'os_diperluas'=>$view['expanded']];
            } else {
                // Scope, identity, snapshots and all amounts resolve in one stable read.
                $item=DB::transaction(function() use($request,$summary,$data,$reason) {
                    if(DB::transactionLevel()===1&&DB::connection()->getDriverName()==='pgsql')DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
                    $view=$this->summaryContext($request,$summary,true);
                    if(!$view['candidate']||empty($data['os_ids']))throw ValidationException::withMessages(['os_ids'=>'Pilih Bidaan dan sekurang-kurangnya satu OS.']);
                    $keys=array_map('strval',$data['os_ids']);
                    return $view+['report'=>$summary->generate($request->user(),$view['candidate'],$view['perspective'],$keys,$reason)];
                });
                $cycle=$item['cycle'];$perspective=$item['perspective'];$role=$item['candidate']['role'];
                $html=view('abm.pdf.rumusan',$item['report']+compact('cycle'))->render();
                $metadata=['jenis'=>'rumusan','paparan'=>$perspective,'bidaan_id'=>$item['candidate']['bid']->id,'os'=>$data['os_ids']];
            }
            $bytes=$pdf->render($html);
            // Only scope/outcome metadata; no individual payroll or financial contents.
            $audit->jalankan($role,fn()=>new PeristiwaAudit('export.pdf_generated','kitarans',(string)$cycle->id,
                selepas:$metadata,alasan:$reason?:null,kitaranId:$cycle->id));
        } catch(DomainException|DecryptException|JsonException $exception) {
            throw ValidationException::withMessages(['jenis'=>'Snapshot atau sumber tidak dapat disahkan. Pilih skop lain atau semak rekod.']);
        }
        $filename='ABM-'.$cycle->tahun.'-'.$data['jenis'].'-'.$perspective.'.pdf';
        return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$filename.'"',
            'Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff']);
    }
}
