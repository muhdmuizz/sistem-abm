<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Models\RujukanOs;
use App\Services\UrusRujukanOs;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

final class RujukanOsController extends Controller
{
    public function __construct(private UrusRujukanOs $catalogue) {}

    public function form(Request $request, ?RujukanOs $os = null)
    {
        $this->authorise($request);
        if ($os !== null) {
            $os = RujukanOs::query()->denganPenggunaan()->findOrFail($os->id);
        }
        $filters = $this->filters($request);

        return view('abm.os-catalogue.form', compact('os', 'filters'));
    }

    public function save(Request $request, ?RujukanOs $os = null)
    {
        $this->authorise($request);
        if ($os !== null && $request->has('nama_paparan')) {
            $data=$request->validate(['nama_paparan'=>'required|string|max:255','semakan'=>'required|string|size:64','alasan'=>'required|string|max:1000','kod_objek'=>'prohibited','butiran_perbelanjaan'=>'prohibited']);
            $this->catalogue->pindaLabel($os->id,$data['nama_paparan'],$data['semakan'],$data['alasan']);
            return redirect()->route('references',['section'=>'os']+$this->filters($request))->with('status','Nama paparan OS dipinda.');
        }
        $code = $request->input('kod_objek');
        $identity = Rule::unique('rujukan_os', 'butiran_perbelanjaan')->where('kod_objek', is_string($code) ? $code : '');
        if ($os !== null) {
            $identity->ignore($os);
        }
        $data = $request->validate([
            'kod_objek' => ['bail', 'required', 'string', 'regex:/^\d{5}$/D'],
            'butiran_perbelanjaan' => ['bail', 'required', 'string', 'max:255', $identity],
            'semakan' => $os === null ? ['prohibited'] : ['required', 'string', 'size:64'],
        ], [
            'kod_objek.required' => 'Masukkan kod objek.',
            'kod_objek.regex' => 'Kod objek mesti mengandungi lima digit.',
            'butiran_perbelanjaan.required' => 'Masukkan butiran perbelanjaan.',
            'butiran_perbelanjaan.max' => 'Butiran perbelanjaan mesti 255 aksara atau kurang.',
            'butiran_perbelanjaan.unique' => 'Kod dan butiran OS ini sudah wujud.',
        ]);
        $this->catalogue->simpan($os?->id, Arr::only($data, ['kod_objek', 'butiran_perbelanjaan']), $data['semakan'] ?? null);

        return redirect()->route('references', ['section' => 'os'] + $this->filters($request))
            ->with('status', $os === null ? 'OS ditambah.' : 'Pindaan OS disimpan.');
    }

    public function confirmDelete(Request $request, RujukanOs $os)
    {
        $this->authorise($request);
        $os = $this->unused($os);
        $filters = $this->filters($request);

        return view('abm.os-catalogue.delete', compact('os', 'filters'));
    }

    public function delete(Request $request, RujukanOs $os)
    {
        $this->authorise($request);
        $data = $request->validate(['semakan' => ['required', 'string', 'size:64'], 'disahkan' => ['accepted']]);
        $this->catalogue->padam($os->id, $data['semakan']);

        return redirect()->route('references', ['section' => 'os'] + $this->filters($request))->with('status', 'OS dipadam.');
    }

    private function authorise(Request $request): void
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan', Peranan::Superadmin)->exists(), 403);
    }

    private function unused(RujukanOs $os): RujukanOs
    {
        $record = RujukanOs::query()->denganPenggunaan()->findOrFail($os->id);
        abort_if($record->sedangDigunakan(), 409, 'OS ini sudah digunakan dalam rekod lain.');

        return $record;
    }

    private function filters(Request $request): array
    {
        return array_filter(Arr::only($request->query(), ['q', 'status', 'susun', 'page']), 'is_string');
    }
}
