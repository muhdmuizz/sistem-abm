<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Services\UrusRujukanPersonel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RujukanPersonelController extends Controller
{
    public function __construct(private UrusRujukanPersonel $service) {}

    private function admin(Request $request): void
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan', Peranan::Superadmin)->exists(), 403);
    }

    public function index(Request $request)
    {
        $scope = app(\App\Services\SkopRujukan::class);
        abort_unless($scope->canViewPersonnel($request->user()), 403);
        $canManage = $scope->canManage($request->user());
        $query = $request->validate(['q' => 'nullable|string|max:200', 'status' => 'nullable|in:aktif,nyahaktif']);
        $rows = DB::table(UrusRujukanPersonel::TABLE);
        if (!empty($query['q'])) {
            $q = '%'.$query['q'].'%';
            $rows->where(fn ($r) => $r->whereLike('jawatan', $q)->orWhereLike('gred', $q)->orWhereLike('nama_jawatan', $q)->orWhereLike('nama_gred', $q));
        }
        if (($query['status'] ?? null) === 'aktif') { $rows->whereNull('nyahaktif_pada'); }
        if (($query['status'] ?? null) === 'nyahaktif') { $rows->whereNotNull('nyahaktif_pada'); }
        $records = $rows->orderBy('jawatan')->orderBy('id')->paginate(25)->withQueryString();
        return view('abm.personnel.index', compact('records', 'query', 'canManage'));
    }

    public function create(Request $request)
    {
        $this->admin($request);
        $grades = DB::table(UrusRujukanPersonel::TABLE)->where('sumber_asal', true)->where('gred', '<>', 'VU7')->distinct()->orderBy('gred')->pluck('gred');
        return view('abm.personnel.form', ['row' => null, 'grades' => $grades]);
    }

    public function store(Request $request)
    {
        $this->admin($request);
        $money = ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'regex:/^\d+(\.\d{1,2})?$/D'];
        $data = $request->validate([
            'jawatan' => 'required|string|max:200', 'gred' => 'required|string|max:20', 'klasifikasi' => 'required|string|max:100',
            'gaji_minimum' => $money, 'gaji_maksimum' => $money, 'gaji_median' => $money, 'kgt' => $money,
            'rujukan_kelulusan' => 'required|string|max:1000', 'alasan' => 'required|string|max:1000',
        ]);
        $id = $this->service->create($data);
        return redirect()->route('personnel.index', ['q' => $this->service->row($id)->jawatan])->with('status', 'Rujukan baharu disimpan.');
    }

    public function edit(Request $request, int $record)
    {
        $this->admin($request);
        $row = $this->service->row($record);
        $revision = $this->service->revision($row);
        return view('abm.personnel.form', compact('row', 'revision'));
    }

    public function update(Request $request, int $record)
    {
        $this->admin($request);
        $data = $request->validate([
            'semakan' => 'required|string|size:64', 'nama_jawatan' => 'required|string|max:200',
            'nama_gred' => 'required|string|max:60', 'alasan' => 'required|string|max:1000',
            'jawatan' => 'prohibited', 'gred' => 'prohibited', 'gaji_median' => 'prohibited', 'kgt' => 'prohibited',
        ]);
        $this->service->update($record, $data['semakan'], $data);
        return redirect()->route('personnel.index', ['q' => $this->service->row($record)->jawatan])->with('status', 'Pindaan rujukan disimpan.');
    }

    public function confirm(Request $request, int $record, string $action)
    {
        $this->admin($request);
        $row = $this->service->row($record);
        abort_unless($action === ($row->nyahaktif_pada === null ? 'nyahaktifkan' : 'aktifkan-semula'), 409);
        $revision = $this->service->revision($row);
        [$label, $icon, $message] = \App\Services\KitarHayatRujukanOrganisasi::TINDAKAN[$action];
        return view('abm.personnel.lifecycle', compact('row', 'action', 'revision', 'label', 'icon', 'message'));
    }

    public function apply(Request $request, int $record, string $action)
    {
        $this->admin($request);
        $data = $request->validate(['semakan' => 'required|string|size:64', 'alasan' => 'required|string|max:1000', 'disahkan' => 'required|accepted']);
        $this->service->lifecycle($record, $data['semakan'], $action, $data['alasan']);
        return redirect()->route('personnel.index', ['q' => $this->service->row($record)->jawatan])->with('status', 'Status rujukan dikemas kini.');
    }
}
