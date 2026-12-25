<?php

namespace App\Http\Controllers;

use App\Services\AnalisisBidaan;
use App\Services\KonteksAnalisis;
use App\Services\SkopAnalisis;
use Illuminate\Http\Request;

final class AnalisisBidaanController extends Controller
{
    public function index(Request $request, SkopAnalisis $scope, AnalisisBidaan $analysis, KonteksAnalisis $context)
    {
        return response()->view('abm.analisis-bidaan',$context->resolve($request,$scope,$analysis))
            ->header('Cache-Control','private, no-store');
    }
}
