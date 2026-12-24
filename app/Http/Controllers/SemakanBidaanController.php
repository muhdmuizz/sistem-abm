<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Services\AliranSemakanBidaan;
use App\Services\LabelTuntutanOs21000;
use App\Services\PerbincanganBidaan;
use App\Services\BidaanSemasa;
use App\Services\RuangBidaPeruntukan;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SemakanBidaanController extends Controller
{
    public function index(Request $request, RuangBidaPeruntukan $access)
    {
        $admin = $access->admin($request->user());
        $activities = $admin ? [] : app(AliranSemakanBidaan::class)->queueActivities($request->user());
        abort_if(! $admin && $activities === [], 403);
        $bids = Bidaan::query()->with(['ptj', 'aktivitiKewangan', 'kitaran'])
            ->when(! $admin, fn ($query) => $query->whereIn('aktiviti_kewangan_id', $activities))
            ->whereIn('status', $this->statuses())
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('penghantaran_bidaan')
                ->whereColumn('penghantaran_bidaan.bidaan_id', 'bidaan.id'))
            ->orderByDesc('updated_at')->orderBy('id')->paginate(25);

        $workflow = app(AliranSemakanBidaan::class);
        $ids = $bids->pluck('id');
        $latest = DB::table('penghantaran_bidaan')->whereIn('bidaan_id', $ids)
            ->selectRaw('bidaan_id, max(versi) as versi')->groupBy('bidaan_id');
        $submissions = DB::table('penghantaran_bidaan as submission')
            ->joinSub($latest, 'latest', fn ($join) => $join->on('latest.bidaan_id', '=', 'submission.bidaan_id')
                ->on('latest.versi', '=', 'submission.versi'))
            ->get(['submission.bidaan_id', 'submission.versi', 'submission.snapshot', 'submission.penerbitan_kadar_os21000_id'])->keyBy('bidaan_id');
        $byId = $bids->getCollection()->keyBy('id');
        $originalAmounts = [];
        $unavailableSnapshots = [];
        $projector = app(BidaanSemasa::class);
        $amounts = $submissions->map(function ($submission) use ($workflow, $byId, $projector, &$originalAmounts, &$unavailableSnapshots) {
            try {
                $snapshot = $workflow->snapshot($submission);
            } catch (DecryptException|JsonException $failure) {
                $unavailableSnapshots[] = (int) $submission->bidaan_id;
                Log::warning('Review snapshot unavailable.', ['bidaan_id' => $submission->bidaan_id, 'versi' => $submission->versi]);

                return null;
            }
            $original = $workflow->submittedTotal($snapshot);
            $current = $workflow->submittedTotal($projector->project($byId[$submission->bidaan_id], $submission, $snapshot));
            if (!BigDecimal::of($original)->isEqualTo($current)) {
                $originalAmounts[$submission->bidaan_id] = $original;
            }

            return $current;
        });
        $counts = DB::table('thread_semakan as thread')
            ->join('penghantaran_bidaan as submission', 'submission.id', '=', 'thread.penghantaran_id')
            ->whereIn('submission.bidaan_id', $ids)
            ->selectRaw('submission.bidaan_id, count(*) as jumlah, count(*) filter (where thread.terbuka) as terbuka')
            ->groupBy('submission.bidaan_id')->get()->keyBy('bidaan_id');
        $canBulk = $request->user()->ptj?->kategori === 'JPNT'
            && $request->user()->penugasanPeranan->contains('peranan', Peranan::KetuaBidaan);
        $reviewable = $canBulk ? $bids->filter(fn ($bid) => $bid->status === StatusBidaan::DalamSemakan
            && ! in_array($bid->id, $unavailableSnapshots, true)
            && (int) ($counts->get($bid->id)->terbuka ?? 0) === 0 && $workflow->reviewOpen($bid))->pluck('id')->all() : [];

        return response()->view('abm.review.index', [
            'bids' => $bids, 'versions' => $submissions->pluck('versi', 'bidaan_id'), 'amounts' => $amounts,
            'counts' => $counts, 'reviewable' => $reviewable, 'originalAmounts' => $originalAmounts,
            'unavailableSnapshots' => $unavailableSnapshots,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $bid, RuangBidaPeruntukan $access)
    {
        $record = Bidaan::with(['ptj', 'aktivitiKewangan', 'kitaran'])->findOrFail($bid);
        abort_unless($record->aktivitiKewangan->membenarkanPtj($record->ptj_id),403);
        abort_unless($access->admin($request->user())
            || in_array($record->aktiviti_kewangan_id, app(AliranSemakanBidaan::class)->queueActivities($request->user()), true), 403);
        abort_unless(in_array($record->status->value, $this->statuses(), true), 404);
        $workflow = app(AliranSemakanBidaan::class);
        $latest = $workflow->latest($bid);
        $history = $workflow->history($bid);
        $reviewer = $workflow->reviewer($request->user(), $record);
        $financialThreads = app(PerbincanganBidaan::class);
        $threads = $financialThreads->visible($request->user(), $record);

        $filters = $request->validate([
            'versi' => 'sometimes|required|integer|min:1',
            'thread' => 'sometimes|required|integer|min:1',
            'perubahan' => 'sometimes|required|integer|min:1',
            'halaman_perubahan' => 'sometimes|required|integer|min:1',
            'anggaran' => 'sometimes|required|integer|min:1',
            'butiran' => 'sometimes|required|integer|min:1',
            'page' => 'sometimes|required|integer|min:1',
            'carian' => 'nullable|string|max:100',
            'susun' => 'nullable|in:rujukan,amaun-tinggi,amaun-rendah',
        ]);
        $submission = isset($filters['versi'])
            ? DB::table('penghantaran_bidaan')->where('bidaan_id', $bid)->where('versi', $filters['versi'])->first()
            : $latest;
        abort_unless($submission, 404);
        try {
            $snapshot = $workflow->snapshot($submission);
        } catch (DecryptException|JsonException $failure) {
            Log::warning('Review snapshot unavailable.', ['bidaan_id' => $bid, 'versi' => $submission->versi]);

            return response()->view('abm.review.unavailable', ['bid' => $record, 'version' => $submission->versi], 409)
                ->header('Cache-Control', 'private, no-store');
        }
        $versions = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid)->orderByDesc('versi')->pluck('versi');
        $previous = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid)->where('versi', '<', $submission->versi)->orderByDesc('versi')->first();
        $comparisonUnavailable = false;
        $changes = null;
        if ($previous) {
            try {
                $changes = $workflow->changes($workflow->snapshot($previous), $snapshot);
            } catch (DecryptException|JsonException $failure) {
                Log::warning('Review comparison snapshot unavailable.', ['bidaan_id' => $bid, 'versi' => $previous->versi]);
                $comparisonUnavailable = true;
            }
        }
        if ($comparisonUnavailable && isset($filters['perubahan'])) {
            return response()->view('abm.review.unavailable', ['bid' => $record, 'version' => $previous->versi, 'comparison' => true], 409)
                ->header('Cache-Control', 'private, no-store');
        }
        $changeRecord = isset($filters['perubahan']) ? ($changes['details'][$filters['perubahan']] ?? null) : null;
        abort_if(isset($filters['perubahan']) && ! $changeRecord, 404);
        $changeRows = null;
        if ($changes !== null) {
            $changePage = (int) ($filters['halaman_perubahan'] ?? 1);
            $changeRows = new LengthAwarePaginator(
                collect($changes['details'])->forPage($changePage, 25)->values(), count($changes['details']), 25, $changePage,
                ['path' => $request->url(), 'pageName' => 'halaman_perubahan', 'query' => ['versi' => $submission->versi]],
            );
            abort_if($changePage > $changeRows->lastPage(), 404);
        }
        $selectedThread = isset($filters['thread']) ? (clone $threads)->where('thread.id', $filters['thread'])->first() : null;
        abort_if(isset($filters['thread']) && ! $selectedThread, 404);
        $messages = $selectedThread ? $financialThreads->messages($selectedThread->id) : null;
        $reviewOpen = $workflow->reviewOpen($record);
        $canWriteThread = $reviewer && ! $access->admin($request->user())
            && in_array($record->status->value, ['dalam_semakan', 'dikembalikan'], true);
        $threadCounts = (clone $threads)->where('thread.terbuka', true)
            ->select([])->selectRaw('thread.anggaran_id, thread.butiran_id, count(*) as jumlah, max(thread.id) as latest')
            ->groupBy('thread.anggaran_id', 'thread.butiran_id')->get()
            ->keyBy(fn ($entry) => ($entry->anggaran_id ?? 0).':'.($entry->butiran_id ?? 0));
        $currentSnapshot = $submission->versi === $latest->versi
            ? app(BidaanSemasa::class)->project($record, $submission, $snapshot)
            : $snapshot;
        $currentEstimates = collect($currentSnapshot['anggaran'])->keyBy('id');
        $estimates = collect($snapshot['anggaran']);
        $selected = isset($filters['anggaran']) ? $estimates->firstWhere('id', (int) $filters['anggaran']) : null;
        abort_if(isset($filters['anggaran']) && $selected === null, 404);
        $detail = $selected === null ? null : $this->financialDetail($record, $selected, $snapshot['gaji'] ?? null, $filters);
        if ($detail !== null) {
            $detail['currentAmounts'] = collect($currentEstimates[$selected['id']]['butiran'])->mapWithKeys(function ($row) {
                $total = BigDecimal::zero();
                foreach ($row['hasil'] as $result) {
                    $total = $total->plus($result['amaun']);
                }

                return [$row['id'] => $row['hasil'] === [] ? null : (string) $total];
            });
        }
        $rows = [];
        foreach ($snapshot['anggaran'] as $estimate) {
            $originalAmount = $workflow->estimateAmount($estimate);
            $currentAmount = $workflow->estimateAmount($currentEstimates[$estimate['id']]);
            $rows[] = [
                'id' => $estimate['id'], 'code' => $estimate['kod_os'], 'title' => $estimate['tajuk_os'], 'amount' => (string) $originalAmount,
                'current' => $originalAmount->isEqualTo($currentAmount) ? null : (string) $currentAmount,
                'mapping'=>$currentEstimates[$estimate['id']]['pemetaan_kod_aktiviti_semasa']??[],
            ];
        }

        $total = $workflow->submittedTotal($snapshot);
        $currentTotal = $workflow->submittedTotal($currentSnapshot);

        return response()->view('abm.review.show', [
            'bid' => $record, 'version' => $submission->versi, 'detail' => $detail,
            'total' => $total, 'currentTotal' => BigDecimal::of($total)->isEqualTo($currentTotal) ? null : $currentTotal, 'openDiscussionCount' => $threadCounts->sum('jumlah'),
            'latestVersion' => $latest->versi, 'versions' => $versions, 'changes' => $changes, 'changeRows' => $changeRows,
            'comparisonUnavailable' => $comparisonUnavailable,
            'changeRecord' => $changeRecord, 'submission' => $submission, 'previousSubmission' => $previous,
            'submissionAuthors' => User::whereIn('id', array_filter([$submission->penghantar_id, $previous?->penghantar_id]))
                ->pluck('name', 'id'),
            'submissionNote' => $snapshot['penghantaran'] ?? null, 'reviewer' => $reviewer, 'canReopen' => $access->admin($request->user()),
            'history' => $history, 'reviewOpen' => $reviewOpen, 'canWriteThread' => $canWriteThread, 'threadCounts' => $threadCounts, 'selectedThread' => $selectedThread, 'messages' => $messages,
            'rows' => collect($rows)->sortBy([['code', 'asc'], ['title', 'asc']]),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function financialDetail(Bidaan $bid, array $estimate, ?array $payroll, array $filters): array
    {
        $payrollRows = collect($estimate['amaun_gaji'] === null ? [] : ($payroll['workplaces'] ?? []));
        $workplaceIds = collect($estimate['butiran'])->pluck('tempat_bertugas_id')->merge($payrollRows->keys())->unique();
        $names = TempatBertugas::where('ptj_id', $bid->ptj_id)->whereIn('id', $workplaceIds->filter(fn ($key) => ctype_digit((string)$key)))->pluck('nama', 'id');
        if ($bid->aktivitiKewangan->skopTerhad()) {
            $names['default'] = TempatBertugas::find($bid->aktivitiKewangan->tempat_bertugas_terhad_id)?->nama ?? 'Pusat Kokurikulum Negeri';
        }

        $isOs21000 = $estimate['kod_os'] === '21000';
        $rows = collect($estimate['butiran'])->map(function (array $source) use ($names, $isOs21000) {
            $fields = $source['data_sumber'];
            $categories = ['kategori1' => $fields['kategori1'] ?? null, 'kategori2' => $fields['kategori2'] ?? null,
                'kategori3' => $fields['kategori3'] ?? null];
            if ($isOs21000) {
                foreach ($categories as $key => $value) {
                    $categories[$key] = LabelTuntutanOs21000::savedField($key, $value);
                }
            }
            $amount = BigDecimal::zero();
            foreach ($source['hasil'] as $result) {
                $amount = $amount->plus($result['amaun']);
            }

            return [
                'id' => $source['id'],
                'workplace' => $names[$source['tempat_bertugas_id']] ?? 'Tempat Bertugas #'.$source['tempat_bertugas_id'],
                'name' => $fields['nama'] ?? null,
                'position' => $fields['jawatan'] ?? null,
                'grade' => $fields['gred'] ?? null,
                'description' => ($fields['tujuan'] ?? null) ?: implode(' · ', array_filter($categories)),
                'hours' => $fields['jam'] ?? null,
                'days' => $source['hasil'][0]['data_output']['bil_hari_sebulan']
                    ?? (empty($fields['bil_hari']) ? ($fields['kekerapan'] ?? null) : null),
                'months' => $fields['bil_bulan'] ?? null,
                'amount' => $source['hasil'] === [] ? null : (string) $amount,
                'source' => $source,
            ];
        });

        foreach ($estimate['hasil_jik_pakaian'] ?? [] as $uniform) {
            $rows->push([
                'id' => null, 'workplace' => 'Pejabat JPNT', 'name' => null, 'position' => $uniform['jawatan'],
                'grade' => null, 'description' => $uniform['kategori1'].' · '.$uniform['bil_unit'].' perjawatan × '
                    .$uniform['kekerapan'].' pasang × RM'.$uniform['kadar'],
                'amount' => $uniform['amaun'], 'source' => null,
            ]);
        }

        foreach ($payrollRows as $workplace => $draft) {
            foreach ($draft['wizard'] ?? [] as $entry) {
                $rows->push([
                    'id' => null,
                    'workplace' => $names[$workplace] ?? 'Tempat Bertugas #'.$workplace,
                    'name' => $entry['vacant'] ? 'Kosong' : ($entry['fields'][0] ?? null),
                    'position' => $entry['position'],
                    'grade' => $entry['fields'][2] ?? null,
                    'description' => null, 'amount' => null, 'source' => null,
                ]);
            }
        }

        $count = $rows->count();
        $query = trim($filters['carian'] ?? '');
        if ($query !== '') {
            $rows = $rows->filter(fn (array $row) => mb_stripos(implode(' ', [
                $row['id'], $row['workplace'], $row['name'], $row['position'], $row['grade'], $row['description'],
            ]), $query) !== false);
        }

        $sort = $filters['susun'] ?? 'rujukan';
        if ($sort !== 'rujukan') {
            $rows = $rows->sort(function (array $left, array $right) use ($sort) {
                if ($left['amount'] === null || $right['amount'] === null) {
                    return ($left['amount'] === null) <=> ($right['amount'] === null);
                }
                $comparison = BigDecimal::of($left['amount'])->compareTo($right['amount']);

                return $sort === 'amaun-rendah' ? $comparison : -$comparison;
            });
        }

        $page = (int) ($filters['page'] ?? 1);
        if (! isset($filters['page']) && isset($filters['butiran'])) {
            $position = $rows->values()->search(fn (array $row) => $row['id'] === (int) $filters['butiran']);
            abort_if($position === false, 404);
            $page = intdiv($position, 25) + 1;
        }
        $params = array_filter(['anggaran' => $estimate['id'], 'versi' => $filters['versi'] ?? null, 'carian' => $query, 'susun' => $sort]);
        $sources = new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page, [
            'path' => request()->url(), 'query' => $params,
        ]);
        abort_if($page > $sources->lastPage(), 404);
        $selected = isset($filters['butiran']) ? collect($sources->items())->firstWhere('id', (int) $filters['butiran']) : null;
        abort_if(isset($filters['butiran']) && $selected === null, 404);

        return [
            'id' => $estimate['id'],
            'code' => $estimate['kod_os'],
            'title' => $estimate['tajuk_os'],
            'sources' => $sources,
            'selected' => $selected,
            'params' => $params,
            'query' => $query,
            'sort' => $sort,
            'count' => $count,
            'payroll' => $estimate['amaun_gaji'] !== null,
        ];
    }

    private function statuses(): array
    {
        return [StatusBidaan::DalamSemakan->value, StatusBidaan::Muktamad->value,
            StatusBidaan::Dikembalikan->value, StatusBidaan::DalamPenyediaan->value];
    }
}
