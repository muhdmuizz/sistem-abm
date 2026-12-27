<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Services\AksesPeruntukan;
use App\Services\AksesModulLaporan;
use App\Services\AliranSemakanBidaan;
use App\Services\RuangBidaPeruntukan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UtamaController extends Controller
{
    public function __invoke(Request $request, AksesPeruntukan $access, RuangBidaPeruntukan $workspace, AliranSemakanBidaan $review, AksesModulLaporan $reportAccess)
    {
        $actor = $request->user();
        $admin = $workspace->admin($actor);
        $canUseBids = $workspace->canUse($actor);
        $reviewActivities = $admin ? [] : $review->queueActivities($actor);
        $canReview = $admin || $reviewActivities !== [];
        $canUseAnalysis = $reportAccess->canUse($actor, 'analisis');
        $canUseReports = $reportAccess->canUse($actor, 'laporan');
        $openDiscussions = $canReview
            ? DB::table('thread_semakan as thread')
                ->join('penghantaran_bidaan as submission', 'submission.id', '=', 'thread.penghantaran_id')
                ->join('bidaan as bid', 'bid.id', '=', 'submission.bidaan_id')
                ->when(! $admin, fn ($query) => $query->whereIn('bid.aktiviti_kewangan_id', $reviewActivities))
                ->whereIn('bid.status', [StatusBidaan::DalamSemakan->value, StatusBidaan::Dikembalikan->value])
                ->where('thread.terbuka', true)->count()
            : null;

        $assignments = $actor->penugasanPeranan
            ->whereIn('peranan', [Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran])
            ->filter(fn ($assignment) => !\App\Models\AktivitiKewangan::find($assignment->aktiviti_kewangan_id)?->skopTerhad() || app(\App\Services\SkopPeranan::class)->meliputi(
                $actor->id, $assignment->peranan, $assignment->ptj_id, $assignment->aktiviti_kewangan_id,
                $assignment->tempat_bertugas_id, false));
        $returns = collect();
        if ($assignments->isNotEmpty()) {
            $returns = DB::table('bidaan as bid')
                ->join('penghantaran_bidaan as submission', 'submission.bidaan_id', '=', 'bid.id')
                ->join('keputusan_bidaan as decision', 'decision.penghantaran_id', '=', 'submission.id')
                ->join('aktiviti_kewangans as activity', 'activity.id', '=', 'bid.aktiviti_kewangan_id')
                ->join('users as actor', 'actor.id', '=', 'decision.pelaku_id')
                ->join('kitarans as cycle', 'cycle.id', '=', 'bid.kitaran_id')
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
                ->get(['bid.id', 'bid.ptj_id', 'bid.aktiviti_kewangan_id', 'ptj.nama as ptj', 'activity.nama as activity', 'cycle.tahun as year',
                    'decision.alasan', 'decision.berlaku_pada', 'actor.name as pelaku'])
                ->filter(fn ($row) => $access->bolehAksesAktiviti($row->ptj_id, $row->aktiviti_kewangan_id));
        }

        return response()->view('abm.home', compact('returns', 'admin', 'canUseBids', 'canReview', 'openDiscussions', 'canUseAnalysis', 'canUseReports'))->header('Cache-Control', 'private, no-store');
    }
}
