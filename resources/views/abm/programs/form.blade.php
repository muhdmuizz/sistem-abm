@extends('abm.layout')
@section('title', ($program ? 'Program/ Aktiviti' : 'Tambah Program/ Aktiviti'))
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
<link rel="stylesheet" href="{{ asset('programs.css').'?v=194' }}">
<script src="{{ asset('programs.js').'?v=156' }}" defer></script>
@php
$scalar = fn($value) => is_scalar($value) ? (string)$value : '';
$entryJenis = !$program && in_array(request()->query('jenis'),\App\Services\DrafProgramAktiviti::JENIS,true) ? request()->query('jenis') : null;
$createContext = $origin + ($entryJenis !== null ? ['jenis'=>$entryJenis] : []) + (!$program && request()->boolean('pakej') ? ['pakej'=>1] : []);
$value = fn($field) => $scalar(old('maklumat.'.$field, in_array($field,['tarikh_mula','tarikh_tamat']) ? $program?->{$field}?->toDateString() : ($field==='jenis' ? ($program?->jenis ?? $entryJenis) : $program?->{$field})));
$workplace = $scalar(old('tempat_bertugas_id',$program?->tempat_bertugas_id ?? ($places->count()===1 ? $places->first()->id : null)));
$selectedComponents = old('maklumat.komponen',$program?->komponen->pluck('komponen')->all() ?? []);
$selectedComponents = is_array($selectedComponents) ? $selectedComponents : [];
@endphp
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Bida Peruntukan</p><h1>{{ $program ? 'Program/ Aktiviti' : 'Tambah Program/ Aktiviti' }}</h1><p class="intro">{{ $bid->aktivitiKewangan->nama }} · {{ $bid->ptj->nama }} · {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $origin ? route('estimates.editor',[$bid->id,$origin['asal_anggaran']]) : route('programs.index',$bid->id) }}"><x-abm-action-label icon="arrow-left" :compact="true">{{ $origin ? 'Kembali ke Anggaran' : 'Kembali ke Senarai' }}</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert" tabindex="-1" data-program-errors data-messages="{{ json_encode($errors->getMessages()) }}"><h2>Draf belum disimpan</h2><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><a href="{{ $program ? route('programs.edit',[$bid->id,$program->id] + $origin) : route('programs.create',[$bid->id] + $createContext) }}">Muat semula halaman</a><p>Salin perubahan anda sebelum memuat semula.</p></div>@endif
@if(!$editable)<p class="notice">Paparan sahaja. Penyediaan tidak tersedia untuk skop atau status semasa.</p>@else<p class="small">Teras Strategik, Strategi, Prakarsa dan Nama Program/ Aktiviti diperlukan untuk menyimpan draf. Maklumat lain boleh dilengkapkan kemudian.</p>@endif
<nav class="program-section-nav" aria-label="Bahagian Program/ Aktiviti"><a href="#program-objectives">A. Objektif</a><a href="#program-details">B. Maklumat</a><a href="#program-implementation">C. Pelaksanaan</a><a href="#program-headcounts">D. Bilangan</a><a href="#program-budget">E. Butiran Anggaran</a></nav>
<form method="post" action="{{ $program ? route('programs.update',[$bid->id,$program->id] + $origin) : route('programs.store',[$bid->id] + $origin) }}" class="program-form" data-program-form data-track-unsaved>
@csrf @if($program) @method('PUT') @endif
@if($editable)
<input type="hidden" name="draft_context" value="{{ $scalar(old('draft_context', $draftContext ?? '')) }}">
<input type="hidden" name="operation_id" value="{{ $scalar(old('operation_id', (string) \Illuminate\Support\Str::uuid())) }}">
@endif
<input type="hidden" name="semakan_bidaan" value="{{ $scalar(old('semakan_bidaan',$bid->semakan)) }}">
@if($program)<input type="hidden" name="semakan_program" value="{{ $scalar(old('semakan_program',$program->semakan)) }}">@endif
<fieldset @disabled(!$editable) class="program-fields">
<section class="program-section"><h2>Konteks</h2>@if($editable && $fixedWorkplace)<div class="program-choice"><dl class="abm-fixed-field"><dt>Tempat Bertugas</dt><dd>{{ $fixedWorkplace->nama }}</dd></dl><input type="hidden" name="tempat_bertugas_id" value="{{ $fixedWorkplace->id }}"></div>@elseif($editable)<div class="program-choice"><label for="program-place">Tempat Bertugas <span class="program-required" aria-hidden="true">*</span></label><div data-ptj-combobox="Tempat Bertugas"><select id="program-place" name="tempat_bertugas_id" required><option value="">Pilih Tempat Bertugas</option>@foreach($places as $place)<option value="{{ $place->id }}" @selected($workplace===(string)$place->id)>{{ $place->nama }}</option>@endforeach</select></div></div>@else<p>{{ $program?->tempatBertugas->nama }}</p>@endif</section>
<section class="program-section" id="program-objectives"><h2>A. Objektif</h2><div class="program-objectives">
<label for="program-teras">Teras Strategik <span class="small">(wajib) <span class="program-required" aria-hidden="true">*</span></span><select id="program-teras" aria-describedby="program-teras-description" name="maklumat[teras_strategik_id]" required><option value="">Pilih Teras Strategik</option>@foreach($objectives as $teras)<option value="{{ $teras->id }}" @selected($value('teras_strategik_id')===(string)$teras->id)>{{ $teras->nombor }} — {{ $teras->nama_paparan ?? $teras->tajuk }}</option>@endforeach</select><span class="small program-objective-description" id="program-teras-description" data-objective-description="program-teras"></span></label>
<label for="program-strategy">Strategi <span class="small">(wajib) <span class="program-required" aria-hidden="true">*</span></span><select id="program-strategy" aria-describedby="program-strategy-description" name="maklumat[strategi_id]" required><option value="">Pilih Strategi</option>@foreach($objectives as $teras)@foreach($teras->strategi as $strategy)<option data-parent="{{ $teras->id }}" value="{{ $strategy->id }}" @selected($value('strategi_id')===(string)$strategy->id)>{{ $strategy->nombor }} — {{ $strategy->nama_paparan ?? $strategy->tajuk }}</option>@endforeach @endforeach</select><span class="small program-objective-description" id="program-strategy-description" data-objective-description="program-strategy"></span></label>
<label for="program-initiative">Prakarsa <span class="small">(wajib) <span class="program-required" aria-hidden="true">*</span></span><select id="program-initiative" aria-describedby="program-initiative-description" name="maklumat[prakarsa_id]" required><option value="">Pilih Prakarsa</option>@foreach($objectives as $teras)@foreach($teras->strategi as $strategy)@foreach($strategy->prakarsa as $initiative)<option data-parent="{{ $strategy->id }}" value="{{ $initiative->id }}" @selected($value('prakarsa_id')===(string)$initiative->id)>{{ $initiative->nombor }} — {{ $initiative->nama_paparan ?? $initiative->tajuk }}</option>@endforeach @endforeach @endforeach</select><span class="small program-objective-description" id="program-initiative-description" data-objective-description="program-initiative"></span></label>
</div></section>
<section class="program-section" id="program-details"><h2>B. Maklumat Program/ Aktiviti</h2><label for="program-name">Nama Program/ Aktiviti <span class="small">(wajib) <span class="program-required" aria-hidden="true">*</span></span><input id="program-name" name="maklumat[nama]" required value="{{ $value('nama') }}"></label><div class="program-grid">
@foreach(['jenis'=>'Jenis Program/ Aktiviti','kategori'=>'Kategori Program/ Aktiviti'] as $field=>$label)<label for="program-{{ $field }}">{{ $label }}<select id="program-{{ $field }}" name="maklumat[{{ $field }}]"><option value="">Pilih {{ $label }}</option>@foreach($field==='jenis' ? \App\Services\DrafProgramAktiviti::JENIS : \App\Services\DrafProgramAktiviti::KATEGORI as $choice)<option @selected($value($field)===$choice)>{{ $choice }}</option>@endforeach</select></label>@endforeach
</div></section>
<section class="program-section" id="program-implementation"><h2>C. Pelaksanaan</h2><div class="program-grid">
@foreach(['peringkat'=>'Peringkat'] as $field=>$label)<label for="program-{{ $field }}">{{ $label }}<select id="program-{{ $field }}" name="maklumat[{{ $field }}]"><option value="">Pilih {{ $label }}</option>@foreach(\App\Services\DrafProgramAktiviti::PERINGKAT as $choice)<option @selected($value($field)===$choice)>{{ $choice }}</option>@endforeach</select></label>@endforeach
@foreach(['tarikh_mula'=>'Tarikh Mula','tarikh_tamat'=>'Tarikh Tamat'] as $field=>$label)<label for="program-{{ $field }}">{{ $label }}<input type="date" id="program-{{ $field }}" name="maklumat[{{ $field }}]" min="{{ $bid->kitaran->tahun }}-01-01" max="{{ $bid->kitaran->tahun }}-12-31" value="{{ $value($field) }}"></label>@endforeach
</div><p class="small">Tarikh Program/ Aktiviti mesti dalam tahun {{ $bid->kitaran->tahun }}.</p>
</section>
<section class="program-section" id="program-headcounts"><h2>D. Bilangan Jemputan/ Urus Setia dan Peserta</h2><p class="small">Jumlah dikira daripada baris. Setiap baris memerlukan klasifikasi dan bilangan bulat positif. Kedua-dua kumpulan perlu dilengkapkan sebelum maklumat program lengkap.</p>
@foreach(['jemputan'=>'Jemputan/ Urus Setia','peserta'=>'Peserta'] as $group=>$label)
@php
$rows = old('maklumat.'.$group,$program?->bilangan->where('kumpulan',$group)->sortBy('turutan')->map(fn($r)=>$r->only(['kategori','klasifikasi','catatan','bilangan']))->values()->all() ?? []);
$rows = is_array($rows) ? array_values($rows) : [];
@endphp
<div class="program-people" data-person-group="{{ $group }}"><div class="bid-section-heading"><h3>{{ $label }}</h3><p>Jumlah: <output data-person-total>{{ $program?->jumlah($group) ?? '0' }}</output></p></div><div data-person-rows>@foreach($rows as $index=>$row)@include('abm.programs.headcount-row')@endforeach</div><p class="small" data-no-person>Belum ada baris.</p>@if($editable)<button type="button" class="button info-action" data-add-person><x-abm-action-label icon="plus">Tambah {{ $label }}</x-abm-action-label></button>@endif<template>@include('abm.programs.headcount-row',['index'=>'NEWROW','row'=>[]])</template></div>
@endforeach
</section>
<section class="program-section" id="program-budget">
<h2>E. Butiran Anggaran</h2>
<p class="small">Simpan draf sebelum membuka Butiran Anggaran.
@if($osChoices->contains('kod_objek', '21000'))
    OS21000 Perjalanan Sara Hidup dipilih mengikut <a href="#program-jenis">Jenis Program/ Aktiviti</a>.
@endif
</p>
<input type="hidden" name="os_checklist" value="1">
@php
$savedOs = $program?->os_terpilih ?? [];
$packageOs = $osChoices->first(fn($os) => $os->kod_objek === '29000' && $os->butiran_perbelanjaan === \App\Services\PilihanOsProgram::PAKEJ);
$defaultOs = $savedOs;
if (!$program && request()->boolean('pakej') && $packageOs) { $defaultOs[] = $packageOs->id; }
if ($program?->kaedah === 'Pakej' && $packageOs && !in_array($packageOs->id,$defaultOs,true)) { $defaultOs[] = $packageOs->id; }
$services = old('os_checklist') ? old('perkhidmatan_terpilih',[]) : ($program?->perkhidmatan_terpilih ?? []);
$services = is_array($services) ? $services : [];
$checkedOs = array_filter(old('os_checklist') ? (array) old('os_terpilih', []) : $defaultOs, 'is_scalar');
@endphp
<div class="data-table program-os-list"><table><thead @class(['program-os-selectable' => $editable])><tr><th scope="col"><label class="program-os-master"><input type="checkbox" data-select-all="[data-program-os-select]:not([data-travel-kind])" aria-label="Pilih semua rekod pada jadual ini" disabled><span>Pilih semua OS</span></label></th><th>OS</th><th>Butiran Perbelanjaan</th><th>Status</th><th scope="col" class="grid-numeric">Anggaran (RM)</th><th>Tindakan</th></tr></thead><tbody>
@foreach($osChoices as $choice)
@php
$estimate = $estimates->get($choice->id);
$isPackage = $choice->kod_objek === '29000' && $choice->butiran_perbelanjaan === \App\Services\PilihanOsProgram::PAKEJ;
$isIktisas = $choice->kod_objek === '29000' && $choice->butiran_perbelanjaan === \App\Services\PilihanOsProgram::IKTISAS;
$isChecked = in_array((string)$choice->id, array_map('strval', $checkedOs), true);
@endphp
<tr class="program-os-row"><td class="program-os-selector"><label class="program-os-toggle"><input id="program-os-{{ $choice->id }}" type="checkbox" data-program-os-select @if(in_array($choice->id, $restrictedOs, true)) data-restricted-os @endif name="os_terpilih[]" value="{{ $choice->id }}" @if($choice->kod_objek === '21000') data-travel-kind="{{ str_replace(['Perjalanan Sara Hidup (',')'],'',$choice->butiran_perbelanjaan) }}" @endif @if($isPackage || $isIktisas) data-os-component="{{ $isPackage ? 'pakej' : 'iktisas' }}" @endif aria-label="OS{{ $choice->kod_objek }} {{ $choice->label() }}" @checked($isChecked)></label></td><td class="program-os-code">OS{{ $choice->kod_objek }}</td><td class="program-os-name"><label for="program-os-{{ $choice->id }}">{{ $choice->label() }}</label></td><td @class(['program-os-status', 'program-os-empty-cell' => !isset($summary['os'][$choice->id])])>@if(isset($summary['os'][$choice->id]))<strong>{{ $summary['os'][$choice->id]['status'] }}</strong>
@if($summary['os'][$choice->id]['incomplete'])<div class="small">{{ $summary['os'][$choice->id]['incomplete'] }} butiran perlu semakan</div>@endif
@if($summary['os'][$choice->id]['issue'])<div class="small">{{ $summary['os'][$choice->id]['issue'] }}</div>@endif
@else — @endif</td><td @class(['grid-numeric', 'program-os-amount', 'program-os-empty-cell' => !isset($summary['os'][$choice->id])])>@if(isset($summary['os'][$choice->id]))<x-abm-money :amount="$summary['os'][$choice->id]['total']" />@else — @endif</td><td @class(['program-os-action', 'program-os-empty-cell' => !$program || !in_array($choice->id, $savedOs, true)])>
@if($program && in_array($choice->id, $savedOs, true))
@if($estimate?->diaktifkan)<a class="button info-action" aria-label="Buka OS{{ $choice->kod_objek }} {{ $choice->label() }}" href="{{ route('estimates.editor', [$bid->id, $estimate->id, 'program' => $program->id] + $origin) }}"><x-abm-action-label icon="folder-open" :compact="true">Buka</x-abm-action-label></a>
@else<a class="button positive-action" href="{{ route('bids.show', $bid->id) }}" title="Aktifkan OS"><x-abm-action-label icon="power" :compact="true">Aktifkan OS</x-abm-action-label></a>@endif
@else — @endif
</td></tr>
@if($isPackage || $isIktisas)
<tr class="program-os-details" data-os-details="{{ $isPackage ? 'pakej' : 'iktisas' }}" @if(!$isChecked) hidden @endif><td></td><td colspan="5">
@if($isPackage)
<fieldset class="program-package" data-program-package @disabled(!$isChecked)><legend>Komponen Pakej</legend>
@foreach(\App\Services\DrafProgramAktiviti::KOMPONEN as $component)
@php($effectiveComponent = app(\App\Services\RujukanPilihanOs::class)->programOption('pakej','kategori1',[],$component))
@continue($effectiveComponent?->nyahaktif_pada !== null && !in_array($component,$selectedComponents,true))
<label><input type="checkbox" name="maklumat[komponen][]" value="{{ $component }}" @checked(in_array($component,$selectedComponents,true))> {{ $effectiveComponent?->nama ?? $component }}</label>@endforeach
</fieldset>
@else
<fieldset class="program-package" @disabled(!$isChecked)><legend>Perkhidmatan Iktisas</legend>
@php($umumLabels = collect(app(\App\Services\RujukanKadarUmum::class)->rows($bid->kitaran_id))->pluck('label', 'service'))
@foreach(\App\Services\PilihanOsProgram::availableServices($program?->perkhidmatan_terpilih ?? []) as $category => $options)
@php($effectiveCategory = app(\App\Services\RujukanPilihanOs::class)->programOption('umum','kategori1',[],$category))
@continue($effectiveCategory?->nyahaktif_pada !== null && !array_intersect($options,$services))
<div class="program-service-group"><strong>{{ $effectiveCategory?->nama ?? $category }}</strong><div>@foreach($options as $service)
@php($effectiveService = app(\App\Services\RujukanPilihanOs::class)->programOption('umum','kategori2',['kategori1'=>$category],$service))
@continue(($effectiveService?->nyahaktif_pada !== null || $effectiveCategory?->nyahaktif_pada !== null) && !in_array($service,$services,true))
@php($inviteeCategory = array_search($service, \App\Services\DrafProgramAktiviti::PROFESSIONAL_SERVICES, true))
<label><input type="checkbox" name="perkhidmatan_terpilih[]" value="{{ $service }}" @checked(in_array($service,$services,true))> {{ $effectiveService && $effectiveService->nama !== $service ? $effectiveService->nama : $umumLabels->get($service, $service) }}@if($inviteeCategory)<small class="small" data-service-headcount="{{ $inviteeCategory }}" hidden></small>@endif</label>
@endforeach</div></div>
@endforeach
</fieldset>
@endif
</td></tr>
@endif
@endforeach
</tbody><tfoot><tr class="program-os-total"><th colspan="3" scope="row">Jumlah</th><td><strong>{{ $summary['status'] }}</strong></td><td class="grid-numeric"><strong><x-abm-money :amount="$summary['total']" /></strong></td><td></td></tr></tfoot></table></div>
<p class="small">Jumlah butiran lengkap yang telah disimpan. Perubahan draf dikira selepas disimpan.</p>
@foreach(array_diff($savedOs, $osChoices->pluck('id')->all()) as $retained)
<input type="hidden" name="os_terpilih[]" value="{{ $retained }}">
@endforeach
<p class="small">Kaedah Pelaksanaan: <strong data-derived-mode>{{ $packageOs && in_array((string)$packageOs->id,array_map('strval',$checkedOs),true) ? 'Pakej' : 'Bukan Pakej' }}</strong></p>
@if($osChoices->isEmpty())<p class="small">Tiada OS tersedia dalam skop ini.</p>@endif
</section>
@if($editable)
    @if($needsReason)
        <x-abm-override-reason id="program-reason" />
    @elseif($restrictedOs)
        <div data-os-override>
            <x-abm-override-reason id="program-reason" :conditional="true">
                <p>Alasan diperlukan jika OS yang dipilih di luar kebenaran pusat.</p>
            </x-abm-override-reason>
        </div>
    @endif
    <div class="program-save program-save-dock"><button class="button primary" type="submit" title="Simpan Draf"><x-abm-action-label icon="save" :compact="true">Simpan Draf</x-abm-action-label></button><p class="small" role="status" data-program-save-status>{{ $errors->any() ? 'Perubahan belum disimpan.' : 'Tiada perubahan belum disimpan.' }}</p></div>@endif
</fieldset></form>
@endsection
