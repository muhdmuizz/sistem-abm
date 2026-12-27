<?php

namespace App\Http\Controllers;

use App\Models\Bidaan;
use App\Services\KatalogDefinisiAnggaran;
use App\Services\EditorAnggaran;
use App\Services\DefinisiAlatPejabat;
use App\Services\DefinisiLebihMasa;
use App\Services\DefinisiUmum;
use App\Services\DefinisiUmumBerkumpulan;
use App\Services\KelengkapanAnggaran;
use App\Services\RuangAnggaran;
use App\Services\RuangBidaPeruntukan;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EditorAnggaranController extends Controller
{
    private function context(Request $request,int $bid,int $estimate): array
    {
        $record=Bidaan::with(['ptj','aktivitiKewangan','kitaran'])->findOrFail($bid);
        $workspace=app(RuangBidaPeruntukan::class);
        abort_unless($workspace->canView($request->user(),$record->ptj_id,$record->aktiviti_kewangan_id),403);
        $entry=$record->anggaran()->whereKey($estimate)->firstOrFail();
        $os=$workspace->catalogue($request->user(),$record)->firstWhere('id',$entry->rujukan_os_id);
        $definition=$os ? app(KatalogDefinisiAnggaran::class)->untuk($os,$record) : null;
        abort_unless($definition,404);
        abort_unless($entry->diaktifkan,409);
        return [$record,$entry,$os,$definition];
    }

    private function programme(Request $request, Bidaan $bid, $estimate, $os): ?\App\Models\ProgramAktiviti
    {
        if (! $request->query->has('program')) { return null; }
        $id = \Illuminate\Support\Facades\Validator::make($request->query(), ['program' => 'required|integer|min:1'])->validate()['program'];
        $program = app(\App\Services\RuangProgramAktiviti::class)->query($request->user(), $bid)->whereKey($id)->firstOrFail();
        abort_unless(\App\Services\PilihanOsProgram::supports($os) && in_array($estimate->rujukan_os_id, $program->os_terpilih ?? [], true), 404);
        return $program;
    }

    public function show(Request $request,int $bid,int $estimate,EditorAnggaran $editor,RuangAnggaran $scope)
    {
        [$record,$entry,$os,$definition]=$this->context($request,$bid,$estimate);
        if (app(\App\Services\PakaianSeragamJik::class)->applies($record, $os)) {
            return redirect()->route('estimates.show', [$record->id, $entry->id]);
        }
        $program = $this->programme($request,$record,$entry,$os);
        $capturedContext=app(\App\Services\DrafSimpanSelamat::class)->context($record,[$entry]);
        $request->validate(['page'=>'nullable|integer|min:1']);
        $query = $scope->sources($request->user(), $record, $entry)->addSelect(['semakan', 'data_sumber','program_aktiviti_id','program_slot','program_grade'])->orderBy('id');
        if ($program) { $query->where('program_aktiviti_id', $program->id); }
        if ($definition instanceof \App\Services\DefinisiPerjalanan) {
            return $this->travel($request, $record, $entry, $os, $definition, $program, $query, $editor);
        }
        $umum = $definition instanceof DefinisiUmumBerkumpulan;
        $standalone = $umum && !$program && $request->boolean('bebas');
        if ($umum && !$program) {
            $ordinary = (clone $query)->reorder()->select('id')->whereNull('program_aktiviti_id')
                ->where('data_sumber->definition', DefinisiUmum::VERSION)
                ->where(fn ($rows) => $rows->whereIn('data_sumber->kategori2', DefinisiUmum::STANDALONE_SERVICES)->orWhereNull('data_sumber->kategori2'));
            $standalone ? $query->whereIn('id', $ordinary) : $query->whereNotIn('id', $ordinary);
        }
        $sources = (clone $query)->paginate(25)->withQueryString();
        $references = $standalone ? $definition->standaloneReferences() : $definition->references();
        $completeness = app(KelengkapanAnggaran::class)->ringkasan(
            $definition,
            $query->without('tempatBertugas')->cursor(),
            $references,
            $sources->pluck('id')->all(),
        );
        $access=$editor->access($request->user(),$record,$entry);
        if ($program) { $access['places'] = $access['places']->where('id',$program->tempat_bertugas_id)->values(); $access['editable'] = $access['editable'] && $access['places']->isNotEmpty(); }
        $links=app(\App\Services\PautanFotostat::class);
        $photocopier=$links->rental($os);$meter=$links->meter($os);$pairVisible=true;$pairActive=true;
        if($photocopier||$meter){
            [$r,$m]=$links->pair($record);$allowed=app(RuangBidaPeruntukan::class)->catalogue($request->user(),$record)->pluck('id');
            $pairVisible=$allowed->contains($r->id)&&$allowed->contains($m->id);
            $pairActive=$record->anggaran()->whereIn('rujukan_os_id',[$r->id,$m->id])->where('diaktifkan',true)->count()===2;
            $access['editable']=$access['editable']&&$pairVisible&&$pairActive;
        }
        $programChoices = !$standalone && \App\Services\PilihanOsProgram::supports($os)
            ? app(\App\Services\RuangProgramAktiviti::class)->query($request->user(),$record)->whereJsonContains('os_terpilih',$os->id)->get(['id','semakan','nama','tempat_bertugas_id','tarikh_mula','tarikh_tamat'])->map(fn($p)=>['id'=>$p->id,'semakan'=>$p->semakan,'nama'=>$p->nama,'place'=>$p->tempat_bertugas_id,'tujuan'=>\App\Services\JanaButiranProgram::purpose($p,$definition),'tarikh_mula'=>$p->tarikh_mula?->toDateString(),'tarikh_tamat'=>$p->tarikh_tamat?->toDateString(),'meal_count'=>\App\Services\JanaButiranProgram::mealCount($p)])->values()
            : collect();
        $visible=$sources->map(function($source) use($definition,$access,$photocopier,$meter,$pairVisible,$record,$programChoices,$standalone) {
            $meta=[];
            if($pairVisible&&($photocopier||$meter)){
                $link=\Illuminate\Support\Facades\DB::table('pautan_fotostat')->where($photocopier?'sewaan_id':'meter_id',$source->id)->first();
                if($link&&$photocopier){$target=\App\Models\ButiranAnggaran::findOrFail($link->meter_id);
                    abort_unless($target->anggaran->bidaan_id===$record->id&&$target->tempat_bertugas_id===$source->tempat_bertugas_id,409);
                    $meta['linked_meter']=['id'=>$target->id,'revision'=>$target->semakan,'summary'=>'Bacaan Meter #'.$target->id.': Salinan '.($target->data_sumber->bil_unit??'—').', Kadar '.($target->data_sumber->kadar??'—').', Bulan '.($target->data_sumber->bil_bulan??'—')];
                }
                if($link&&$meter){$parent=\App\Models\ButiranAnggaran::findOrFail($link->sewaan_id);
                    abort_unless($parent->anggaran->bidaan_id===$record->id&&$parent->tempat_bertugas_id===$source->tempat_bertugas_id,409);
                    $meta=['readonly_fields'=>['tempat_bertugas_id',...\App\Services\PautanFotostat::SHARED],'selectable'=>false,'origin_label'=>'Sewaan #'.$parent->id,'origin_url'=>route('estimates.editor',[$record->id,$parent->anggaran_id])];
                }
            }
            if ($source->program_aktiviti_id) {
                $meta['program_choice']=$source->program_aktiviti_id;
                $meta['program_grade']=$source->program_grade;
                $meta['program_slot']=$source->program_slot;
                $meta['readonly_fields'] = $definition instanceof \App\Services\DefinisiSewaanUmum
                    ? ['tempat_bertugas_id', 'tujuan'] : ['tempat_bertugas_id', 'tujuan', 'tarikh_mula', 'tarikh_tamat'];

            }
            if ($definition instanceof DefinisiAlatPejabat) {
                $associated = $programChoices->firstWhere('id',$source->program_aktiviti_id);
                $meta['tujuan'] = $source->program_aktiviti_id ? ($associated['nama'] ?? 'Program #'.$source->program_aktiviti_id) : 'Operasi Pejabat';
            }
            if ($definition instanceof \App\Services\DefinisiMystep) {
                $meta['legacy_mystep_months'] = ($source->data_sumber->definition ?? null) === \App\Services\DefinisiMystep::LEGACY_VERSION;
            }
            $valid=$definition->readable($source->data_sumber);
            $historicLinkedRental = $definition instanceof \App\Services\DefinisiSewaanUmum
                && $source->program_aktiviti_id && ($source->data_sumber->kategori1 ?? null) === 'Berkontrak';
            return ['butiran_id'=>$source->id,'semakan_butiran'=>$source->semakan,
                'tempat_bertugas_id'=>$source->tempat_bertugas_id,'tempat_bertugas'=>$source->tempatBertugas->nama,
                ...($valid ? ($standalone ? $definition->projectStandalone($source->data_sumber) : $definition->project($source->data_sumber)) : []),
                'preview'=>$valid ? $definition->preview($source->data_sumber) : null,
                'editable'=>$valid && !$historicLinkedRental && $access['editable'] && $access['places']->contains('id',$source->tempat_bertugas_id),
                'historical_linked_rental'=>$historicLinkedRental,
                'compatible'=>$valid,...$meta];
        })->values();
        $columns = $definition->displayColumns();
        if ($definition instanceof \App\Services\DefinisiPerubatan) {
            $columns = array_values(array_filter($columns,
                static fn (array $column): bool => !in_array($column['key'], ['tarikh_mula', 'tarikh_tamat', 'tempoh'], true)));
        }
        if ($standalone) {
            foreach ($columns as &$column) {
                if (in_array($column['key'], ['tarikh_mula', 'tarikh_tamat', 'tempoh'], true)) {
                    $column['hidden'] = true;
                } elseif ($column['key'] === 'tujuan') {
                    $column['label'] = 'Tujuan/ Perincian';
                }
            }
            unset($column);
        }
        if ($definition instanceof DefinisiLebihMasa && ! $program && ! $visible->contains(fn ($row) => isset($row['program_choice']))) {
            $columns = array_values(array_filter($columns, fn ($column) =>
                ($column['activeWhenReference'] ?? null) !== 'programmeDates'));
        }
        $grouped = $definition instanceof \App\Services\DefinisiPakejBerkumpulan || ($umum && !$standalone);
        $proposalAvailable = !$program && app(\App\Services\UrusCadanganItem::class)->categories($definition) !== [];
        return view($grouped ? 'abm.estimates.pakej' : 'abm.estimates.editor',['draftContext'=>$access['editable'] ? app(\App\Services\DrafSimpanSelamat::class)->issue($record, [$entry], $programChoices, null, $visible, $capturedContext) : null, 'programChoices'=>$programChoices,'program'=>$program,'photocopier'=>$photocopier,'dependentMeter'=>$meter,'pairActive'=>$pairActive,'pairVisible'=>$pairVisible,'groupLabel'=>$umum ? 'Umum' : 'Pakej','standaloneUmum'=>$standalone,'bid'=>$record,'estimate'=>$entry,'os'=>$os,'sources'=>$sources,
            'canPropose'=>$proposalAvailable && $access['editable'], 'records'=>$visible,'references'=>$references,'completeness'=>$completeness,'columns'=>$columns,'referenceSelector'=>$definition->selector(),'referenceChildSelector'=>$definition->childSelector(),'inputHelp'=>$standalone ? 'Isi Tujuan/ Perincian. Bagi Bayaran Yuran, isi Nama, Jawatan dan Gred.' : $definition->inputHelp(),'inputLabels'=>array_column(array_filter($columns,fn($c)=>$c['type']!=='output' && !($c['hidden'] ?? false)),'label')] + $access);
    }

    public function cadangan(Request $request, int $bid, int $estimate, EditorAnggaran $editor, \App\Services\UrusCadanganItem $items)
    {
        [$record, $entry, $os, $definition] = $this->context($request, $bid, $estimate);
        $access = $editor->access($request->user(), $record, $entry);
        $tracking = $request->routeIs('estimates.item-proposals.mine');
        abort_unless($tracking || $access['editable'], 403);
        $categories = $items->categories($definition);
        abort_if($categories === [], 404);

        $context = ['bid' => $record, 'estimate' => $entry, 'os' => $os, 'canCreate' => $access['editable']];
        if ($tracking) {
            $proposals = \App\Models\CadanganItemAnggaran::with('penyemak')->where('anggaran_id', $entry->id)
                ->where('pemohon_id', $request->user()->id)->where('status', '<>', 'ditarik_balik')->latest('id')->paginate(15);

            return view('abm.estimates.cadangan-saya', $context + [
                'proposals' => $proposals,
                'inUse' => $items->usedInEstimates($proposals->items()),
            ]);
        }

        $examples = [];
        foreach ($categories as $category => $references) {
            // The catalogue also contains proposals. Guidance uses only the base references.
            $references = array_filter($references, fn ($key) => !str_starts_with((string) $key, 'cadangan:'), ARRAY_FILTER_USE_KEY);
            $examples[$category] = implode(', ', array_slice(array_keys($references), 0, 2));
        }

        return view('abm.estimates.cadangan', $context + [
            'examples' => $examples,
            'needsReason' => $access['needsReason'],
        ]);
    }

    public function simpanCadangan(Request $request, int $bid, int $estimate, \App\Services\UrusCadanganItem $items)
    {
        $this->context($request, $bid, $estimate);
        $items->create($bid, $estimate, $request->only(['kategori', 'nama', 'kadar', 'justifikasi', 'reason']));

        return redirect()->route('estimates.item-proposals', [$bid, $estimate])
            ->with('status', 'Cadangan dihantar. Item sementara boleh dipilih dalam draf.');
    }

    public function padamCadangan(Request $request, int $bid, int $estimate, int $proposal, \App\Services\UrusCadanganItem $items)
    {
        $this->context($request, $bid, $estimate);
        $failure = $items->withdraw($bid, $estimate, $proposal);

        return redirect()->route('estimates.item-proposals.mine', [$bid, $estimate])
            ->with($failure === null ? 'status' : 'proposal-error', $failure ?? 'Cadangan dipadam daripada senarai.');
    }

    public function kategoriProgram(Request $request, int $bid, int $estimate, \App\Services\KategoriPerjalananProgram $service)
    {
        [$record, $entry, $os] = $this->context($request, $bid, $estimate);
        $program = $this->programme($request, $record, $entry, $os);
        abort_unless($program, 404);
        abort_unless($request->input('tindakan') === 'simpan' || $request->input('tindakan') === 'padam', 422);
        $payload = $request->isJson() ? $request->json()->all() : $request->request->all();
        try {
            $service->apply($record, $entry->id, $program->id, \Illuminate\Support\Arr::except($payload, ['_token']));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            if ($request->expectsJson() || !$request->filled('draft_context') || $exception->getStatusCode() !== 409) throw $exception;
            return back()->withInput()->withErrors(['conflict' => $exception instanceof \App\Services\DrafKonflik
                ? $exception->getMessage() : 'Tuntutan telah berubah. Perubahan anda belum disimpan.']);
        }
        $origin = app(\App\Services\KonteksNavigasiProgram::class)->asal($request, $record);

        return redirect()->route('estimates.editor', [$bid, $estimate, 'program' => $program->id] + $origin)
            ->with('status', $request->input('tindakan') === 'padam' ? 'Tuntutan dipadam.' : 'Draf tuntutan disimpan.');
    }

    private function travel(
        Request $request, Bidaan $bid, \App\Models\Anggaran $estimate, \App\Models\RujukanOs $os,
        \App\Services\DefinisiPerjalanan $definition, ?\App\Models\ProgramAktiviti $program,
        \Illuminate\Database\Eloquent\Builder $query, EditorAnggaran $editor,
    ) {
        $request->validate(['pinda' => 'nullable|integer|min:1', 'salin' => 'nullable|integer|min:1']);
        $access = $editor->access($request->user(), $bid, $estimate);
        $canEdit = $program && $access['editable'] && $access['places']->contains('id', $program->tempat_bertugas_id);
        $draftTicket = $canEdit ? app(\App\Services\DrafSimpanSelamat::class)->issue($bid, [$estimate], [], $program) : null;
        $legacy = $program && app(\App\Services\KategoriPerjalananProgram::class)->hasLegacy($estimate, $program);
        $claims = app(\App\Services\TuntutanPerjalananBerkumpulan::class);
        $groups = $program ? $claims->groups($program) : collect();
        $choices = $claims->choices($definition);
        $editing = $request->filled('pinda');
        $record = null;
        if ($editing || $request->filled('salin')) {
            abort_unless($canEdit && !$legacy, 403);
            $record = (clone $query)->where('data_sumber->definition', $claims::VERSION)
                ->whereKey($request->integer($editing ? 'pinda' : 'salin'))->firstOrFail();
        }
        $choices = app(\App\Services\RujukanPilihanOs::class)->travelChoices($choices, $editing ? $record?->data_sumber : null);
        // Use the same identity as the transactional duplicate guard, across every page.
        $available = $editableChoices = [];
        if ($canEdit && !$legacy) {
            $slots = (clone $query)->reorder()->pluck('id', 'program_slot');
            foreach ($groups as $key => $group) {
                $available[$key] = $editableChoices[$key] = [];
                foreach (array_keys($choices) as $claim) {
                    $slot = $claims->slot((object) ['group' => $key, 'claim' => $claim]);
                    $owner = $slots->get($slot);
                    if ($owner === null && ($choices[$claim]['active'] ?? true) && $choices[$claim]['locations'] !== []) {
                        $available[$key][] = $claim;
                    }
                    if (($owner === null && ($choices[$claim]['active'] ?? true) && $choices[$claim]['locations'] !== []) || ($editing && $owner === $record->id)) {
                        $editableChoices[$key][] = $claim;
                    }
                }
            }
        }

        $rates = [];
        foreach ($groups->pluck('grade')->unique() as $grade) {
            foreach ($choices as $key => $choice) {
                foreach ($choice['locations'] as $location) {
                    $rates[$grade][$key][$location] = $claims->rate((object) [
                        'grade' => $grade, 'claim' => $key, 'lokasi' => $location,
                    ], $definition);
                }
            }
        }

        $sources = (clone $query)->paginate(25)->withQueryString();
        $summary = app(KelengkapanAnggaran::class)->ringkasan(
            $definition, $query->without('tempatBertugas')->cursor(), [], $sources->pluck('id')->all(),
        );

        return view('abm.estimates.perjalanan', [
            'draftTicket' => $draftTicket, 'bid' => $bid, 'estimate' => $estimate, 'os' => $os, 'program' => $program,
            'programmeChoices' => app(\App\Services\RuangProgramAktiviti::class)->query($request->user(), $bid)
                ->whereJsonContains('os_terpilih', $os->id)->orderBy('nama')->get(),
            'sources' => $sources, 'summary' => $summary, 'definition' => $definition,
            'groups' => $groups, 'choices' => $choices, 'rates' => $rates, 'claims' => $claims,
            'available' => $available, 'editableChoices' => $editableChoices,
            'canEdit' => $canEdit && !$legacy, 'legacy' => $legacy, 'record' => $record,
            'editing' => $editing, 'needsReason' => $access['needsReason'],
        ]);
    }

    public function save(Request $request,int $bid,int $estimate,EditorAnggaran $editor)
    {
        [$record,$entry,$os,$definition] = $this->context($request,$bid,$estimate);
        $program = $this->programme($request,$record,$entry,$os);
        $standalone = !$program && $definition instanceof DefinisiUmumBerkumpulan && $request->boolean('bebas');
        $payload = $request->isJson() ? $request->json()->all() : $request->request->all();
        try { $editor->save($estimate,\Illuminate\Support\Arr::except($payload, ['_token','_method']),$program?->id); }
        catch (\App\Services\DrafKonflik $exception) {
            return response()->json(['message'=>$exception->getMessage(), 'conflicts'=>$exception->conflicts],409);
        }
        catch (ValidationException $exception) {
            $columns = array_column($definition->displayColumns(), null, 'key');
            $errors = $exception->errors();
            $failed = $exception->validator->failed();
            Log::notice('abm.grid.validation_failed', ['fields'=>array_keys($errors), 'rules'=>array_map('array_keys', $failed)]);
            foreach ($errors as $key => &$messages) {
                if (preg_match('/(?:^|\.)rekod\.(\d+)(?:\.komponen\.(\d+))?\.(\w+)$/D', $key, $match)) {
                    $column = $columns[$match[3]] ?? null;
                    $label = $column['label'] ?? 'butiran';
                    $row = (int) $match[1] + 1;
                    $component = $match[2] === '' ? '' : ', komponen Bil. '.((int) $match[2] + 1);
                    $location = " bagi rekod Bil. {$row}{$component}.";
                    $messages = array_map(function ($message) use ($failed, $key, $column, $label, $location, $component) {
                        if (!str_contains($message, $key)
                            && !str_contains($message, str_replace('_', ' ', $key))
                            && !str_starts_with($message, 'validation.')) {
                            // Preserve the specific domain reason while identifying a nested component in the summary.
                            return $component !== '' ? $label.$location.' '.$message : $message;
                        }
                        $action = isset($failed[$key]['Required'])
                            ? (($column['type'] ?? null) === 'select' ? 'Sila pilih ' : 'Sila isi ')
                            : 'Sila semak ';
                        return $action.$label.$location;
                    }, $messages);
                } elseif (isset($failed[$key])) {
                    $messages = ['Semak maklumat draf dan cuba simpan semula.'];
                }
            }
            unset($messages);
            return response()->json(['message'=>'Semak butiran yang ditandakan.', 'errors'=>$errors], 422);
        }
        catch(QueryException $exception) {
            Log::notice('abm.grid.save_failed',['exception_type'=>get_class($exception)]);
            return response()->json(['message'=>'Draf tidak disimpan. Perubahan anda dikekalkan; cuba lagi.'],503);
        }
        session()->flash('status','Draf Butiran Anggaran disimpan.');
        return response()->json(['url'=>route('estimates.editor',[$bid,$estimate] + ($program ? ['program'=>$program->id] + app(\App\Services\KonteksNavigasiProgram::class)->asal($request, $record) : ($standalone ? ['bebas'=>1] : [])))]);
    }
}
