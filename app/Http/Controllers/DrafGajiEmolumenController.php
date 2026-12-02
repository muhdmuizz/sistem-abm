<?php

namespace App\Http\Controllers;

use App\Services\DrafGajiEmolumen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DrafGajiEmolumenController extends Controller
{
    public function show(Request $request, int $bid, DrafGajiEmolumen $drafts): JsonResponse
    {
        $data = $request->validate(['tempat_bertugas_id' => 'nullable|integer|min:1']);
        $workplace = isset($data['tempat_bertugas_id']) ? (int) $data['tempat_bertugas_id'] : null;

        return response()->json($drafts->bukaTempat($bid, $workplace))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $bid, DrafGajiEmolumen $drafts): JsonResponse
    {
        $data = $request->validate([
            'tempat_bertugas_id' => 'nullable|integer|min:1',
            'revision' => 'required|integer|min:0',
            'draft' => 'required|array',
            'reason' => 'nullable|string|max:1000',
        ]);
        $workplace = isset($data['tempat_bertugas_id']) ? (int) $data['tempat_bertugas_id'] : null;
        $revision = $drafts->simpanTempat($bid, (int) $data['revision'], $workplace, $data['draft'], $data['reason'] ?? null);

        return response()->json(['revision' => $revision])->header('Cache-Control', 'private, no-store');
    }
}
