<?php

namespace App\Http\Controllers;

use App\Models\CadanganItemAnggaran;
use App\Models\Ptj;
use App\Services\RuangBidaPeruntukan;
use App\Services\UrusCadanganItem;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class SemakanCadanganItemController extends Controller
{
    private const FILTERS = ['os', 'kategori', 'subkategori', 'ptj', 'status'];

    public function index(Request $request, RuangBidaPeruntukan $workspace)
    {
        abort_unless($workspace->admin($request->user()), 403);

        $filters = $this->filters($request);
        $base = CadanganItemAnggaran::where('status', '<>', 'ditarik_balik');
        $classifications = (clone $base)->select('kod_os', 'kategori')->distinct()->get();
        $options = [
            'os' => $classifications->pluck('kod_os')->unique()->sort()->mapWithKeys(fn ($os) => [$os => 'OS'.$os]),
            'kategori' => $classifications->map->kategoriCadangan()->unique()->sort()->mapWithKeys(fn ($label) => [$label => $label]),
            'subkategori' => $classifications->map->subkategoriCadangan()->filter()->unique()->sort()->mapWithKeys(fn ($label) => [$label => $label]),
            'ptj' => Ptj::whereIn('id', (clone $base)->select('ptj_id'))->susunHierarki()->pluck('nama', 'id'),
            'status' => Arr::except(CadanganItemAnggaran::STATUS, 'ditarik_balik'),
        ];

        return view('abm.estimates.semakan-cadangan', [
            'proposals' => $base->with(['ptj', 'pemohon'])
                ->when(isset($filters['os']), fn ($query) => $query->where('kod_os', $filters['os']))
                ->when(isset($filters['kategori']), fn ($query) => $filters['kategori'] === CadanganItemAnggaran::RAW_MATERIAL_CATEGORY
                    ? $query->where('kod_os', '26000')
                    : $query->where('kod_os', '<>', '26000')->where('kategori', $filters['kategori']))
                ->when(isset($filters['subkategori']), fn ($query) => $query->where('kod_os', '26000')->where('kategori', $filters['subkategori']))
                ->when(isset($filters['ptj']), fn ($query) => $query->where('ptj_id', (int) $filters['ptj']))
                ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
                ->orderByRaw("CASE WHEN status = 'menunggu' THEN 0 ELSE 1 END")
                ->latest('id')->paginate(20)->appends($filters),
            'filters' => $filters,
            'options' => $options,
        ]);
    }

    public function show(Request $request, int $proposal, RuangBidaPeruntukan $workspace)
    {
        abort_unless($workspace->admin($request->user()), 403);

        return view('abm.estimates.semakan-cadangan-detail', [
            'item' => CadanganItemAnggaran::with(['pemohon', 'ptj', 'penyemak', 'anggaran.rujukanOs'])
                ->where('status', '<>', 'ditarik_balik')->findOrFail($proposal),
            'filters' => $this->filters($request, includePage: true),
        ]);
    }

    public function decide(Request $request, int $proposal, UrusCadanganItem $items)
    {
        $payload = $request->isJson() ? $request->json()->all() : $request->request->all();
        $items->decide($proposal, Arr::only($payload, ['status', 'kadar', 'catatan']));

        return redirect()->route('item-proposals.show', [$proposal] + $this->filters($request, includePage: true))
            ->with('status', 'Keputusan cadangan disimpan.');
    }

    private function filters(Request $request, bool $includePage = false): array
    {
        $fields = $includePage ? [...self::FILTERS, 'page'] : self::FILTERS;

        return array_filter(Arr::only($request->query(), $fields), fn ($value) => is_string($value)
            && trim($value) !== '' && mb_strlen($value) <= 255);
    }
}
