<?php

namespace App\Services;

use App\Models\Kitaran;
use App\Services\AnalisisBidaan;
use App\Services\SkopAnalisis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class KonteksAnalisis
{
    public function resolve(Request $request, SkopAnalisis $scope, AnalisisBidaan $analysis, bool $calculate=true, bool $allDetails=true, string $module='analisis'): array
    {
        abort_unless($scope->canUse($request->user()),403);
        $filters=$request->validate([
            'kitaran_id'=>'nullable|integer|min:1','fasa_id'=>'nullable|integer|min:1',
            'aktiviti_kewangan_id'=>'nullable|integer|min:1','ptj_id'=>'nullable|integer|min:1',
            'os'=>'nullable|regex:/^[0-9]{5}$/D','paparan'=>'nullable|in:semasa,muktamad',
            'banding'=>'nullable|integer|min:1900|max:2200','butiran'=>['nullable','string','max:359','regex:/^(semua|[0-9]{5}(,[0-9]{5})*)$/D'],
        ]);
        return DB::transaction(function () use ($request,$scope,$analysis,$filters,$calculate,$allDetails,$module) {
            // A stable read snapshot prevents mixing concurrently changed versions or imports.
            if (DB::transactionLevel()===1 && DB::connection()->getDriverName()==='pgsql') DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $cycles=Kitaran::orderByDesc('tahun')->get();
            $cycle=isset($filters['kitaran_id']) ? $cycles->firstWhere('id',(int)$filters['kitaran_id']) : $cycles->first();
            abort_if(isset($filters['kitaran_id']) && !$cycle,404);
            $phases=$cycle ? $cycle->fasa()->orderBy('tarikh_mula')->orderBy('id')->get() : collect();
            $phase=isset($filters['fasa_id']) ? $phases->firstWhere('id',(int)$filters['fasa_id']) : null;
            abort_if(isset($filters['fasa_id']) && !$phase,404);
            $pairs=$cycle ? $scope->pairs($request->user(),$phase,$module) : [];
            $activities=collect($pairs)->pluck('activity')->unique('id')->sortBy('nama')->values();
            if (isset($filters['aktiviti_kewangan_id'])) {
                abort_unless($activities->contains('id',(int)$filters['aktiviti_kewangan_id']),403);
                $pairs=array_filter($pairs,fn($p)=>$p['activity']->id===(int)$filters['aktiviti_kewangan_id']
                    || $p['activity']->aktiviti_induk_id===(int)$filters['aktiviti_kewangan_id']);
            }
            $ptjs=collect($pairs)->pluck('ptj')->unique('id')->sort(fn ($a,$b) => $a->hierarchyKey() <=> $b->hierarchyKey())->values();
            if (isset($filters['ptj_id'])) {
                abort_unless($ptjs->contains('id',(int)$filters['ptj_id']),403);
                $pairs=array_filter($pairs,fn($p)=>$p['ptj']->id===(int)$filters['ptj_id']);
            }
            $codes=collect($pairs)->flatMap(fn($p)=>$p['codes'])->unique()->sort()->map(fn($code)=>(string)$code)->values()->all();
            $selectedCodes=isset($filters['os']) ? [(string)$filters['os']] : $codes;
            abort_if(isset($filters['os']) && !in_array((string)$filters['os'],$codes,true),403);
            $expanded=($filters['butiran']??null)==='semua' ? $selectedCodes : array_values(array_unique(explode(',', $filters['butiran']??'')));
            if ($expanded===['']) $expanded=[];
            abort_if(array_diff($expanded,$selectedCodes)!==[],403);
            $expanded=array_values(array_intersect($selectedCodes,$expanded));
            $sources=$cycle ? $analysis->imports($cycle) : [];
            $years=array_keys($sources);
            $saved=$request->user()->tahun_perbandingan;
            $defaultCompare=in_array($saved,$years,true)?$saved:($years===[]?null:max($years));
            $compare=isset($filters['banding'])?(int)$filters['banding']:$defaultCompare;
            abort_if(isset($filters['banding']) && !in_array($compare,$years,true),404);
            $perspective=$filters['paparan']??'semasa';
            $report=$calculate&&$cycle?$analysis->report($cycle,$pairs,$selectedCodes,$sources,$perspective,$compare,$allDetails?$selectedCodes:$expanded):['rows'=>[],'current'=>null,'final'=>null,'incomplete'=>0,'unavailable'=>['semasa'=>0,'muktamad'=>0]];
            $query=array_filter($filters,fn($v)=>$v!==null); unset($query['butiran']);
            return compact('cycles','cycle','phases','phase','activities','ptjs','codes','years','compare','perspective','expanded','report','filters','query','pairs');
        });
    }
}