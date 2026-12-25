<?php

namespace App\Http\Controllers;

use App\Models\Kitaran;
use App\Services\AnalisisBidaan;
use App\Services\SkopAnalisis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TahunPerbandinganController extends Controller
{
    public function store(Request $request, SkopAnalisis $scope, AnalisisBidaan $analysis)
    {
        abort_unless($scope->canUse($request->user()), 403);
        $data=$request->validate(['kitaran_id'=>'required|integer|min:1','banding'=>'required|integer|min:1900|max:2200']);
        $cycle=Kitaran::findOrFail($data['kitaran_id']);
        abort_unless(array_key_exists((int)$data['banding'],$analysis->imports($cycle)),422);
        // Only the authenticated account's preference is mutable. Access revision,
        // other profiles and all financial tables are unaffected.
        DB::table('users')->where('id',$request->user()->id)->update(['tahun_perbandingan'=>(int)$data['banding']]);
        return response()->noContent()->header('Cache-Control','private, no-store');
    }
}