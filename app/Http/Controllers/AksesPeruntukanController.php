<?php

namespace App\Http\Controllers;

use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\TetapanAksesPtj;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesTempatBertugas;
use App\Services\PengurusanAksesPeruntukan;
use App\Services\PengurusanPengguna;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AksesPeruntukanController extends Controller
{
    public function index(Request $request, PengurusanPengguna $users)
    {
        abort_unless($users->bolehUrus($request->user()), 403);
        $request->validate(['q' => 'nullable|string|max:255']);
        $search = trim((string) $request->query('q'));
        $ptjs = Ptj::untukBidaan()->when($search !== '', fn ($q) => $q->where(fn ($row) =>
            $row->where('nama', 'ilike', '%'.$search.'%')->orWhere('kod_ptj', 'ilike', '%'.$search.'%')
                ->orWhereHas('tempatBertugas', fn ($place) => $place->where('nama', 'ilike', '%'.$search.'%'))))
            ->susunHierarki()->paginate(25)->withQueryString();
        $overrides = TetapanAksesPtj::whereIn('ptj_id', $ptjs->pluck('id'))->get()->groupBy('ptj_id');
        // Use the existing workplace parent relationship, not a parallel organisational tree.
        $places = TempatBertugas::whereIn('ptj_id', $ptjs->pluck('id'))
            ->whereIn('jenis', ['sektor', 'sekolah_non_ptj','ipg'])->orderBy('jenis')->orderByRaw('lower(nama)')->orderBy('id')->get(['id','ptj_id','nama','jenis']);
        $placeCounts = TetapanAksesTempatBertugas::whereIn('tempat_bertugas_id', $places->pluck('id'))
            ->selectRaw('tempat_bertugas_id, count(*) as total')->groupBy('tempat_bertugas_id')->pluck('total', 'tempat_bertugas_id');
        $placesByPtj = $places->groupBy('ptj_id');
        return response()->view('abm.permissions.index', ['ptjs' => $ptjs, 'search' => $search, 'overrides' => $overrides,
            'categories' => app(PengurusanAksesPeruntukan::class)->kategoriBidaan(), 'placesByPtj' => $placesByPtj, 'placeCounts' => $placeCounts])
            ->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request, string $kind, string $key, PengurusanPengguna $users, PengurusanAksesPeruntukan $service)
    {
        abort_unless($users->bolehUrus($request->user()), 403);
        return $this->editor($kind, $key, $service);
    }

    private function editor(string $kind, string $key, PengurusanAksesPeruntukan $service, ?array $conflictDraft = null)
    {
        $target = $service->sasaran($kind, $key);
        $states = AktivitiKewangan::susunHierarki()->get()
            ->filter(fn ($activity) => !$activity->skopTerhad() || ($target['kind'] !== 'kategori'
                && $activity->membenarkanPtj($target['ptj_id'])
                && $activity->membenarkanTempat($target['tempat_bertugas_id'] ?? null)))
            ->filter(fn ($activity) => ($target['jenis_tempat'] ?? null) !== 'ipg' || \App\Services\RujukanIpg::isEarly($activity))
            ->map(fn ($activity) => $service->keadaan($target, $activity));
        $places = $kind === 'ptj' ? TempatBertugas::where('ptj_id', $target['ptj_id'])->orderBy('nama')->orderBy('id')->get() : collect();
        $placeCounts = TetapanAksesTempatBertugas::whereIn('tempat_bertugas_id', $places->pluck('id'))
            ->selectRaw('tempat_bertugas_id, count(*) as total')->groupBy('tempat_bertugas_id')->pluck('total', 'tempat_bertugas_id');
        return response()->view('abm.permissions.edit', compact('target', 'states', 'places', 'placeCounts', 'conflictDraft'), $conflictDraft === null ? 200 : 409)->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, string $kind, string $key, int $activity, PengurusanPengguna $users, PengurusanAksesPeruntukan $service)
    {
        abort_unless($users->bolehUrus($request->user()), 403);
        try {
            $service->simpan($kind, $key, $activity, $request->all() + ['settings' => []]);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 409) throw $exception;
            $draft = $request->only(['revision', 'reason', 'activity', 'settings']);
            $draft['permission_target'] = $kind.':'.$key;
            $draft['permission_activity_id'] = $activity;
            return $this->editor($kind, $key, $service, $draft);
        } catch (QueryException $exception) {
            Log::notice('abm.permissions.save_failed', ['exception_type' => get_class($exception)]);
            return back()->withInput($request->only(['permission_target', 'permission_activity_id', 'revision', 'reason', 'activity', 'settings']))
                ->withErrors(['save' => 'Tetapan tidak disimpan. Muat semula dan cuba lagi.']);
        }
        return redirect()->route('permissions.edit', [$kind, $key])->with('status', 'Tetapan Aktiviti Kewangan dan OS disimpan.');
    }
}
