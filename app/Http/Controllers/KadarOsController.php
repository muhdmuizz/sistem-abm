<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\Kitaran;
use App\Models\RujukanOs;
use App\Services\PenerbitanKadarGlobal;
use App\Services\RujukanKadarGlobal;
use App\Services\PembukaanFasa;
use App\Services\RujukanKadarBerkongsi;
use App\Services\RujukanKadarPerjalanan;

use App\Services\RujukanKadarUmum;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class KadarOsController extends Controller
{
    public function __construct(private RujukanKadarPerjalanan $reference) {}

    private function authorise(Request $request): void
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan', Peranan::Superadmin)->exists(), 403);
    }

    private function selectedOs(Request $request): ?RujukanOs
    {
        $id = $request->query('os');
        if ($id === null) {
            return null;
        }
        $osId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($osId === false, 404);
        $os = RujukanOs::findOrFail($osId);
        abort_unless($os->adaKadarTerurus() || RujukanKadarUmum::supports($os) || RujukanKadarBerkongsi::family($os) !== null, 404);

        return $os;
    }

    private function catalogueContext(Request $request): array
    {
        $context = $request->query('senarai');

        return is_array($context)
            ? array_filter(Arr::only($context, ['q', 'status', 'susun', 'page']), 'is_string')
            : [];
    }

    private function routeContext(Request $request, ?RujukanOs $os): array
    {
        $catalogue = $this->catalogueContext($request);
        $filters = array_filter(Arr::only($request->query(), ['kategori', 'lokasi', 'gred', 'page', 'q']), 'is_string');

        return ($os ? ['os' => $os->id] : []) + ($catalogue ? ['senarai' => $catalogue] : []) + $filters;
    }

    public function index(Request $request)
    {
        $access = app(\App\Services\SkopRujukan::class);
        abort_unless($access->canView($request->user()), 403);
        $canManage = $access->canManage($request->user());
        $selectedOs = $this->selectedOs($request);
        if (!$canManage) {
            abort_unless($selectedOs !== null && $request->query('kitaran', '0') === '0', 403);
            $access->authoriseOs($request->user(), $selectedOs);
        }
        $catalogueContext = $this->catalogueContext($request);
        $osContext = ($selectedOs ? ['os' => $selectedOs->id] : []) + ($catalogueContext ? ['senarai' => $catalogueContext] : []);
        $cycles = $canManage ? Kitaran::orderByDesc('tahun')->get(['id', 'tahun']) : collect();
        $scope = $request->query('kitaran', '0');
        $cycle = $scope === '0' ? RujukanKadarGlobal::context()
            : $cycles->first(fn (Kitaran $entry) => (string) $entry->id === $scope);
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $umum = app(RujukanKadarUmum::class);
            $rows = $umum->rows($cycle?->id);
            $canEdit = $canManage && $cycle !== null && ($cycle->id === 0 || $umum->active($cycle->id));

            return view('abm.os-rates.umum-index', compact('cycles', 'cycle', 'rows', 'canEdit', 'canManage', 'selectedOs', 'osContext', 'catalogueContext'));
        }
        $family = $selectedOs ? RujukanKadarBerkongsi::family($selectedOs) : null;
        if ($family !== null) {
            $rateOnly = true;
            $familyTitle = RujukanKadarBerkongsi::heading($family);
            $entries = collect(app(RujukanKadarBerkongsi::class)->rows($family, $cycle?->id, $cycle?->tahun ?? 0));
            $rawSearch = $request->query('q');
            $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 120) : '';
            if ($search !== '') {
                $entries = $entries->filter(fn (array $row) => mb_stripos($row['label'], $search) !== false);
            }
            $params = $osContext + ['kitaran' => $cycle?->id ?? 'asal'] + ($search !== '' ? ['q' => $search] : []);
            $page = LengthAwarePaginator::resolveCurrentPage();
            $last = max(1, (int) ceil($entries->count() / 25));
            if ($page > $last) {
                $request->session()->keep('status');

                return redirect()->route('os-rates.index', $params + ($last > 1 ? ['page' => $last] : []));
            }
            $records = new LengthAwarePaginator($entries->forPage($page, 25)->values(), $entries->count(), 25, $page, [
                'path' => $request->url(), 'query' => $params,
            ]);
            $rows = $records->items();
            $osContext += ($search !== '' ? ['q' => $search] : []) + ($page > 1 ? ['page' => $page] : []);
            $canEdit = $canManage && $cycle !== null && ($cycle->id === 0 || app(PembukaanFasa::class)->kitaranAktif($cycle->id));

            return view('abm.os-rates.umum-index', compact('cycles', 'cycle', 'rows', 'canEdit', 'canManage', 'selectedOs',
                'osContext', 'catalogueContext', 'familyTitle', 'rateOnly', 'records', 'search', 'family') + [
                    'personnelOs' => $canManage && $family === 'benefit' ? RujukanOs::query()->where('kod_objek', '11000')->where('butiran_perbelanjaan', 'Gaji dan Upahan')->where('dikecualikan', false)->first() : null,
                ]);
        }
        $canEdit = $canManage && $cycle !== null && ($cycle->id === 0 || $this->reference->active($cycle->id));
        $rows = collect($this->reference->rows($cycle?->id));
        $options = [
            'kategori' => $rows->pluck(1)->unique()->values(),
            'lokasi' => $rows->pluck(2)->unique()->values(),
            'gred' => $rows->pluck(0)->filter(fn (string $grade) => $grade !== '')->unique()->values(),
        ];
        $filters = [];
        foreach (['kategori' => 1, 'lokasi' => 2, 'gred' => 0] as $field => $column) {
            $value = $request->query($field);
            if ($options[$field]->containsStrict($value)) {
                $filters[$field] = $value;
                $rows = $rows->filter(fn (array $row) => $row[$column] === $value);
            }
        }
        $query = $osContext + $filters + ['kitaran' => $cycle?->id ?? 'asal'];
        $page = LengthAwarePaginator::resolveCurrentPage();
        $last = max(1, (int) ceil($rows->count() / 25));
        if ($page > $last) {
            $request->session()->keep('status');

            return redirect()->route('os-rates.index', $query + ($last > 1 ? ['page' => $last] : []));
        }
        $records = new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page, [
            'path' => $request->url(), 'query' => $query,
        ]);

        return view('abm.os-rates.index', compact('cycles', 'cycle', 'canEdit', 'canManage', 'options', 'filters', 'records', 'selectedOs', 'osContext', 'catalogueContext'));
    }

    private function amendmentContext(int $id): Kitaran
    {
        if ($id === RujukanKadarGlobal::VIRTUAL_CYCLE) { return RujukanKadarGlobal::context(); }
        $cycle = Kitaran::findOrFail($id);
        abort_unless(app(PembukaanFasa::class)->kitaranAktif($id), 409, 'Kitaran ini tidak mempunyai fasa aktif.');
        return $cycle;
    }

    public function edit(Request $request, int $kitaran)
    {
        $this->authorise($request);
        $kitaran = $this->amendmentContext($kitaran);
        $selectedOs = $this->selectedOs($request);
        $osContext = $this->routeContext($request, $selectedOs);
        $key = $request->query('padanan');
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $umum = app(RujukanKadarUmum::class);
            $rate = is_string($key) ? ($umum->rows(0)[$key] ?? null) : null;
            abort_unless($rate, 404);

            return view('abm.os-rates.umum-edit', compact('kitaran', 'key', 'rate', 'osContext'));
        }
        $family = $selectedOs ? RujukanKadarBerkongsi::family($selectedOs) : null;
        if ($family !== null) {
            $rate = is_string($key) ? (app(RujukanKadarBerkongsi::class)->rows($family, 0, 0)[$key] ?? null) : null;
            abort_unless($rate, 404);
            $familyTitle = RujukanKadarBerkongsi::heading($family);
            $rateOnly = true;

            return view('abm.os-rates.umum-edit', compact('kitaran', 'key', 'rate', 'osContext', 'familyTitle', 'rateOnly'));
        }
        $rate = collect($this->reference->rows(0))
            ->first(fn (array $row) => RujukanKadarPerjalanan::key($row) === $key);
        abort_if($rate === null || !RujukanKadarPerjalanan::publishable($rate), 404);

        return view('abm.os-rates.edit', compact('kitaran', 'key', 'rate', 'osContext'));
    }

    public function preview(Request $request, int $kitaran, PenerbitanKadarGlobal $publication)
    {
        $this->authorise($request);
        $kitaran = $this->amendmentContext($kitaran);
        $selectedOs = $this->selectedOs($request);
        $osContext = $this->routeContext($request, $selectedOs);
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $input = $request->validate([
                'padanan' => ['required', 'string', 'size:64'],
                'label' => ['required', 'string', 'max:255'],
                'kadar' => ['nullable', 'string', 'max:128', 'regex:/^\\d+(?:\\.\\d{1,2})?$/D'],
                'alasan' => ['required', 'string', 'max:1000'],
            ], ['kadar.regex' => 'Masukkan kadar dengan maksimum dua tempat perpuluhan.']);
            $amount = isset($input['kadar']) ? (string) BigDecimal::of($input['kadar'])->toScale(2) : null;
            $result = $publication->preview('umum', $input['padanan'], $amount, $input['label']);
            $confirmation = (string) Str::uuid();
            $request->session()->put('abm_umum_rate_confirmation', [
                'id' => $confirmation, 'cycle' => $kitaran->id, 'os' => $selectedOs->id, 'actor' => $request->user()->id,
                'key' => $input['padanan'], 'amount' => $amount, 'label' => $input['label'],
                'reason' => $input['alasan'], 'fingerprint' => $result['fingerprint'],
            ]);

            return view('abm.os-rates.umum-preview', compact('kitaran', 'input', 'result', 'confirmation', 'osContext'));
        }
        $family = $selectedOs ? RujukanKadarBerkongsi::family($selectedOs) : null;
        if ($family !== null) {
            $input = $request->validate([
                'padanan' => ['required', 'string', 'size:64'],
                'kadar' => ['required', 'string', 'max:128', 'regex:/^\d+(?:\.\d{1,2})?$/D'],
                'alasan' => ['required', 'string', 'max:1000'],
            ], ['kadar.regex' => 'Masukkan kadar dengan maksimum dua tempat perpuluhan.']);
            $amount = (string) BigDecimal::of($input['kadar'])->toScale(2);
            $result = $publication->preview($family, $input['padanan'], $amount);
            $confirmation = (string) Str::uuid();
            $request->session()->put('abm_shared_rate_confirmation', [
                'id' => $confirmation, 'cycle' => $kitaran->id, 'os' => $selectedOs->id, 'actor' => $request->user()->id,
                'family' => $family, 'key' => $input['padanan'], 'amount' => $amount,
                'reason' => $input['alasan'], 'fingerprint' => $result['fingerprint'],
            ]);
            $familyTitle = RujukanKadarBerkongsi::heading($family);
            $rateOnly = true;

            return view('abm.os-rates.umum-preview', compact('kitaran', 'input', 'result', 'confirmation', 'osContext', 'familyTitle', 'rateOnly'));
        }
        $input = $request->validate([
            'padanan' => ['required', 'string', 'max:255'],
            'kadar' => ['required', 'string', 'max:128', 'regex:/^\d+(?:\.\d{1,2})?$/D'],
            'alasan' => ['required', 'string', 'max:1000'],
        ], ['kadar.regex' => 'Masukkan kadar dengan maksimum dua tempat perpuluhan.']);
        $amount = (string) BigDecimal::of($input['kadar'])->toScale(2);
        $result = $publication->preview('travel', $input['padanan'], $amount);
        $confirmation = (string) Str::uuid();
        $request->session()->put('abm_os21000_rate_confirmation', [
            'id' => $confirmation, 'cycle' => $kitaran->id, 'key' => $input['padanan'],
            'actor' => $request->user()->id,
            'amount' => $amount, 'reason' => $input['alasan'], 'fingerprint' => $result['fingerprint'],
        ]);

        return view('abm.os-rates.preview', compact('kitaran', 'input', 'result', 'confirmation', 'osContext'));
    }

    public function publish(Request $request, int $kitaran, PenerbitanKadarGlobal $publication)
    {
        $this->authorise($request);
        $kitaran = $this->amendmentContext($kitaran);
        $selectedOs = $this->selectedOs($request);
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $pending = $request->session()->get('abm_umum_rate_confirmation');
            abort_unless($pending && $pending['cycle'] === $kitaran->id && $pending['os'] === $selectedOs->id
                && $pending['actor'] === $request->user()->id && $pending['id'] === $request->input('confirmation'),
                409, 'Semak impak rujukan sebelum menerbitkan.');
            $publication->publish($kitaran->id, $pending + ['family' => 'umum']);
            $request->session()->forget('abm_umum_rate_confirmation');

            return redirect()->route('os-rates.index', ['kitaran' => $kitaran->id] + $this->routeContext($request, $selectedOs))
                ->with('status', 'Rujukan OS29000 Umum telah diterbitkan.');
        }
        $family = $selectedOs ? RujukanKadarBerkongsi::family($selectedOs) : null;
        if ($family !== null) {
            $pending = $request->session()->get('abm_shared_rate_confirmation');
            abort_unless($pending && $pending['cycle'] === $kitaran->id && $pending['os'] === $selectedOs->id
                && $pending['actor'] === $request->user()->id && $pending['family'] === $family
                && $pending['id'] === $request->input('confirmation'), 409, 'Semak impak kadar sebelum menerbitkan.');
            $publication->publish($kitaran->id, $pending);
            $request->session()->forget('abm_shared_rate_confirmation');

            return redirect()->route('os-rates.index', ['kitaran' => $kitaran->id] + $this->routeContext($request, $selectedOs))
                ->with('status', 'Kadar '.RujukanKadarBerkongsi::heading($family).' telah diterbitkan.');
        }
        $pending = $request->session()->get('abm_os21000_rate_confirmation');
        abort_unless($pending && $pending['cycle'] === $kitaran->id && ($pending['actor'] ?? null) === $request->user()->id
            && $pending['id'] === $request->input('confirmation'),
            409, 'Semak impak kadar sebelum menerbitkan.');
        $publication->publish($kitaran->id, $pending + ['family' => 'travel']);
        $request->session()->forget('abm_os21000_rate_confirmation');

        return redirect()->route('os-rates.index', ['kitaran' => $kitaran->id] + $this->routeContext($request, $selectedOs))
            ->with('status', 'Kadar OS21000 telah diterbitkan.');
    }
}
