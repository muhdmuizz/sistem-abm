<?php

namespace App\Http\Controllers;

use App\Models\Bidaan;
use App\Services\AksesPeruntukan;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Services\PakaianSeragamJik;
use App\Services\PengaktifanKewangan;
use App\Services\DefinisiMystep;
use App\Services\KatalogDefinisiAnggaran;
use App\Services\RuangAnggaran;
use App\Services\RumusanMystep;
use App\Services\RumusanSewaan;
use App\Services\RumusanLebihMasa;
use App\Services\RumusanPerbelanjaan;
use App\Services\DefinisiLebihMasa;
use App\Services\RuangBidaPeruntukan;
use App\Services\SkopPeranan;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AnggaranController extends Controller
{
    private function context(Request $request, int $bid, RuangBidaPeruntukan $workspace): Bidaan
    {
        $record = Bidaan::findOrFail($bid);
        abort_unless($workspace->canView($request->user(), $record->ptj_id, $record->aktiviti_kewangan_id), 403);
        return $record->load(['ptj', 'aktivitiKewangan', 'kitaran']);
    }

    private function navigation(Request $request, Bidaan $bid, RuangBidaPeruntukan $workspace): Collection
    {
        $catalogue = $workspace->catalogue($request->user(), $bid);
        $estimates = $bid->anggaran()->whereIn('rujukan_os_id', $catalogue->pluck('id'))->get()->keyBy('rujukan_os_id');
        $myStepIds = app(\App\Services\RuangMystep::class)->options($request->user(), $bid)->pluck('os.id');
        $myStepUrl = route('mystep.show', $bid->id);

        return $catalogue->map(function ($os) use ($request, $bid, $workspace, $estimates, $myStepIds, $myStepUrl) {
            $estimate = $estimates->get($os->id);
            $active = (bool) $estimate?->diaktifkan;
            if ($active) {
                $url = route('estimates.show', [$bid->id, $estimate->id]);
            } else {
                $activation = $workspace->activation($request->user(), $bid->kitaran_id, $bid->ptj_id,
                    $bid->aktiviti_kewangan_id, $bid, $os, $estimate);
                $url = $activation['allowed'] ? route('bids.os-form', [$bid->id, $os->id])
                    : route('bids.show', $bid->id).'#os-'.$os->id;
            }
            $isMystep = $myStepIds->contains($os->id);
            return ['os' => $os, 'active' => $active, 'url' => $isMystep ? $myStepUrl : $url,
                'displayLabel' => $isMystep ? 'MySTEP' : $os->butiran_perbelanjaan];
        })->values();
    }

    public function show(Request $request, int $bid, int $estimate, RuangBidaPeruntukan $workspace, RuangAnggaran $rows)
    {
        $record = $this->context($request, $bid, $workspace);
        $request->validate(['page' => 'nullable|integer|min:1', 'audit_page' => 'nullable|integer|min:1']);
        $estimateRecord = $record->anggaran()->whereKey($estimate)->firstOrFail();
        $navigation = $this->navigation($request, $record, $workspace);
        $index = $navigation->search(fn ($item) => $item['os']->id === $estimateRecord->rujukan_os_id);
        abort_if($index === false, 404);
        abort_unless($estimateRecord->diaktifkan, 409, 'OS belum aktif. Kembali ke senarai OS untuk menyemak pengaktifan.');
        $projection = app(PakaianSeragamJik::class);
        if ($projection->applies($record, $navigation[$index]['os'])) {
            $actor = $request->user();
            $preparing = in_array($record->status, [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan], true);
            $canRead = $projection->canSeeHeadcount($actor, $record);
            $canEditJik = $preparing && app()->environment('local') && app(SkopPeranan::class)->meliputi(
                $actor->id, Peranan::PenyediaAnggaran, $record->ptj_id, $record->aktiviti_kewangan_id,
            ) && ($workspace->admin($actor) || $workspace->open($record->kitaran_id, $record->ptj_id, $record->aktiviti_kewangan_id));
            $payroll = $navigation->filter(fn ($item) => in_array($item['os']->kod_objek, PengaktifanKewangan::PAYROLL_OS, true));
            $canOpenJik = $canEditJik && $payroll->count() === 3 && $payroll->every(fn ($item) => $item['active']
                && ($workspace->admin($actor) || app(AksesPeruntukan::class)->bolehAksesOs(
                    $record->ptj_id, $record->aktiviti_kewangan_id, $item['os']->id,
                )));
            return response()->view('abm.estimates.uniform-jik', [
                'bid' => $record, 'uniform' => $preparing && $canRead ? $projection->forBid($record) : null,
                'canRead' => $canRead, 'preparing' => $preparing, 'canOpenJik' => $canOpenJik, 'canEditJik' => $canEditJik,
                'os' => $navigation[$index]['os'], 'navigation' => $navigation,
                'previous' => $index > 0 ? $navigation[$index - 1] : null, 'next' => $navigation->get($index + 1),
            ])->header('Cache-Control', 'private, no-store');
        }
        $os = $navigation[$index]['os'];
        $definition = app(KatalogDefinisiAnggaran::class)->untuk($os, $record);
        $summary = null;
        $rentalSummary = null;
        $expenseSummary = null;
        $overtimeSummary = null;
        $sources = null;
        $scoped = $rows->sources($request->user(), $record, $estimateRecord);

        if ($definition instanceof DefinisiMystep && $os->butiran_perbelanjaan === 'MySTEP') {
            $summary = app(RumusanMystep::class)->aggregate($definition,
                $scoped->without('tempatBertugas')->select(['id', 'data_sumber'])->lazyById());
        } elseif (app(RumusanSewaan::class)->supports($definition)) {
            $rentalSummary = app(RumusanSewaan::class)->aggregate($definition,
                $scoped->addSelect('data_sumber')->lazyById());
        } elseif ($definition instanceof DefinisiLebihMasa) {
            $overtimeSummary = app(RumusanLebihMasa::class)->aggregate($definition,
                $scoped->addSelect('data_sumber')->without('tempatBertugas')->lazyById());
        } elseif (app(RumusanPerbelanjaan::class)->specification($definition) !== null) {
            $expenseSummary = app(RumusanPerbelanjaan::class)->aggregate($definition,
                $scoped->addSelect(['data_sumber', 'program_aktiviti_id'])->lazyById());
        } else {
            $sources = $scoped->orderByDesc('updated_at')->orderByDesc('id')->paginate(25)->withQueryString();
        }

        if ($sources?->isEmpty() && $sources->total() > 0) {
            $parameters = [$record->id, $estimateRecord->id, 'page' => $sources->lastPage()];
            if ($request->filled('audit_page')) { $parameters['audit_page'] = $request->integer('audit_page'); }
            return redirect()->route('estimates.show', $parameters);
        }
        $history = $rows->history($request->user(), $record, $estimateRecord)
            ->orderByDesc('berlaku_pada')->orderByDesc('id')->paginate(25, ['*'], 'audit_page')->withQueryString();
        if ($history->isEmpty() && $history->total() > 0) {
            return redirect()->route('estimates.show', [$record->id, $estimateRecord->id,
                'page' => $sources?->currentPage(), 'audit_page' => $history->lastPage()]);
        }
        $navForDisplay = $navigation->unique('url')->values();
        $visibleIndex = $navForDisplay->search(fn ($item) => $item['url'] === $navigation[$index]['url']);

        return view('abm.estimates.show', ['bid' => $record, 'estimate' => $estimateRecord,
            'os' => $os, 'navigation' => $navForDisplay, 'sources' => $sources, 'history' => $history,
            'mystepSummary' => $summary, 'rentalSummary' => $rentalSummary,
            'expenseSummary' => $expenseSummary, 'overtimeSummary' => $overtimeSummary,
            'previous' => $visibleIndex > 0 ? $navForDisplay[$visibleIndex - 1] : null,
            'next' => $navForDisplay->get($visibleIndex + 1),
            'editorAvailable' => $definition !== null,
            'open' => $workspace->open($record->kitaran_id, $record->ptj_id, $record->aktiviti_kewangan_id)]);
    }

    public function navigate(Request $request, int $bid, RuangBidaPeruntukan $workspace)
    {
        $record = $this->context($request, $bid, $workspace);
        $data = $request->validate(['os_id' => 'required|integer|min:1']);
        $target = $this->navigation($request, $record, $workspace)->first(fn ($item) => $item['os']->id === (int) $data['os_id']);
        abort_unless($target, 404);
        // Only server-generated, freshly scoped destinations; GET never activates an OS.
        return redirect($target['url']);
    }
}
