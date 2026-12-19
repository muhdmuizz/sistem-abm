<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\Kitaran;
use App\Services\PenerbitanKadarOs21000;
use App\Services\RujukanKadarPerjalanan;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class KadarOsController extends Controller
{
    public function __construct(private RujukanKadarPerjalanan $reference) {}

    private function authorise(Request $request): void
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan', Peranan::Superadmin)->exists(), 403);
    }

    public function index(Request $request)
    {
        $this->authorise($request);
        $cycles = Kitaran::orderByDesc('tahun')->get(['id', 'tahun']);
        $cycle = $cycles->first(fn (Kitaran $entry) => (string) $entry->id === $request->query('kitaran'));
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
        $page = LengthAwarePaginator::resolveCurrentPage();
        $records = new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page, [
            'path' => $request->url(), 'query' => $filters + ($cycle ? ['kitaran' => $cycle->id] : []),
        ]);

        return view('abm.os-rates.index', compact('cycles', 'cycle', 'options', 'filters', 'records'));
    }

    public function edit(Request $request, Kitaran $kitaran)
    {
        $this->authorise($request);
        $key = $request->query('padanan');
        $rate = collect($this->reference->rows($kitaran->id))
            ->first(fn (array $row) => RujukanKadarPerjalanan::key($row) === $key);
        abort_if($rate === null || !RujukanKadarPerjalanan::publishable($rate), 404);

        return view('abm.os-rates.edit', compact('kitaran', 'key', 'rate'));
    }

    public function preview(Request $request, Kitaran $kitaran, PenerbitanKadarOs21000 $publication)
    {
        $this->authorise($request);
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
            'amount' => $amount, 'reason' => $input['alasan'], 'fingerprint' => $result['fingerprint'],
        ]);

        return view('abm.os-rates.preview', compact('kitaran', 'input', 'result', 'confirmation'));
    }

    public function publish(Request $request, Kitaran $kitaran, PenerbitanKadarOs21000 $publication)
    {
        $this->authorise($request);
        $pending = $request->session()->get('abm_os21000_rate_confirmation');
        abort_unless($pending && $pending['cycle'] === $kitaran->id && $pending['id'] === $request->input('confirmation'),
            409, 'Semak impak kadar sebelum menerbitkan.');
        $publication->publish($kitaran->id, $pending);
        $request->session()->forget('abm_os21000_rate_confirmation');

        return redirect()->route('os-rates.index', ['kitaran' => $kitaran->id])->with('status', 'Kadar OS21000 telah diterbitkan.');
    }
}
