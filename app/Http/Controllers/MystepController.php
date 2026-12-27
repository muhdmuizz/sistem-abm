<?php

namespace App\Http\Controllers;

use App\Models\Bidaan;
use App\Services\DefinisiMystep;
use App\Services\EditorAnggaran;
use App\Services\KelengkapanAnggaran;
use App\Services\NavigasiAnggaran;
use App\Services\RuangBidaPeruntukan;
use App\Services\RuangMystep;
use App\Services\RumusanMystep;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class MystepController extends Controller
{
    public function __construct(private RuangMystep $family, private RuangBidaPeruntukan $workspace) {}

    private function context(Request $request, int $bid): array
    {
        $record = Bidaan::with(['ptj', 'aktivitiKewangan', 'kitaran'])->findOrFail($bid);
        abort_unless($this->workspace->canView($request->user(), $record->ptj_id, $record->aktiviti_kewangan_id), 403);
        $options = $this->family->options($request->user(), $record);
        abort_if($options->isEmpty(), 404);

        return [$record, $options, $this->family->active($options), app(\App\Services\RujukanKadarBerkongsi::class)->forCycle('mystep', $record->kitaran->tahun, $record->kitaran_id)];
    }

    public function show(Request $request, int $bid)
    {
        [$record, , $active, $definition] = $this->context($request, $bid);
        $request->validate(['audit_page' => 'nullable|integer|min:1']);
        $summary = app(RumusanMystep::class)->aggregate($definition,
            $this->family->sources($request->user(), $record, $active)->select(['id', 'data_sumber'])->lazyById());
        $history = $this->family->history($request->user(), $record, $active)
            ->orderByDesc('berlaku_pada')->orderByDesc('id')->paginate(25, pageName: 'audit_page')->withQueryString();

        $navigation = app(NavigasiAnggaran::class);
        $pageNavigation = $navigation->forPage($navigation->forBid($request->user(), $record), route('mystep.show', $record->id));

        return response()->view('abm.estimates.mystep-family', [
            ...$pageNavigation,
            'bid' => $record, 'summary' => $summary, 'history' => $history, 'canOpen' => $active->isNotEmpty(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function editor(Request $request, int $bid, EditorAnggaran $editor)
    {
        [$record, $options, $active, $definition] = $this->context($request, $bid);
        abort_if($active->isEmpty(), 409);
        $capturedContext=app(\App\Services\DrafSimpanSelamat::class)->context($record,$active);
        $request->validate(['page' => 'nullable|integer|min:1']);
        $query = $this->family->sources($request->user(), $record, $active)->orderBy('id');
        $sources = (clone $query)->with('tempatBertugas:id,nama')->paginate(25)->withQueryString();
        $references = $definition->references();
        $access = $active->map(fn ($estimate) => $editor->access($request->user(), $record, $estimate));
        $editable = $access->filter(fn ($rules) => $rules['editable']);
        $byEstimate = $active->mapWithKeys(fn ($estimate, $category) => [$estimate->id => $access[$category]]);
        $places = $editable->flatMap(fn ($rules) => $rules['places'])->unique('id')->values();
        $records = $sources->map(function ($source) use ($definition, $byEstimate) {
            $valid = $definition->readable($source->data_sumber);
            $rules = $byEstimate[$source->anggaran_id];
            $canEdit = $valid && $rules['editable'] && $rules['places']->contains('id', $source->tempat_bertugas_id);
            return [
                'butiran_id' => $source->id, 'semakan_butiran' => $source->semakan,
                'tempat_bertugas_id' => $source->tempat_bertugas_id, 'tempat_bertugas' => $source->tempatBertugas->nama,
                ...($valid ? $definition->project($source->data_sumber) : []),
                'preview' => $valid ? $definition->preview($source->data_sumber) : null,
                'editable' => $canEdit, 'selectable' => $canEdit, 'compatible' => $valid,
                'readonly_fields' => ['kategori1'],
                'legacy_mystep_months' => ($source->data_sumber->definition ?? null) === DefinisiMystep::LEGACY_VERSION,
            ];
        })->values();
        $columns = array_map(function ($column) use ($editable) {
            if ($column['key'] === 'kategori1') {
                $column['values'] = $editable->keys()->all();
                $column['strictValues'] = true;
            }
            return $column;
        }, $definition->displayColumns());
        $first = $active->first();

        return response()->view('abm.estimates.editor', [
            'draftContext' => $editable->isNotEmpty() ? app(\App\Services\DrafSimpanSelamat::class)->issue($record,$active, [], null, $records, $capturedContext) : null,
            'bid' => $record, 'estimate' => $first, 'os' => $options->first()['os'],
            'mystepFamily' => true, 'program' => null, 'photocopier' => false, 'dependentMeter' => false,
            'columns' => $columns, 'references' => $references, 'referenceSelector' => $definition->selector(),
            'referenceChildSelector' => $definition->childSelector(), 'inputLabels' => [],
            'records' => $records, 'sources' => $sources, 'editable' => $editable->isNotEmpty(), 'places' => $places,
            'needsReason' => $editable->contains(fn ($rules) => $rules['needsReason']),
            'completeness' => app(KelengkapanAnggaran::class)->ringkasan(
                $definition, $query->cursor(), $references, $sources->pluck('id')->all()),
            'inputHelp' => $definition->inputHelp().' Kategori menentukan kod bagi baris baharu. Rekod tersimpan kekal pada kod asal.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $bid)
    {
        [$record] = $this->context($request, $bid);
        try {
            $this->family->save($record, Arr::except($request->all(), ['_token', '_method']));
        } catch (\App\Services\DrafKonflik $exception) {
            return response()->json(['message'=>$exception->getMessage(), 'conflicts'=>$exception->conflicts],409);
        } catch (\Illuminate\Database\QueryException $exception) {
            \Illuminate\Support\Facades\Log::notice('abm.mystep.save_failed', ['exception_type' => get_class($exception)]);
            return response()->json(['message' => 'Draf tidak disimpan. Perubahan anda dikekalkan; cuba lagi.'], 503);
        }
        session()->flash('status', 'Draf Butiran Anggaran disimpan.');

        return response()->json(['url' => route('mystep.editor', $bid)]);
    }
}
