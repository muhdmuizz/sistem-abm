<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Services\RuangBidaPeruntukan;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SemakanBidaanController extends Controller
{
    public function index(Request $request, RuangBidaPeruntukan $access)
    {
        $admin = $access->admin($request->user());
        $activities = $admin ? [] : $this->activities($request->user());
        abort_if(! $admin && $activities === [], 403);
        $bids = Bidaan::query()->with(['ptj', 'aktivitiKewangan', 'kitaran'])
            ->when(! $admin, fn ($query) => $query->whereIn('aktiviti_kewangan_id', $activities))
            ->whereIn('status', $this->statuses())
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('penghantaran_bidaan')
                ->whereColumn('penghantaran_bidaan.bidaan_id', 'bidaan.id'))
            ->orderByDesc('updated_at')->orderBy('id')->paginate(25);

        return response()->view('abm.review.index', ['bids' => $bids])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $bid, RuangBidaPeruntukan $access)
    {
        $record = Bidaan::with(['ptj', 'aktivitiKewangan', 'kitaran'])->findOrFail($bid);
        abort_unless($access->admin($request->user())
            || in_array($record->aktiviti_kewangan_id, $this->activities($request->user()), true), 403);
        abort_unless(in_array($record->status->value, $this->statuses(), true), 404);
        $submission = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid)->orderByDesc('versi')->first();
        abort_unless($submission, 404);
        $snapshot = json_decode(Crypt::decryptString($submission->snapshot), true, flags: JSON_THROW_ON_ERROR);
        $filters = $request->validate([
            'anggaran' => 'sometimes|required|integer|min:1',
            'butiran' => 'sometimes|required|integer|min:1',
            'page' => 'sometimes|required|integer|min:1',
            'carian' => 'nullable|string|max:100',
            'susun' => 'nullable|in:rujukan,amaun-tinggi,amaun-rendah',
        ]);
        $estimates = collect($snapshot['anggaran']);
        $selected = isset($filters['anggaran']) ? $estimates->firstWhere('id', (int) $filters['anggaran']) : null;
        abort_if(isset($filters['anggaran']) && $selected === null, 404);
        $detail = $selected === null ? null : $this->financialDetail($record, $selected, $snapshot['gaji'] ?? null, $filters);
        $rows = [];
        foreach ($snapshot['anggaran'] as $estimate) {
            $amount = $estimate['amaun_gaji'] === null ? BigDecimal::zero() : BigDecimal::of($estimate['amaun_gaji']);
            foreach ($estimate['butiran'] as $source) {
                foreach ($source['hasil'] as $output) {
                    $amount = $amount->plus($output['amaun']);
                }
            }
            $rows[] = [
                'id' => $estimate['id'], 'code' => $estimate['kod_os'], 'title' => $estimate['tajuk_os'], 'amount' => (string) $amount,
            ];
        }

        return response()->view('abm.review.show', [
            'bid' => $record, 'version' => $submission->versi, 'detail' => $detail,
            'rows' => collect($rows)->sortBy([['code', 'asc'], ['title', 'asc']]),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function financialDetail(Bidaan $bid, array $estimate, ?array $payroll, array $filters): array
    {
        $payrollRows = collect($estimate['amaun_gaji'] === null ? [] : ($payroll['workplaces'] ?? []));
        $workplaceIds = collect($estimate['butiran'])->pluck('tempat_bertugas_id')->merge($payrollRows->keys())->unique();
        $names = TempatBertugas::where('ptj_id', $bid->ptj_id)->whereIn('id', $workplaceIds)->pluck('nama', 'id');

        $rows = collect($estimate['butiran'])->map(function (array $source) use ($names) {
            $fields = $source['data_sumber'];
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
                'description' => ($fields['tujuan'] ?? null) ?: implode(' · ', array_filter([
                    $fields['kategori1'] ?? null, $fields['kategori2'] ?? null, $fields['kategori3'] ?? null,
                ])),
                'hours' => $fields['jam'] ?? null,
                'days' => $source['hasil'][0]['data_output']['bil_hari_sebulan']
                    ?? (empty($fields['bil_hari']) ? ($fields['kekerapan'] ?? null) : null),
                'months' => $fields['bil_bulan'] ?? null,
                'amount' => $source['hasil'] === [] ? null : (string) $amount,
                'source' => $source,
            ];
        });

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
        $params = array_filter(['anggaran' => $estimate['id'], 'carian' => $query, 'susun' => $sort]);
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

    private function activities(User $user): array
    {
        $roles = [Peranan::PenyeliaBidaan->value];
        if ($user->ptj?->kategori === 'JPNT') {
            $roles[] = Peranan::KetuaBidaan->value;
        }

        return $user->penugasanPeranan()->whereIn('peranan', $roles)
            ->whereNotNull('aktiviti_kewangan_id')->pluck('aktiviti_kewangan_id')->unique()->all();
    }

    private function statuses(): array
    {
        return [StatusBidaan::DalamSemakan->value, StatusBidaan::Muktamad->value];
    }
}
