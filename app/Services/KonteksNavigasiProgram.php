<?php

namespace App\Services;

use App\Models\Bidaan;
use Illuminate\Http\Request;

class KonteksNavigasiProgram
{
    public function asal(Request $request, Bidaan $bid): array
    {
        $id = $request->query('asal_anggaran');
        if (!is_string($id) || !ctype_digit($id)) return [];
        $estimate = $bid->anggaran()->whereKey($id)->where('diaktifkan', true)->first();
        if (!$estimate || !app(RuangBidaPeruntukan::class)->catalogue($request->user(), $bid)->contains('id', $estimate->rujukan_os_id)) {
            return [];
        }
        return ['asal_anggaran'=>$estimate->id];
    }
}
