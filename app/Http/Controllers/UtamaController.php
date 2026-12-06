<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Services\AksesPeruntukan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UtamaController extends Controller
{
    public function __invoke(Request $request, AksesPeruntukan $access)
    {
        $assignments = $request->user()->penugasanPeranan
            ->whereIn('peranan', [Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran]);
        $returns = collect();
        if ($assignments->isNotEmpty()) {
            $returns = DB::table('bidaan as bid')
                ->join('penghantaran_bidaan as submission', 'submission.bidaan_id', '=', 'bid.id')
                ->join('keputusan_bidaan as decision', 'decision.penghantaran_id', '=', 'submission.id')
                ->join('aktiviti_kewangans as activity', 'activity.id', '=', 'bid.aktiviti_kewangan_id')
                ->join('users as actor', 'actor.id', '=', 'decision.pelaku_id')
                ->join('ptjs as ptj', 'ptj.id', '=', 'bid.ptj_id')
                ->where('bid.status', StatusBidaan::Dikembalikan->value)
                ->where('decision.tindakan', 'pulang')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('penghantaran_bidaan as newer')
                    ->whereColumn('newer.bidaan_id', 'bid.id')->whereColumn('newer.versi', '>', 'submission.versi'))
                ->where(function ($query) use ($assignments) {
                    foreach ($assignments as $assignment) {
                        $query->orWhere(fn ($scope) => $scope->where('bid.ptj_id', $assignment->ptj_id)
                            ->where('bid.aktiviti_kewangan_id', $assignment->aktiviti_kewangan_id));
                    }
                })
                ->orderByDesc('decision.berlaku_pada')
                ->get(['bid.id', 'bid.ptj_id', 'bid.aktiviti_kewangan_id', 'ptj.nama as ptj', 'activity.nama as activity',
                    'decision.alasan', 'decision.berlaku_pada', 'actor.name as pelaku'])
                ->filter(fn ($row) => $access->bolehAksesAktiviti($row->ptj_id, $row->aktiviti_kewangan_id));
        }

        return response()->view('abm.home', compact('returns'))->header('Cache-Control', 'private, no-store');
    }
}
