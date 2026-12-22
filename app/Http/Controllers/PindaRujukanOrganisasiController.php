<?php

namespace App\Http\Controllers;

use App\Enums\Peranan;
use App\Services\KitarHayatRujukanOrganisasi;
use App\Services\UrusRujukanOrganisasi;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PindaRujukanOrganisasiController extends Controller
{
    public function __construct(private UrusRujukanOrganisasi $service) {}

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->penugasanPeranan()->where('peranan', Peranan::Superadmin)->exists(), 403);
    }

    private function context(Request $request): array
    {
        return array_filter(Arr::only($request->query(), ['q', 'page', 'kategori', 'daerah', 'jenis', 'ptj']), 'is_string');
    }

    public function lifecycleConfirm(Request $request, string $section, int $record, string $action, KitarHayatRujukanOrganisasi $lifecycle)
    {
        $this->authorizeAdmin($request);
        $model = $this->service->model($section, $record);
        abort_unless($lifecycle->tindakan($model) === $action, 409, 'Tindakan ini tidak lagi tersedia.');
        [, $title] = UrusRujukanOrganisasi::SECTIONS[$section];
        [$label, $icon, $message] = KitarHayatRujukanOrganisasi::TINDAKAN[$action];
        $revision = $this->service->revision($section, $model);
        $context = $this->context($request);

        return view('abm.references-lifecycle', compact('model', 'section', 'title', 'action', 'label', 'icon', 'message', 'revision', 'context'));
    }

    public function lifecycleApply(Request $request, string $section, int $record, string $action, KitarHayatRujukanOrganisasi $lifecycle)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'semakan' => ['required', 'string', 'size:64'],
            'alasan' => ['required', 'string', 'max:1000'],
            'disahkan' => ['required', 'accepted'],
        ], ['alasan.required' => 'Nyatakan alasan tindakan untuk jejak audit.']);
        try {
            $lifecycle->laksana($section, $record, $action, $data['semakan'], $data['alasan']);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23503') {
                abort(409, 'Rujukan ini telah digunakan dan tidak boleh dipadam.');
            }
            throw $exception;
        }

        return redirect()->route('references', ['section' => $section] + $this->context($request))
            ->with('status', match ($action) {
                'padam' => 'Rujukan dipadam.',
                'nyahaktifkan' => 'Rujukan dinyahaktifkan untuk penggunaan baharu.',
                'aktifkan-semula' => 'Rujukan diaktifkan semula.',
            });
    }

public function create(Request $request, string $section)
    {
        $this->authorizeAdmin($request);
        [, $title, $labels] = UrusRujukanOrganisasi::SECTIONS[$section];
        $context = $this->context($request);
        $options = $this->options($section);

        return view('abm.references-create', compact('section', 'title', 'labels', 'context', 'options'));
    }

    private function options(string $section): array
    {
        return match ($section) {
            'ptj' => ['kategori' => array_combine(UrusRujukanOrganisasi::KATEGORI, UrusRujukanOrganisasi::KATEGORI),
                'daerah' => $this->service->daerah()],
            'tempat-bertugas' => ['jenis' => UrusRujukanOrganisasi::JENIS,
                'ptj_id' => \App\Models\Ptj::query()->whereNull('nyahaktif_pada')->orderBy('nama')->orderBy('kod_ptj')
                    ->get()->mapWithKeys(fn ($ptj) => [$ptj->id => $ptj->nama.' ('.$ptj->kod_ptj.')'])->all()],
            default => [],
        };
    }

    public function store(Request $request, string $section)
    {
        $this->authorizeAdmin($request);
        $rules = [
            'nama' => ['required', 'string', 'max:255'],
            'alasan' => ['required', 'string', 'max:1000'],
            'nama_kanonik' => ['prohibited'],
            'singkatan_kanonik' => ['prohibited'],
            'nyahaktif_pada' => ['prohibited'],
        ] + match ($section) {
            'ptj' => [
                'kod_ptj' => ['required', 'string', 'regex:/^[A-Za-z0-9]{8}$/D'],
                'kategori' => ['required', Rule::in(UrusRujukanOrganisasi::KATEGORI)],
                'daerah' => ['required', Rule::in(array_keys($this->service->daerah()))],
            ],
            'aktiviti' => ['singkatan' => ['nullable', 'string', 'max:30']],
            'tempat-bertugas' => [
                'jenis' => ['required', Rule::in(array_keys(UrusRujukanOrganisasi::JENIS))],
                'ptj_id' => ['required', 'integer'],
            ],
        };
        $data = $request->validate($rules, [
            'nama.required' => 'Masukkan nama rujukan.',
            'kod_ptj.regex' => 'Kod PTJ mesti mengandungi lapan huruf atau angka.',
            'alasan.required' => 'Nyatakan alasan penambahan untuk jejak audit.',
        ]);
        try {
            $record = $this->service->create($section, Arr::only($data, array_keys(UrusRujukanOrganisasi::SECTIONS[$section][2])), $data['alasan']);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                $field = $section === 'ptj' ? 'kod_ptj' : 'nama';
                throw ValidationException::withMessages([$field => 'Identiti rujukan ini sudah digunakan.']);
            }
            throw $exception;
        }

        return redirect()->route('references', ['section' => $section, 'q' => $record->nama])
            ->with('status', 'Rujukan baharu disimpan.');
    }



    public function edit(Request $request, string $section, int $record)
    {
        $this->authorizeAdmin($request);
        $model = $this->service->model($section, $record);
        [, $title, $labels] = UrusRujukanOrganisasi::SECTIONS[$section];
        $editable = $this->service->editable($model);
        $revision = $this->service->revision($section, $model);
        $context = $this->context($request);

        $options = array_intersect_key($this->options($section), array_flip($editable));

        return view('abm.references-edit', compact('model', 'section', 'title', 'labels', 'editable', 'revision', 'context', 'options'));
    }

    public function update(Request $request, string $section, int $record)
    {
        $this->authorizeAdmin($request);
        $model = $this->service->model($section, $record);
        $editable = $this->service->editable($model);
        $submittedRevision = $request->input('semakan');
        if (is_string($submittedRevision) && strlen($submittedRevision) === 64) {
            abort_unless(hash_equals($this->service->revision($section, $model), $submittedRevision), 409,
                'Rekod atau penggunaannya telah berubah. Muat semula sebelum menyimpan.');
        }
        $known = ['nama', 'singkatan', ...UrusRujukanOrganisasi::STRUKTUR, 'nama_kanonik', 'singkatan_kanonik'];
        $rules = [
            'semakan' => ['required', 'string', 'size:64'],
            'alasan' => ['required', 'string', 'max:1000'],
        ];
        foreach ($known as $field) {
            $rules[$field] = in_array($field, $editable, true) ? ['required', 'string', 'max:255'] : ['prohibited'];
        }
        $options = $this->options($section);
        $structuralRules = [
            'kod_ptj' => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z0-9]{8}$/D'],
            'kategori' => ['sometimes', 'required', Rule::in(UrusRujukanOrganisasi::KATEGORI)],
            'daerah' => ['sometimes', 'required', Rule::in(array_keys($options['daerah'] ?? []))],
            'jenis' => ['sometimes', 'required', Rule::in(array_keys(UrusRujukanOrganisasi::JENIS))],
            'ptj_id' => ['sometimes', 'required', 'integer'],
        ];
        $rules = array_replace($rules, array_intersect_key($structuralRules, array_flip($editable)));
        if (in_array('singkatan', $editable, true)) {
            $rules['singkatan'] = ['present', 'nullable', 'string', 'max:30'];
        }
        if ($section === 'aktiviti' && in_array('nama', $editable, true)) {
            $rules['nama'][] = Rule::unique('aktiviti_kewangans', 'nama')->ignore($model);
            $rules['nama'][] = Rule::unique('aktiviti_kewangans', 'nama_kanonik')->ignore($model);
        }
        $changingWorkplaceScope = $section === 'tempat-bertugas' && in_array('jenis', $editable, true)
            && (($request->has('jenis') && $request->input('jenis') !== $model->jenis)
                || ($request->has('ptj_id') && filter_var($request->input('ptj_id'), FILTER_VALIDATE_INT) !== $model->ptj_id));
        if ($section === 'tempat-bertugas' && ! $changingWorkplaceScope) {
            $rules['nama'][] = Rule::unique('tempat_bertugas', 'nama')->ignore($model)
                ->where('ptj_id', $model->ptj_id)->where('jenis', $model->jenis);
            $rules['nama'][] = Rule::unique('tempat_bertugas', 'nama_kanonik')->ignore($model)
                ->where('ptj_id', $model->ptj_id)->where('jenis', $model->jenis);
        }
        $data = $request->validate($rules, [
            'nama.required' => 'Masukkan nama rujukan.',
            'nama.unique' => 'Nama rujukan ini sudah digunakan dalam skop yang sama.',
            'alasan.required' => 'Nyatakan alasan pindaan untuk jejak audit.',
        ]);
        try {
            $this->service->update($section, $record, Arr::only($data, $editable), $data['semakan'], $data['alasan']);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['nama' => 'Nama rujukan ini sudah digunakan dalam skop yang sama.']);
            }
            throw $exception;
        }

        return redirect()->route('references', ['section' => $section] + $this->context($request))
            ->with('status', 'Pindaan rujukan disimpan.');
    }
}
