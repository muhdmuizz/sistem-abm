<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use App\Services\PengaktifanKewangan;
use App\Services\RuangBidaPeruntukan;
use App\Services\SkopPeranan;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BidaPeruntukanController extends Controller
{
    public function index(Request $request, RuangBidaPeruntukan $workspace)
    {
        abort_unless($workspace->canUse($request->user()), 403);
        $data = $request->validate(['kitaran_id' => 'nullable|integer|min:1', 'ptj_id' => 'nullable|integer|min:1']);
        $cycles = Kitaran::orderByDesc('tahun')->get();
        $actor = $request->user();
        $selectPtj = $workspace->admin($actor);
        $ptjs = $workspace->ptjs($actor);
        if (! $selectPtj) {
            $ptjs = $ptjs->where('id', $actor->ptj_id)->values();
        }
        // Descending source order prefers the later year if equally close.
        $currentYear = now()->year;
        $cycle = isset($data['kitaran_id']) ? $cycles->firstWhere('id', (int) $data['kitaran_id'])
            : $cycles->sortBy(fn ($option) => abs($option->tahun - $currentYear))->first();
        $ptj = isset($data['ptj_id']) ? $ptjs->firstWhere('id', (int) $data['ptj_id'])
            : ($selectPtj ? null : $ptjs->first());
        abort_if(isset($data['kitaran_id']) && ! $cycle, 404);
        abort_if(isset($data['ptj_id']) && ! $ptj, 403);
        $cards = collect();
        if ($cycle && $ptj) {
            $activities = $workspace->activities($request->user(), $ptj);
            $bids = Bidaan::where('kitaran_id', $cycle->id)->where('ptj_id', $ptj->id)
                ->whereIn('aktiviti_kewangan_id', $activities->pluck('id'))->get()->keyBy('aktiviti_kewangan_id');
            $cards = $activities->map(fn ($activity) => ['activity' => $activity, 'bid' => $bids->get($activity->id),
                'activation' => $workspace->activation($request->user(), $cycle->id, $ptj->id, $activity->id, $bids->get($activity->id)),
                'deactivation' => $bids->get($activity->id)?->diaktifkan
                    ? $workspace->bidDeactivation($request->user(), $bids->get($activity->id)) : null]);
        }
        return view('abm.bids.index', compact('cycles', 'ptjs', 'cycle', 'ptj', 'cards', 'selectPtj'));
    }

    private function bidContext(Request $request, int $bid, RuangBidaPeruntukan $workspace): Bidaan
    {
        $record = Bidaan::findOrFail($bid);
        abort_unless($workspace->canView($request->user(), $record->ptj_id, $record->aktiviti_kewangan_id), 403);
        return $record->load(['ptj', 'aktivitiKewangan', 'kitaran']);
    }



    public function show(Request $request, int $bid, RuangBidaPeruntukan $workspace)
    {
        $record = $this->bidContext($request, $bid, $workspace);
        $cards = $this->osCards($request, $record, $workspace);
        $open = $workspace->open($record->kitaran_id, $record->ptj_id, $record->aktiviti_kewangan_id);
        [$payrollCards, $otherCards] = $cards->partition(fn ($card) =>
            in_array($card['os']->kod_objek, PengaktifanKewangan::PAYROLL_OS, true));
        $payrollActivation = $this->payrollActivation($payrollCards);

        $canSubmit = $open && in_array($record->status, [\App\Enums\StatusBidaan::DalamPenyediaan, \App\Enums\StatusBidaan::Dikembalikan], true)
            && $request->user()->penugasanPeranan()->where('peranan', Peranan::PenyediaBidaan->value)
                ->where('ptj_id', $record->ptj_id)->where('aktiviti_kewangan_id', $record->aktiviti_kewangan_id)->exists();

        $mystepIds = app(\App\Services\RuangMystep::class)->options($request->user(), $record)->pluck('os.id');
        [$mystepCards, $otherCards] = $otherCards->partition(fn ($card) => $mystepIds->contains($card['os']->id));

        $previouslySubmitted = $canSubmit && DB::table('penghantaran_bidaan')->where('bidaan_id', $record->id)->exists();
        $submissionReadiness = app(SkopPeranan::class)->meliputi(
            $request->user()->id, Peranan::PenyediaBidaan, $record->ptj_id, $record->aktiviti_kewangan_id,
        ) || app(SkopPeranan::class)->meliputi(
            $request->user()->id, Peranan::PenyediaAnggaran, $record->ptj_id, $record->aktiviti_kewangan_id,
        ) ? app(\App\Services\KesediaanPenghantaran::class)->semak(
            $record, $cards->pluck('os.id')->all(), pratontonHasil: $previouslySubmitted,
        ) : null;

        return view('abm.bids.show', [
            'canSubmit' => $canSubmit,
            'requiresJustification' => $previouslySubmitted && ($submissionReadiness['ready'] ?? false)
                && app(\App\Services\HantarBidaan::class)->requiresJustification($record, $submissionReadiness['projected_results']),
            'phaseWindows' => app(\App\Services\PembukaanFasa::class)->applicableWindows(
                $record->kitaran_id, $record->ptj_id, $record->aktiviti_kewangan_id,
            ),
            'reviewHistory' => app(\App\Services\AliranSemakanBidaan::class)->history($record->id),
            'isReviewPreparer' => $request->user()->penugasanPeranan->contains(fn ($role) =>
                in_array($role->peranan, [Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran], true)
                && $role->ptj_id === $record->ptj_id && $role->aktiviti_kewangan_id === $record->aktiviti_kewangan_id),
            'submissionReadiness' => $submissionReadiness,
            'bid' => $record, 'cards' => $cards, 'open' => $open,
            'payrollCards' => $payrollCards, 'otherCards' => $otherCards, 'mystepCards' => $mystepCards,
            'payrollActivation' => $payrollActivation,
            'canViewPrograms' => $workspace->canViewPrograms($request->user(), $record),
            'canOpenPayrollEditor' => $this->canOpenPayrollEditor($request, $record, $workspace, $payrollActivation),
            'canOpenPayrollSummary' => $payrollActivation['active'] && $this->canViewPayrollSummary($request, $record),
        ]);
    }

    public function submit(Request $request, int $bid, \App\Services\HantarBidaan $submission)
    {
        $data = $request->validate([
            'semakan' => 'required|integer|min:0',
            'semakan_gaji' => 'required|integer|min:0',
            'justifikasi' => 'nullable|string|max:1000',
        ]);
        $version = $submission->hantar($bid, (int) $data['semakan'], (int) $data['semakan_gaji'], $data['justifikasi'] ?? null);

        return $request->expectsJson()
            ? response()->json(['versi' => $version], 201)
            : redirect()->route('bids.show', $bid)->with('status', 'Bidaan dihantar untuk semakan.');
    }

    private function osCards(Request $request, Bidaan $bid, RuangBidaPeruntukan $workspace): \Illuminate\Support\Collection
    {
        $catalogue = $workspace->catalogue($request->user(), $bid);
        $canManage = $bid->diaktifkan && $bid->status === \App\Enums\StatusBidaan::DalamPenyediaan
            && app(SkopPeranan::class)->meliputi($request->user()->id, Peranan::PenyediaAnggaran,
                $bid->ptj_id, $bid->aktiviti_kewangan_id);
        $estimates = $bid->anggaran()->whereIn('rujukan_os_id', $catalogue->pluck('id'))->get()->keyBy('rujukan_os_id');

        return $catalogue->map(fn ($os) => ['os' => $os, 'estimate' => $estimates->get($os->id),
            'deactivation' => $canManage && $estimates->get($os->id)?->diaktifkan,
            'activation' => $workspace->activation($request->user(), $bid->kitaran_id, $bid->ptj_id,
                $bid->aktiviti_kewangan_id, $bid, $os, $estimates->get($os->id))]);
    }

    private function payrollActivation(\Illuminate\Support\Collection $cards): array
    {
        $mapped = $cards->pluck('os.kod_objek')->values()->all() === PengaktifanKewangan::PAYROLL_OS;
        $pending = $cards->reject(fn ($card) => $card['estimate']?->diaktifkan);
        $blocked = $pending->first(fn ($card) => ! $card['activation']['allowed']);

        return [
            'active' => $mapped && $pending->isEmpty(),
            'allowed' => $mapped && $pending->isNotEmpty() && $blocked === null,
            'selector' => $pending->first()['os']->id ?? null,
            'explanation' => $mapped ? ($blocked['activation']['explanation'] ?? null) : 'Pemetaan atau akses bagi ketiga-tiga OS belum tersedia.',
            'needs_reason' => $cards->contains(fn ($card) => $card['activation']['needs_reason']),
            'role_override' => $cards->contains(fn ($card) => $card['activation']['role_override']),
            'central' => $cards->every(fn ($card) => $card['activation']['central']),
            'open' => $cards->every(fn ($card) => $card['activation']['open']),
        ];
    }

    /** Advisory entry-point visibility only; the permanent service rechecks every write/read guard. */
    private function canOpenPayrollEditor(Request $request, Bidaan $record, RuangBidaPeruntukan $workspace, array $activation): bool
    {
        if (! $record->diaktifkan || ! $activation['active'] || ! in_array($record->status, [
            StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan,
        ], true)) {
            return false;
        }

        $actor = $request->user();
        if (! $workspace->admin($actor) && (! $activation['central'] || ! $activation['open'])) {
            return false;
        }
        $roles = app(SkopPeranan::class);
        $wide = $roles->meliputi($actor->id, Peranan::PenyediaAnggaran, $record->ptj_id, $record->aktiviti_kewangan_id);
        if ($record->ptj->kategori !== 'PPD') {
            return $wide;
        }

        $costCentres = \App\Services\RujukanIpg::payrollWorkplaces(TempatBertugas::where('ptj_id', $record->ptj_id), $record->aktivitiKewangan);
        if ($wide) {
            return $record->aktivitiKewangan->ialahPpnKanonik() || $costCentres->exists();
        }

        return $actor->tempat_bertugas_id !== null && $roles->meliputi(
            $actor->id, Peranan::PenyediaAnggaran, $record->ptj_id, $record->aktiviti_kewangan_id,
            $actor->tempat_bertugas_id,
        ) && $costCentres->whereKey($actor->tempat_bertugas_id)->exists();
    }

    private function canViewPayrollSummary(Request $request, Bidaan $record): bool
    {
        return $record->diaktifkan && app(SkopPeranan::class)->meliputi(
            $request->user()->id, Peranan::PenyediaBidaan, $record->ptj_id, $record->aktiviti_kewangan_id,
        );
    }

    /** Aggregate-only: reuse the same authorised draft/revision or submitted-snapshot report as Analisis Bidaan. */
    public function gajiSummary(Request $request, int $bid, RuangBidaPeruntukan $workspace,
        \App\Services\SkopAnalisis $scope, \App\Services\AnalisisBidaan $analysis)
    {
        return DB::transaction(function () use ($request, $bid, $workspace, $scope, $analysis) {
            if (DB::transactionLevel() === 1 && DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }

            $record = $this->bidContext($request, $bid, $workspace);
            abort_unless($this->canViewPayrollSummary($request, $record), 403);
            $cards = $this->osCards($request, $record, $workspace)
                ->filter(fn ($card) => in_array($card['os']->kod_objek, PengaktifanKewangan::PAYROLL_OS, true));
            abort_unless($cards->isNotEmpty(), 404);
            abort_unless($this->payrollActivation($cards)['active'], 409, 'Aktifkan OS Gaji & Emolumen terlebih dahulu.');

            $key = $record->aktiviti_kewangan_id.':'.$record->ptj_id;
            $pair = $scope->pairs($request->user(), null, 'analisis')[$key] ?? null;
            abort_unless($pair && $pair['work'], 403);
            // The card scope and the report scope must both allow the estimate.
            // Do not inherit reviewer-only access to a wider submitted snapshot.
            $pair['refs'] = array_values(array_intersect($pair['refs'], $cards->pluck('os.id')->all()));
            $pair['review'] = false;
            $report = $analysis->report($record->kitaran, [$key => $pair], PengaktifanKewangan::PAYROLL_OS, [], 'semasa', null, []);

            $rows = $cards->map(function ($card) use ($report, $pair) {
                $os = $card['os'];
                $row = $report['rows'][(string) $os->kod_objek];
                $amount = in_array($os->id, $pair['refs'], true) ? $row['selected'] : null;
                return ['code' => (string) $os->kod_objek, 'label' => $os->label(),
                    'amount' => $amount === null ? null : (string) $amount,
                    'complete' => $amount !== null && ! $row['partial']];
            });
            $total = $rows->every(fn ($row) => $row['complete']) && $report['total']['selected'] !== null
                ? (string) $report['total']['selected'] : null;

            return response()->view('abm.estimates.gaji-summary', [
                'bid' => $record, 'rows' => $rows, 'total' => $total,
                'preparing' => in_array($record->status, [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan], true),
            ])->header('Cache-Control', 'private, no-store');
        });
    }

    private function payrollContext(Request $request, int $bid, RuangBidaPeruntukan $workspace): array
    {
        $record = $this->bidContext($request, $bid, $workspace);

        $cards = $this->osCards($request, $record, $workspace)
            ->filter(fn ($card) => in_array($card['os']->kod_objek, PengaktifanKewangan::PAYROLL_OS, true));
        abort_unless($cards->isNotEmpty(), 404);
        abort_unless($this->payrollActivation($cards)['active'], 409, 'Aktifkan OS Gaji & Emolumen terlebih dahulu.');

        $workplaces = [];
        if ($record->ptj->kategori === 'PPD') {
            $actor = $request->user();
            $roles = app(SkopPeranan::class);
            $role = Peranan::PenyediaAnggaran;
            $hasPpdScope = $roles->meliputi($actor->id, $role, $record->ptj_id, $record->aktiviti_kewangan_id);
            $costCentres = \App\Services\RujukanIpg::payrollWorkplaces(TempatBertugas::where('ptj_id', $record->ptj_id), $record->aktivitiKewangan);

            if ($hasPpdScope) {
                if ($record->aktivitiKewangan->ialahPpnKanonik()) {
                    $workplaces['office'] = 'Pejabat PPD';
                }
            } else {
                abort_unless($actor->tempat_bertugas_id && $roles->meliputi(
                    $actor->id, $role, $record->ptj_id, $record->aktiviti_kewangan_id, $actor->tempat_bertugas_id,
                ), 403);
                $costCentres->whereKey($actor->tempat_bertugas_id);
            }

            foreach ($costCentres->orderBy('nama')->orderBy('id')->get(['id', 'nama']) as $centre) {
                $workplaces[$centre->id] = $centre->nama;
            }
            abort_if($workplaces === [], 403);
        }

        return [$record, $workplaces];
    }

    public function gajiPermanent(
        Request $request,
        int $bid,
        RuangBidaPeruntukan $workspace,
        \App\Services\RujukanJawatan $jawatan,
        \App\Services\DrafGajiEmolumen $drafts,
    ) {
        [$record, $workplaces] = $this->payrollContext($request, $bid, $workspace);
        $initialTab = $request->validate(['tab' => 'nullable|in:jik'])['tab'] ?? null;
        $combined = $record->ptj->kategori === 'PPD' && app(SkopPeranan::class)->meliputi(
            $request->user()->id, Peranan::PenyediaAnggaran, $record->ptj_id, $record->aktiviti_kewangan_id,
        );
        if ($request->isMethod('POST')) {
            abort_unless($request->user()->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
        }
        $reason = $request->isMethod('POST')
            ? trim($request->validate(['reason' => 'required|string|max:1000'])['reason'])
            : null;
        $selection = $combined ? null : ($request->validate(['tempat' => 'nullable|string|max:20'])['tempat']
            ?? array_key_first($workplaces) ?? 'default');
        abort_unless($combined || ($workplaces === [] ? $selection === 'default' : array_key_exists($selection, $workplaces)), 403);
        $workplaceId = is_int($selection) || ctype_digit((string) $selection) ? (int) $selection : null;
        try {
            $saved = $combined ? $drafts->bukaRumusan($bid, $reason) : $drafts->bukaTempat($bid, $workplaceId, $reason);
        } catch (ValidationException $exception) {
            if (! $request->isMethod('GET') || ! isset($exception->errors()['reason'])) {
                throw $exception;
            }
            return response()->view('abm.estimates.gaji-access', [
                'bid' => $record, 'selection' => $selection, 'initialTab' => $initialTab,
            ])->header('Cache-Control', 'private, no-store');
        }
        if ($combined) {
            return response()->view('abm.estimates.gaji-preview', $this->payrollView(
                $record, $jawatan, $workplaces, $saved['draft'], $saved['revision'],
            )->getData() + ['permanent' => true, 'permanentCombined' => true, 'payrollReason' => $reason, 'initialTab' => $initialTab])
                ->header('Cache-Control', 'private, no-store');
        }

        $draft = $saved['draft'] === null ? null : ['included' => [], 'workplaces' => ['default' => $saved['draft']]];
        $label = $workplaces[$selection] ?? ($record->ptj->kategori === 'JPNT' ? 'Pejabat JPNT' : $record->ptj->nama);

        return response()->view('abm.estimates.gaji-preview', $this->payrollView(
            $record, $jawatan, [], $draft, $saved['revision'],
        )->getData() + [
            'permanent' => true,
            'permanentPlaces' => $workplaces,
            'selectedPlace' => $selection,
            'permanentWorkplaceId' => $workplaceId,
            'summaryPlace' => $label,
            'payrollReason' => $reason,
            'initialTab' => $initialTab,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function payrollView(
        Bidaan $record,
        \App\Services\RujukanJawatan $jawatan,
        array $workplaces,
        ?array $draft,
        int $revision,
    ): \Illuminate\View\View {
        $allowanceRows = [];
        $effectiveAllowances = app(\App\Services\RujukanKadarBerkongsi::class)->overrides('allowance', $record->kitaran_id);
        $source = file(base_path('docs/references/REF-08-kadar-elaun-imbuhan-tetap.md'), FILE_IGNORE_NEW_LINES);
        foreach ($source as $line) {
            if (! str_starts_with($line, '| ')) {
                continue;
            }
            $cells = array_map('trim', explode('|', trim($line, '| ')));
            if (in_array($cells[0], ['Imbuhan Tetap Jawatan Utama dan Gred Khas (ITJU)', 'Imbuhan Tetap Keraian', 'Imbuhan Tetap Khidmat Awam', 'Imbuhan Tetap Perumahan', 'Bayaran Imbuhan Perumahan Wilayah', 'Bayaran Imbuhan Sara Hidup', 'Bayaran Imbuhan Wilayah'], true)) {
                $cells[4] = $effectiveAllowances[\App\Services\KiraElaunGaji::rateKey($cells[0], $cells[1], $cells[2])] ?? $cells[4];
                $allowanceRows[] = $cells;
            }
        }

        return view('abm.estimates.gaji-preview', [
            'allowanceRows' => $allowanceRows,
            'workplaceDistrict' => app(\App\Services\RujukanStrukturBerkitaran::class)->district($record),
            'draft' => $draft,
            'draftVersion' => $revision,
            'bid' => $record,
            'workplaces' => $workplaces,
            'year' => $record->kitaran->tahun,
            'salaryRates' => $jawatan->effectiveRates($record->kitaran_id),
            'vu7Policy' => \App\Services\RujukanJawatan::vu7Policy($record->kitaran_id===null?[]:app(\App\Services\RujukanKadarBerkongsi::class)->overrides('personnel',$record->kitaran_id)),
        ]);
    }

    public function bidForm(Request $request, int $cycle, int $ptj, int $activity, RuangBidaPeruntukan $workspace)
    {
        $record = Kitaran::findOrFail($cycle);
        $owner = Ptj::findOrFail($ptj);
        $financialActivity = \App\Models\AktivitiKewangan::findOrFail($activity);
        abort_unless($workspace->canView($request->user(), $ptj, $activity), 403);
        $bid = Bidaan::where('kitaran_id', $cycle)->where('ptj_id', $ptj)->where('aktiviti_kewangan_id', $activity)->first();
        $activation = $workspace->activation($request->user(), $cycle, $ptj, $activity, $bid);
        abort_unless($activation['allowed'], 403);
        return view('abm.bids.activate', ['cycle' => $record, 'ptj' => $owner, 'activity' => $financialActivity,
            'bid' => $bid, 'os' => null, 'activation' => $activation,
            'context' => 'bid/'.$cycle.'/'.$ptj.'/'.$activity,
            'postUrl' => route('bids.activate', [$cycle, $ptj, $activity]),
            'backUrl' => route('bids.index', ['kitaran_id' => $cycle, 'ptj_id' => $ptj])]);
    }

    public function deactivateBidForm(Request $request, int $bid, RuangBidaPeruntukan $workspace)
    {
        $record = $this->bidContext($request, $bid, $workspace);
        $activation = $workspace->bidDeactivation($request->user(), $record);
        abort_unless($activation['allowed'], 403);
        abort_if($activation['blocked'], 409, 'Nyahaktifkan semua Anggaran (OS) aktif terlebih dahulu.');
        return view('abm.bids.activate', [
            'deactivating' => true, 'cycle' => $record->kitaran, 'ptj' => $record->ptj,
            'activity' => $record->aktivitiKewangan, 'bid' => $record, 'os' => null,
            'activation' => $activation, 'context' => 'deactivate-bid/'.$bid,
            'postUrl' => route('bids.deactivate', $bid),
            'backUrl' => route('bids.index', ['kitaran_id' => $record->kitaran_id, 'ptj_id' => $record->ptj_id]),
        ]);
    }

    public function deactivateBid(Request $request, int $bid, PengaktifanKewangan $service)
    {
        $data = $request->validate(['semakan' => 'required|integer|min:0', 'reason' => 'nullable|string|max:1000']);
        try {
            $service->nyahaktifkanBidaan($bid, (int) $data['semakan'], $data['reason'] ?? null);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) { throw $exception; }
            $record = Bidaan::findOrFail($bid);
            return redirect()->route('bids.index', ['kitaran_id' => $record->kitaran_id, 'ptj_id' => $record->ptj_id])
                ->withErrors(['save' => $exception->getMessage()]);
        }
        $record = Bidaan::findOrFail($bid);
        return $request->expectsJson() ? response()->noContent()
            : redirect()->route('bids.index', ['kitaran_id' => $record->kitaran_id, 'ptj_id' => $record->ptj_id])
                ->with('status', 'Bidaan dinyahaktifkan.');
    }

    public function osForm(Request $request, int $bid, int $os, RuangBidaPeruntukan $workspace)
    {
        $record = $this->bidContext($request, $bid, $workspace);
        $reference = $workspace->catalogue($request->user(), $record)->firstWhere('id', $os);
        abort_unless($reference, 404);
        $estimate = $record->anggaran()->where('rujukan_os_id', $os)->first();
        $activation = $workspace->activation($request->user(), $record->kitaran_id, $record->ptj_id,
            $record->aktiviti_kewangan_id, $record, $reference, $estimate);
        $payrollGroup = in_array($reference->kod_objek, PengaktifanKewangan::PAYROLL_OS, true);
        if ($payrollGroup) {
            $cards = $this->osCards($request, $record, $workspace)
                ->filter(fn ($card) => in_array($card['os']->kod_objek, PengaktifanKewangan::PAYROLL_OS, true));
            $activation = $this->payrollActivation($cards);
        }
        abort_unless($activation['allowed'], 403);
        return view('abm.bids.activate', ['payrollGroup' => $payrollGroup, 'cycle' => $record->kitaran, 'ptj' => $record->ptj,
            'activity' => $record->aktivitiKewangan, 'bid' => $record, 'os' => $reference,
            'activation' => $activation, 'context' => 'os/'.$bid.'/'.$os,
            'postUrl' => route('bids.os-activate', [$bid, $os]), 'backUrl' => route('bids.show', $bid)]);
    }

    public function deactivateOsForm(Request $request, int $bid, int $os, RuangBidaPeruntukan $workspace)
    {
        $record = $this->bidContext($request, $bid, $workspace);
        $cards = $this->osCards($request, $record, $workspace);
        $card = $cards->firstWhere('os.id', $os);
        abort_unless($card && $card['deactivation'], 403);
        $reference = $card['os'];
        $links = app(\App\Services\PautanFotostat::class);
        abort_if($links->meter($reference) || $links->rental($reference), 404);
        $activation = $card['activation'];
        // Normal OS deactivation already requires a whole-activity assignment.
        // Preserve that scope when determining if Superadmin must supply a reason.
        $activation['role_override'] = $workspace->roleOverride(
            $request->user(), Peranan::PenyediaAnggaran, $record->ptj_id, $record->aktiviti_kewangan_id, true,
        );
        $activation['needs_reason'] = $activation['needs_reason'] || $activation['role_override'];
        $payrollGroup = in_array($reference->kod_objek, PengaktifanKewangan::PAYROLL_OS, true);
        if ($payrollGroup) {
            $activation['needs_reason'] = $activation['role_override'] || $cards->contains(fn ($row) =>
                in_array($row['os']->kod_objek, PengaktifanKewangan::PAYROLL_OS, true)
                && $row['activation']['needs_reason']);
        }
        abort_unless($activation['admin'] || ($activation['central'] && $activation['open']), 403);

        return view('abm.bids.activate', [
            'deactivating' => true, 'payrollGroup' => $payrollGroup, 'cycle' => $record->kitaran,
            'ptj' => $record->ptj, 'activity' => $record->aktivitiKewangan, 'bid' => $record,
            'os' => $reference, 'activation' => $activation, 'context' => 'deactivate/'.$bid.'/'.$os,
            'postUrl' => route('bids.os-deactivate', [$bid, $os]), 'backUrl' => route('bids.show', $bid),
        ]);
    }

    public function deactivateOs(Request $request, int $bid, int $os, PengaktifanKewangan $service)
    {
        $data = $request->validate(['semakan' => 'required|integer|min:0', 'reason' => 'nullable|string|max:1000']);
        try {
            $service->nyahaktifkanOs($bid, $os, (int) $data['semakan'], $data['reason'] ?? null);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }
            return $this->failure($request, $exception->getMessage());
        }

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('bids.show', $bid)->with('status', 'OS dinyahaktifkan.');
    }

    private function failure(Request $request, string $message)
    {
        return back()->withInput($request->only(['activation_context', 'reason']))
            ->withErrors(['save' => $message]);
    }

    public function activateBid(Request $request, int $cycle, int $ptj, int $activity, RuangBidaPeruntukan $workspace, PengaktifanKewangan $service)
    {
        abort_unless($workspace->canView($request->user(), $ptj, $activity), 403);
        $data = $request->validate(['semakan' => 'required|integer|min:0', 'reason' => 'nullable|string|max:1000']);
        try {
            $bid = $service->aktifkanBidaan($cycle, $ptj, $activity, (int) $data['semakan'], $data['reason'] ?? null);
        } catch (QueryException $exception) {
            Log::notice('abm.bid.activation_failed', ['exception_type' => get_class($exception)]);
            return $this->failure($request, 'Bidaan tidak diaktifkan. Muat semula dan cuba lagi.');
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) { throw $exception; }
            return $this->failure($request, 'Bidaan telah berubah. Muat semula dan semak status semasa sebelum meneruskan.');
        }
        return redirect()->route('bids.show', $bid->id)->with('status', 'Bidaan diaktifkan.');
    }

    public function activateOs(Request $request, int $bid, int $os, RuangBidaPeruntukan $workspace, PengaktifanKewangan $service)
    {
        $record = $this->bidContext($request, $bid, $workspace);
        $reference = $workspace->catalogue($request->user(), $record)->firstWhere('id', $os);
        abort_unless($reference, 404);
        $payrollGroup = in_array($reference->kod_objek, PengaktifanKewangan::PAYROLL_OS, true);
        $data = $request->validate(['semakan' => 'required|integer|min:0', 'reason' => 'nullable|string|max:1000']);
        try {
            if ($payrollGroup) {
                $service->aktifkanGaji($bid, (int) $data['semakan'], $data['reason'] ?? null);
            } else {
                $service->aktifkanOs($bid, $os, (int) $data['semakan'], $data['reason'] ?? null);
            }
        } catch (QueryException $exception) {
            Log::notice('abm.os.activation_failed', ['exception_type' => get_class($exception)]);
            return $this->failure($request, 'OS tidak diaktifkan. Muat semula dan cuba lagi.');
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) { throw $exception; }
            return $this->failure($request, 'Bidaan atau OS telah berubah. Muat semula dan semak status semasa.');
        }
        return redirect()->route('bids.show', $bid)->with('status', $payrollGroup ? 'OS Gaji & Emolumen diaktifkan.' : 'OS diaktifkan.');
    }
}
