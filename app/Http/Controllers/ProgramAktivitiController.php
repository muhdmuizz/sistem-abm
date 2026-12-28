<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\TempatBertugas;
use App\Models\TerasStrategik;
use App\Services\DrafProgramAktiviti;
use App\Services\KelengkapanProgram;
use App\Services\PilihanOsProgram;
use App\Services\RuangBidaPeruntukan;
use App\Services\RuangProgramAktiviti;
use App\Services\SkopPeranan;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProgramAktivitiController extends Controller
{
    private function context(Request $request, int $id): Bidaan
    {
        $bid = Bidaan::with(['ptj','aktivitiKewangan','kitaran'])->findOrFail($id);
        abort_if($bid->ptj->kategori === 'IPG', 403);
        abort_unless(app(RuangBidaPeruntukan::class)->canView($request->user(), $bid->ptj_id, $bid->aktiviti_kewangan_id), 403);
        return $bid;
    }

    /** Presentation only. The transactional service independently rechecks all save permissions. */
    private function access(Request $request, Bidaan $bid): array
    {
        $actor = $request->user();
        $roles = app(SkopPeranan::class);
        $workspace = app(RuangBidaPeruntukan::class);
        $places = TempatBertugas::where('ptj_id', $bid->ptj_id);
        if ($bid->aktivitiKewangan->skopTerhad()) $places->whereKey($bid->aktivitiKewangan->tempat_bertugas_terhad_id);
        if (! $roles->meliputi($actor->id, Peranan::PenyediaAnggaran, $bid->ptj_id, $bid->aktiviti_kewangan_id)) {
            $own = $actor->tempat_bertugas_id;
            if ($own && $roles->meliputi($actor->id, Peranan::PenyediaAnggaran, $bid->ptj_id, $bid->aktiviti_kewangan_id, $own)) {
                $places->whereKey($own);
            } else { $places->whereRaw('1 = 0'); }
        }
        $places = $places->orderBy('nama')->get();
        $open = $workspace->open($bid->kitaran_id, $bid->ptj_id, $bid->aktiviti_kewangan_id);
        $editable = $places->isNotEmpty() && $bid->diaktifkan &&
            in_array($bid->status, [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan], true) &&
            ($workspace->admin($actor) || $open);
        return ['places' => $places, 'editable' => $editable,
            'isSuperadmin' => $workspace->admin($actor),
            'needsReason' => $workspace->admin($actor) && (! $open || ! app(\App\Services\AksesPeruntukan::class)->bolehAksesAktiviti($bid->ptj_id, $bid->aktiviti_kewangan_id))];
    }

    private function fixedWorkplace(Request $request, array $access, ?int $existingId = null): ?TempatBertugas
    {
        if ($access['isSuperadmin']) {
            return null;
        }

        if ($existingId !== null) {
            return $access['places']->firstWhere('id', $existingId);
        }

        $own = $request->user()->tempat_bertugas_id;
        return ($own ? $access['places']->firstWhere('id', $own) : null)
            ?? ($access['places']->count() === 1 ? $access['places']->first() : null);
    }

    public function index(Request $request, int $bid, RuangProgramAktiviti $scope)
    {
        $record = $this->context($request, $bid);
        $actor = $request->user();
        $filters = $request->validate([
            'page' => 'nullable|integer|min:1',
            'paparan' => ['nullable', Rule::in(['senarai', 'takwim'])],
            'bulan' => 'nullable|integer|between:1,12',
            'hari' => 'nullable|integer|between:1,31',
            'ptj' => 'nullable|integer|min:1',
            'sektor' => 'nullable|integer|min:1',
            'jenis' => ['nullable', Rule::in(DrafProgramAktiviti::JENIS)],
            'kategori' => ['nullable', Rule::in(DrafProgramAktiviti::KATEGORI)],
        ]);
        $workspace = app(RuangBidaPeruntukan::class);
        $bids = Bidaan::with('ptj')->where('kitaran_id', $record->kitaran_id)
            ->where('aktiviti_kewangan_id', $record->aktiviti_kewangan_id)
            ->whereIn('ptj_id', $workspace->ptjs($actor)->modelKeys())->get()
            ->filter(fn (Bidaan $candidate) => $workspace->canView($actor, $candidate->ptj_id, $candidate->aktiviti_kewangan_id))
            ->sort(fn ($a,$b) => $a->ptj->hierarchyKey() <=> $b->ptj->hierarchyKey())->keyBy('ptj_id');

        $ptj = (int) ($filters['ptj'] ?? $record->ptj_id);
        if ($ptj !== $record->ptj_id) {
            $destination = $bids->get($ptj);
            abort_unless($destination, 404);

            return redirect()->route('programs.index', ['bid' => $destination->id] + array_intersect_key($filters, array_flip(['jenis', 'kategori', 'paparan', 'bulan', 'hari'])));
        }

        $workplaces = $scope->workplaces($actor, $record);
        $sectors = (clone $workplaces)->orderBy('nama')->get(['id', 'nama']);
        $query = $scope->query($actor, $record)->with('tempatBertugas');
        $selected = array_filter(array_intersect_key($filters, array_flip(['sektor', 'jenis', 'kategori'])));
        foreach (['sektor'=>'tempat_bertugas_id', 'jenis'=>'jenis', 'kategori'=>'kategori'] as $filter => $column) {
            if (isset($selected[$filter])) $query->where($column, $selected[$filter]);
        }
        $origin = app(\App\Services\KonteksNavigasiProgram::class)->asal($request, $record);
        $tab = $filters['paparan'] ?? 'senarai';
        $calendarMonth = null;
        $calendarDays = [];
        $calendarDay = null;
        $dayPrograms = collect();
        $scheduled = collect();
        $undatedCount = 0;

        if ($tab === 'takwim') {
            // The calendar shares the authorised and filtered metadata query, but
            // not the list's pagination or its per-programme financial work.
            $year = $record->kitaran->tahun;
            $firstDate = (clone $query)->min('tarikh_mula');
            $month = (int) ($filters['bulan'] ?? ((int) now()->year === $year
                ? now()->month : ($firstDate ? CarbonImmutable::parse($firstDate)->month : 1)));
            $calendarMonth = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Kuala_Lumpur');
            $lastDate = $calendarMonth->endOfMonth()->toDateString();
            $firstDate = $calendarMonth->toDateString();
            $undatedCount = (clone $query)->whereNull('tarikh_mula')->count();
            $scheduled = (clone $query)->where('tarikh_mula', '<=', $lastDate)
                ->where(fn ($q) => $q->where('tarikh_tamat', '>=', $firstDate)
                    ->orWhere(fn ($single) => $single->whereNull('tarikh_tamat')->where('tarikh_mula', '>=', $firstDate)))
                ->orderBy('tarikh_mula')->orderBy('id')->get();
            // Carbon dayOfWeek uses Sunday = 0. Blank cells preserve weekday alignment.
            $calendarDays = array_fill(0, $calendarMonth->dayOfWeek, null);
            for ($day = $calendarMonth; $day->month === $month; $day = $day->addDay()) {
                $date = $day->toDateString();
                $calendarDays[] = [
                    'date' => $day,
                    'programs' => $scheduled->filter(fn ($program) =>
                        $program->tarikh_mula->toDateString() <= $date &&
                        ($program->tarikh_tamat ?? $program->tarikh_mula)->toDateString() >= $date)->values(),
                ];
            }
            $trailing = (7 - count($calendarDays) % 7) % 7;
            $calendarDays = array_merge($calendarDays, array_fill(0, $trailing, null));
            if (isset($filters['hari'])) {
                $day = (int) $filters['hari'];
                abort_if($day > $calendarMonth->daysInMonth, 404);
                $calendarDay = $calendarMonth->addDays($day - 1);
                $dayPrograms = collect($calendarDays)->first(fn ($cell) =>
                    $cell && $cell['date']->day === $day)['programs'];
            }
        }

        $programs = $tab === 'senarai'
            ? $query->orderByRaw('tarikh_mula asc nulls last')->orderBy('id')->paginate(20)->appends($selected + $origin)
            : null;
        $choices = app(PilihanOsProgram::class)->choices($actor, $record);
        $estimates = $record->anggaran()->get()->keyBy('rujukan_os_id');
        $completeness = app(KelengkapanProgram::class);
        $budgets = ($programs?->getCollection() ?? collect())->mapWithKeys(function ($program) use ($actor, $record, $choices, $estimates, $completeness) {
            $os = $choices->whereIn('id', $program->os_terpilih ?? []);

            return [$program->id => [
                'os' => $os,
                'total' => $os->isEmpty() ? null : $completeness->ringkasan($actor, $record, $program, $choices, $estimates)['total'],
            ]];
        });

        return view('abm.programs.index', [
            'bid' => $record, 'programs' => $programs, 'budgets' => $budgets, 'estimates' => $estimates,
            'ptjs' => $bids->pluck('ptj'), 'sectors' => $sectors, 'filters' => $selected,
            'types' => DrafProgramAktiviti::JENIS, 'categories' => DrafProgramAktiviti::KATEGORI,
            'origin' => $origin, 'tab' => $tab, 'calendarMonth' => $calendarMonth,
            'calendarDays' => $calendarDays, 'scheduled' => $scheduled, 'undatedCount' => $undatedCount,
            'calendarDay' => $calendarDay, 'dayPrograms' => $dayPrograms, 'choices' => $choices,
        ] + $this->access($request, $record));
    }

    public function form(Request $request, int $bid, ?int $program = null)
    {
        $record = $this->context($request, $bid);
        $access = $this->access($request, $record);
        $entry = $program === null ? null : app(RuangProgramAktiviti::class)->query($request->user(), $record)
            ->with(['komponen','bilangan','tempatBertugas'])->whereKey($program)->firstOrFail();
        $access['places'] = $access['places']->filter(fn (TempatBertugas $place) =>
            $place->nyahaktif_pada === null || $place->id === $entry?->tempat_bertugas_id)->values();
        $editable = $access['editable'] && $access['places']->isNotEmpty()
            && (! $entry || $access['places']->contains('id', $entry->tempat_bertugas_id));
        abort_if(! $entry && ! $editable, 403);
        $draftContext=$editable ? app(\App\Services\DrafSimpanSelamat::class)->issue($record, [], [], $entry) : null;
        $osChoices = app(\App\Services\PilihanOsProgram::class)->choices($request->user(), $record);
        $restrictedOs = [];
        if ($editable && $access['isSuperadmin'] && ! $access['needsReason']) {
            $permissions = app(\App\Services\AksesPeruntukan::class);
            $restrictedOs = $osChoices->reject(fn ($os) => $permissions->bolehAksesOs(
                $record->ptj_id, $record->aktiviti_kewangan_id, $os->id
            ))->pluck('id')->all();
        }
        $estimates = $record->anggaran()->get()->keyBy('rujukan_os_id');
        $summary = app(\App\Services\KelengkapanProgram::class)->ringkasan($request->user(),$record,$entry,$osChoices,$estimates);
        return view('abm.programs.form', ['bid' => $record, 'program' => $entry, 'draftContext'=>$draftContext,
            'origin' => app(\App\Services\KonteksNavigasiProgram::class)->asal($request, $record),
            'objectives' => TerasStrategik::where(fn($q)=>$q->whereNull('nyahaktif_pada')->orWhere('id',$entry?->teras_strategik_id))->orderBy('nombor')->with([
                'strategi'=>fn($q)=>$q->where(fn($x)=>$x->whereNull('nyahaktif_pada')->orWhere('id',$entry?->strategi_id))->orderBy('nombor'),
                'strategi.prakarsa'=>fn($q)=>$q->where(fn($x)=>$x->whereNull('nyahaktif_pada')->orWhere('id',$entry?->prakarsa_id))->orderBy('nombor')])->get(),
            'restrictedOs' => $restrictedOs, 'osChoices' => $osChoices, 'estimates' => $estimates, 'summary' => $summary,
            'editable' => $editable, 'fixedWorkplace' => $this->fixedWorkplace($request, $access, $entry?->tempat_bertugas_id)] + $access);
    }

    public function deleteForm(Request $request, int $bid, int $program, RuangProgramAktiviti $scope)
    {
        $record = $this->context($request, $bid);
        $entry = $scope->query($request->user(), $record)->whereKey($program)->firstOrFail();
        $access = $this->access($request, $record);
        abort_unless($access['editable'] && $access['places']->contains('id', $entry->tempat_bertugas_id), 403);

        $linked = $entry->butiran()->selectRaw('anggaran_id, count(*) as jumlah')
            ->groupBy('anggaran_id')->with('anggaran.rujukanOs')->get();
        $visibleOs = app(RuangBidaPeruntukan::class)->catalogue($request->user(), $record);
        $visible = $linked->filter(fn ($group) => $visibleOs->contains('id', $group->anggaran->rujukan_os_id));
        $needsReason = $access['needsReason'] || ($access['isSuperadmin'] && $visible->contains(
            fn ($group) => ! app(\App\Services\AksesPeruntukan::class)->bolehAksesOs(
                $record->ptj_id, $record->aktiviti_kewangan_id, $group->anggaran->rujukan_os_id
            )
        ));

        return view('abm.programs.delete', [
            'bid' => $record, 'program' => $entry, 'needsReason' => $needsReason, 'linked' => $visible,
            'outsideScope' => $visible->count() !== $linked->count(),
        ]);
    }

    public function destroy(Request $request, int $bid, int $program, RuangProgramAktiviti $scope, DrafProgramAktiviti $service)
    {
        $record = $this->context($request, $bid);
        $scope->query($request->user(), $record)->whereKey($program)->firstOrFail();
        try {
            $service->padam($bid, $program, $request->only(['semakan_bidaan', 'semakan_program', 'reason']));
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) { throw $exception; }

            return redirect()->route('programs.delete-form', [$bid, $program])
                ->withInput()->withErrors(['delete' => $exception->getMessage()]);
        }

        return redirect()->route('programs.index', $bid)->with('status', 'Program/ Aktiviti dipadam.');
    }

    public function save(Request $request, int $bid, DrafProgramAktiviti $service, ?int $program = null)
    {
        $record = $this->context($request, $bid);
        // Resolve the scoped URL identity before processing user-supplied metadata.
        $entry = $program === null ? null : app(RuangProgramAktiviti::class)->query($request->user(), $record)->whereKey($program)->firstOrFail();
        $input = $request->except(['_token','_method','os_checklist','asal_anggaran']);
        if ($request->has('os_checklist')) { $input['os_terpilih'] ??= []; $input['perkhidmatan_terpilih'] ??= []; }
        $fixed = $this->fixedWorkplace($request, $this->access($request, $record), $entry?->tempat_bertugas_id);
        if ($fixed !== null) {
            $submitted = $input['tempat_bertugas_id'] ?? $fixed->id;
            abort_unless(is_scalar($submitted) && (string) $submitted === (string) $fixed->id, 403);
            $input['tempat_bertugas_id'] = $fixed->id;
        }
        // Unchecked/removed child rows are an explicit empty replacement, never a patch.
        if (isset($input['maklumat']) && is_array($input['maklumat'])) {
            foreach (['komponen','jemputan','peserta'] as $group) { $input['maklumat'][$group] ??= []; }
        }
        try {
            $saved = $service->simpan($bid, $program, $input);
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        } catch (QueryException $exception) {
            Log::notice('abm.program.save_failed', ['exception_type' => get_class($exception)]);
            return back()->withInput()->withErrors(['save' => 'Draf tidak disimpan. Cuba lagi atau muat semula halaman.']);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) { throw $exception; }
            // Expose only the known, actionable domain conflict; keep stale/unknown conflicts generic.
            $message = $exception instanceof \App\Services\DrafKonflik ? $exception->getMessage() : ($exception->getMessage() === DrafProgramAktiviti::LINKED_OS_REMOVAL_BLOCKED
                ? DrafProgramAktiviti::LINKED_OS_REMOVAL_BLOCKED
                : 'Bidaan atau Program/ Aktiviti telah berubah. Salin perubahan anda sebelum memuat semula halaman.');
            return back()->withInput()->withErrors(['save' => $message]);
        }
        $origin = app(\App\Services\KonteksNavigasiProgram::class)->asal($request, $record);
        return redirect()->route('programs.edit', [$bid, $saved->id] + $origin)->with('status', 'Draf Program/ Aktiviti disimpan.');
    }
}
