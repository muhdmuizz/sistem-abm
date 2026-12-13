<?php

namespace App\Http\Controllers;

use App\Models\CadanganItemAnggaran;
use App\Services\RuangBidaPeruntukan;
use App\Services\UrusCadanganItem;
use Illuminate\Http\Request;

class SemakanCadanganItemController extends Controller
{
    public function index(Request $request, RuangBidaPeruntukan $workspace)
    {
        abort_unless($workspace->admin($request->user()), 403);

        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 255) : '';
        $status = $request->query('status');
        $status = is_string($status) && array_key_exists($status, CadanganItemAnggaran::STATUS) ? $status : '';
        $osSearch = preg_match('/^OS\s*(\d{1,5})$/i', $search, $matches) ? $matches[1] : $search;

        return view('abm.estimates.semakan-cadangan', [
            'proposals' => CadanganItemAnggaran::with('ptj')
                ->when($search !== '', fn ($query) => $query->where(fn ($row) => $row
                    ->where('nama', 'ilike', '%'.$search.'%')->orWhere('kategori', 'ilike', '%'.$search.'%')
                    ->orWhere('kod_os', 'ilike', '%'.$osSearch.'%')
                    ->orWhereHas('ptj', fn ($ptj) => $ptj->where('nama', 'ilike', '%'.$search.'%')->orWhere('kod_ptj', 'ilike', '%'.$search.'%'))))
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->orderByRaw("CASE WHEN status = 'menunggu' THEN 0 ELSE 1 END")
                ->latest('id')->paginate(20)->withQueryString(),
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(Request $request, int $proposal, RuangBidaPeruntukan $workspace)
    {
        abort_unless($workspace->admin($request->user()), 403);

        return view('abm.estimates.semakan-cadangan-detail', [
            'item' => CadanganItemAnggaran::with(['pemohon', 'ptj', 'penyemak'])->findOrFail($proposal),
            'filters' => $request->only(['q', 'status', 'page']),
        ]);
    }

    public function decide(Request $request, int $proposal, UrusCadanganItem $items)
    {
        $items->decide($proposal, $request->only(['status', 'kadar', 'catatan']));

        return redirect()->route('item-proposals.show', [$proposal] + $request->only(['q', 'page']) + [
            'status' => $request->query('status'),
        ])->with('status', 'Keputusan cadangan disimpan.');
    }
}
