<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Services\ImportPerbelanjaanSejarah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PerbelanjaanSejarahController extends Controller
{
    public function index(Request $request)
    {
        $this->admin($request);
        $imports = DB::table(ImportPerbelanjaanSejarah::IMPORT)->orderByDesc('tahun')->orderByDesc('id')->paginate(25);
        return view('abm.perbelanjaan-sejarah', compact('imports'));
    }

    public function store(Request $request, ImportPerbelanjaanSejarah $service)
    {
        $this->admin($request);
        $data = $request->validate([
            'tahun' => ['required', 'integer', 'min:1900', 'max:'.now('Asia/Kuala_Lumpur')->year],
            'fail' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'helaian' => ['nullable', 'string', 'max:100'],
            'catatan_sumber' => ['required', 'string', 'max:1000'],
        ], [], ['fail' => 'Fail Excel', 'tahun' => 'Tahun Kewangan', 'catatan_sumber' => 'Catatan Sumber']);
        $file = $data['fail'];
        $id = $service->pratonton($request->user(), $file->getRealPath(),
            mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255),
            (int) $data['tahun'], $data['helaian'] ?? null, $data['catatan_sumber']);
        return redirect()->route('historical.show', $id);
    }

    public function show(Request $request, int $import)
    {
        $this->admin($request);
        $record = DB::table(ImportPerbelanjaanSejarah::IMPORT)->where('id', $import)->first();
        abort_if($record === null, 404);
        $detail = DB::table(ImportPerbelanjaanSejarah::DETAIL)->where('import_id', $import);
        $scope = (clone $detail)->selectRaw('count(distinct ptj_id) as ptj, count(distinct aktiviti_kewangan_id) as program')->first();
        $rows = $detail->orderBy('baris_sumber')->paginate(25);
        $importErrors = json_decode($record->ralat, true, flags: JSON_THROW_ON_ERROR);
        $previous = $record->menggantikan_id ? DB::table(ImportPerbelanjaanSejarah::IMPORT)->where('id', $record->menggantikan_id)->first() : null;
        return view('abm.perbelanjaan-sejarah-preview', compact('record', 'scope', 'rows', 'importErrors', 'previous'));
    }

    public function verify(Request $request, int $import, ImportPerbelanjaanSejarah $service)
    {
        $this->admin($request);
        $data = $request->validate([
            'lengkap' => ['accepted'], 'alasan' => ['required', 'string', 'max:1000'],
        ], ['lengkap.accepted' => 'Sahkan bahawa liputan sumber akhir tahun lengkap dan telah disemak.'], ['alasan' => 'Alasan Pengesahan']);
        $service->sahkan($request->user(), $import, $data['alasan']);
        return redirect()->route('historical.show', $import)->with('status', 'Data akhir tahun telah disahkan.');
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan', Peranan::Superadmin->value)->exists(), 403);
    }
}
