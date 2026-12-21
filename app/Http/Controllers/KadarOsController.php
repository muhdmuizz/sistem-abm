<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\Kitaran;
use App\Models\RujukanOs;
use App\Services\PenerbitanKadarOs21000;
use App\Services\PenerbitanKadarBulanan;
use App\Services\PembukaanFasa;
use App\Services\RujukanKadarBulanan;
use App\Services\RujukanKadarPerjalanan;
use App\Services\PenerbitanKadarUmum;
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
        abort_unless($os->adaKadarTerurus() || RujukanKadarUmum::supports($os) || RujukanKadarBulanan::family($os) !== null, 404);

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
        $filters = array_filter(Arr::only($request->query(), ['kategori', 'lokasi', 'gred', 'page']), 'is_string');

        return ($os ? ['os' => $os->id] : []) + ($catalogue ? ['senarai' => $catalogue] : []) + $filters;
    }

    public function index(Request $request)
    {
        $this->authorise($request);
        $selectedOs = $this->selectedOs($request);
        $catalogueContext = $this->catalogueContext($request);
        $osContext = ($selectedOs ? ['os' => $selectedOs->id] : []) + ($catalogueContext ? ['senarai' => $catalogueContext] : []);
        $cycles = Kitaran::orderByDesc('tahun')->get(['id', 'tahun']);
        $cycle = $cycles->first(fn (Kitaran $entry) => (string) $entry->id === $request->query('kitaran'));
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $umum = app(RujukanKadarUmum::class);
            $rows = $umum->rows($cycle?->id);
            $canEdit = $cycle && $umum->active($cycle->id);

            return view('abm.os-rates.umum-index', compact('cycles', 'cycle', 'rows', 'canEdit', 'selectedOs', 'osContext', 'catalogueContext'));
        }
        $family = $selectedOs ? RujukanKadarBulanan::family($selectedOs) : null;
        if ($family !== null) {
            $rateOnly = true;
            $familyTitle = RujukanKadarBulanan::heading($family);
            $rows = app(RujukanKadarBulanan::class)->rows($family, $cycle?->id);
            $canEdit = $cycle !== null && app(PembukaanFasa::class)->kitaranAktif($cycle->id);

            return view('abm.os-rates.umum-index', compact('cycles', 'cycle', 'rows', 'canEdit', 'selectedOs',
                'osContext', 'catalogueContext', 'familyTitle', 'rateOnly'));
        }
        $canEdit = $cycle !== null && $this->reference->active($cycle->id);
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
        $query = $osContext + $filters + ($cycle ? ['kitaran' => $cycle->id] : []);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $last = max(1, (int) ceil($rows->count() / 25));
        if ($page > $last) {
            $request->session()->keep('status');

            return redirect()->route('os-rates.index', $query + ($last > 1 ? ['page' => $last] : []));
        }
        $records = new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page, [
            'path' => $request->url(), 'query' => $query,
        ]);

        return view('abm.os-rates.index', compact('cycles', 'cycle', 'canEdit', 'options', 'filters', 'records', 'selectedOs', 'osContext', 'catalogueContext'));
    }

    public function edit(Request $request, Kitaran $kitaran)
    {
        $this->authorise($request);
        $selectedOs = $this->selectedOs($request);
        $osContext = $this->routeContext($request, $selectedOs);
        $key = $request->query('padanan');
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $umum = app(RujukanKadarUmum::class);
            abort_unless($umum->active($kitaran->id), 409, 'Kitaran ini tidak mempunyai fasa aktif.');
            $rate = is_string($key) ? ($umum->rows($kitaran->id)[$key] ?? null) : null;
            abort_unless($rate, 404);

            return view('abm.os-rates.umum-edit', compact('kitaran', 'key', 'rate', 'osContext'));
        }
        $family = $selectedOs ? RujukanKadarBulanan::family($selectedOs) : null;
        if ($family !== null) {
            abort_unless(app(PembukaanFasa::class)->kitaranAktif($kitaran->id), 409, 'Kitaran ini tidak mempunyai fasa aktif.');
            $rate = is_string($key) ? (app(RujukanKadarBulanan::class)->rows($family, $kitaran->id)[$key] ?? null) : null;
            abort_unless($rate, 404);
            $familyTitle = RujukanKadarBulanan::heading($family);
            $rateOnly = true;

            return view('abm.os-rates.umum-edit', compact('kitaran', 'key', 'rate', 'osContext', 'familyTitle', 'rateOnly'));
        }
        $rate = collect($this->reference->rows($kitaran->id))
            ->first(fn (array $row) => RujukanKadarPerjalanan::key($row) === $key);
        abort_if($rate === null || !RujukanKadarPerjalanan::publishable($rate), 404);

        abort_unless($this->reference->active($kitaran->id), 409, 'Kitaran ini tidak mempunyai fasa aktif.');

        return view('abm.os-rates.edit', compact('kitaran', 'key', 'rate', 'osContext'));
    }

    public function preview(Request $request, Kitaran $kitaran, PenerbitanKadarOs21000 $publication)
    {
        $this->authorise($request);
        $selectedOs = $this->selectedOs($request);
        $osContext = $this->routeContext($request, $selectedOs);
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $input = $request->validate([
                'padanan' => ['required', 'string', 'size:64'],
                'label' => ['required', 'string', 'max:255'],
                'kadar' => ['nullable', 'string', 'max:128', 'regex:/^\\d+(?:\\.\\d{1,2})?$/D'],
                'alasan' => ['required', 'string', 'max:1000'],
            ], ['kadar.regex' => 'Masukkan kadar RM dengan maksimum dua tempat perpuluhan.']);
            $amount = isset($input['kadar']) ? (string) BigDecimal::of($input['kadar'])->toScale(2) : null;
            $result = app(PenerbitanKadarUmum::class)->preview($kitaran, $input['padanan'], $amount, $input['label']);
            $confirmation = (string) Str::uuid();
            $request->session()->put('abm_umum_rate_confirmation', [
                'id' => $confirmation, 'cycle' => $kitaran->id, 'os' => $selectedOs->id, 'actor' => $request->user()->id,
                'key' => $input['padanan'], 'amount' => $amount, 'label' => $input['label'],
                'reason' => $input['alasan'], 'fingerprint' => $result['fingerprint'],
            ]);

            return view('abm.os-rates.umum-preview', compact('kitaran', 'input', 'result', 'confirmation', 'osContext'));
        }
        $family = $selectedOs ? RujukanKadarBulanan::family($selectedOs) : null;
        if ($family !== null) {
            $input = $request->validate([
                'padanan' => ['required', 'string', 'size:64'],
                'kadar' => ['required', 'string', 'max:128', 'regex:/^\d+(?:\.\d{1,2})?$/D'],
                'alasan' => ['required', 'string', 'max:1000'],
            ], ['kadar.regex' => 'Masukkan kadar RM dengan maksimum dua tempat perpuluhan.']);
            $amount = (string) BigDecimal::of($input['kadar'])->toScale(2);
            $result = app(PenerbitanKadarBulanan::class)->preview($kitaran, $family, $input['padanan'], $amount);
            $confirmation = (string) Str::uuid();
            $request->session()->put('abm_monthly_rate_confirmation', [
                'id' => $confirmation, 'cycle' => $kitaran->id, 'os' => $selectedOs->id, 'actor' => $request->user()->id,
                'family' => $family, 'key' => $input['padanan'], 'amount' => $amount,
                'reason' => $input['alasan'], 'fingerprint' => $result['fingerprint'],
            ]);
            $familyTitle = RujukanKadarBulanan::heading($family);
            $rateOnly = true;

            return view('abm.os-rates.umum-preview', compact('kitaran', 'input', 'result', 'confirmation', 'osContext', 'familyTitle', 'rateOnly'));
        }
        $input = $request->validate([
            'padanan' => ['required', 'string', 'max:255'],
            'kadar' => ['required', 'string', 'max:128', 'regex:/^\d+(?:\.\d{1,2})?$/D'],
            'alasan' => ['required', 'string', 'max:1000'],
        ], ['kadar.regex' => 'Masukkan kadar RM dengan maksimum dua tempat perpuluhan.']);
        $amount = (string) BigDecimal::of($input['kadar'])->toScale(2);
        $result = $publication->preview($kitaran, $input['padanan'], $amount);
        $confirmation = (string) Str::uuid();
        $request->session()->put('abm_os21000_rate_confirmation', [
            'id' => $confirmation, 'cycle' => $kitaran->id, 'key' => $input['padanan'],
            'actor' => $request->user()->id,
            'amount' => $amount, 'reason' => $input['alasan'], 'fingerprint' => $result['fingerprint'],
        ]);

        return view('abm.os-rates.preview', compact('kitaran', 'input', 'result', 'confirmation', 'osContext'));
    }

    public function publish(Request $request, Kitaran $kitaran, PenerbitanKadarOs21000 $publication)
    {
        $this->authorise($request);
        $selectedOs = $this->selectedOs($request);
        if ($selectedOs && RujukanKadarUmum::supports($selectedOs)) {
            $pending = $request->session()->get('abm_umum_rate_confirmation');
            abort_unless($pending && $pending['cycle'] === $kitaran->id && $pending['os'] === $selectedOs->id
                && $pending['actor'] === $request->user()->id && $pending['id'] === $request->input('confirmation'),
                409, 'Semak impak rujukan sebelum menerbitkan.');
            app(PenerbitanKadarUmum::class)->publish($kitaran->id, $pending);
            $request->session()->forget('abm_umum_rate_confirmation');

            return redirect()->route('os-rates.index', ['kitaran' => $kitaran->id] + $this->routeContext($request, $selectedOs))
                ->with('status', 'Rujukan OS29000 Umum telah diterbitkan.');
        }
        $family = $selectedOs ? RujukanKadarBulanan::family($selectedOs) : null;
        if ($family !== null) {
            $pending = $request->session()->get('abm_monthly_rate_confirmation');
            abort_unless($pending && $pending['cycle'] === $kitaran->id && $pending['os'] === $selectedOs->id
                && $pending['actor'] === $request->user()->id && $pending['family'] === $family
                && $pending['id'] === $request->input('confirmation'), 409, 'Semak impak kadar sebelum menerbitkan.');
            app(PenerbitanKadarBulanan::class)->publish($kitaran->id, $pending);
            $request->session()->forget('abm_monthly_rate_confirmation');

            return redirect()->route('os-rates.index', ['kitaran' => $kitaran->id] + $this->routeContext($request, $selectedOs))
                ->with('status', 'Kadar '.RujukanKadarBulanan::heading($family).' telah diterbitkan.');
        }
        $pending = $request->session()->get('abm_os21000_rate_confirmation');
        abort_unless($pending && $pending['cycle'] === $kitaran->id && ($pending['actor'] ?? null) === $request->user()->id
            && $pending['id'] === $request->input('confirmation'),
            409, 'Semak impak kadar sebelum menerbitkan.');
        $publication->publish($kitaran->id, $pending);
        $request->session()->forget('abm_os21000_rate_confirmation');

        return redirect()->route('os-rates.index', ['kitaran' => $kitaran->id] + $this->routeContext($request, $selectedOs))
            ->with('status', 'Kadar OS21000 telah diterbitkan.');
    }
}
