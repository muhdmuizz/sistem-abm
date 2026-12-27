@extends('abm.layout')
@section('title', 'Jana Laporan')
@section('cycle-context', $cycle ? 'Kitaran ABM '.$cycle->tahun : 'Kitaran belum ditetapkan')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Ruang Kerja</p>
        <h1>Jana Laporan</h1>
    </x-slot:heading>
</x-abm-page-header>
@include('abm.report-tabs',['activeReport'=>'excel'])
@if($errors->any())
    <div class="notice error export-width" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if(!$cycle)
    <p class="notice export-width" role="status">Tiada Kitaran ABM tersedia.</p>
@else
<form method="get" action="{{ route('exports.index') }}" class="analysis-filters export-width" data-export-context>
    <div class="analysis-controls export-context" aria-label="Konteks ekstrak">
        <label for="export-cycle">Kitaran ABM<select id="export-cycle" name="kitaran_id">@foreach($cycles as $option)<option value="{{ $option->id }}" @selected($cycle->id===$option->id)>{{ $option->tahun }}</option>@endforeach</select></label>
        <label for="export-perspective">Paparan Amaun<select id="export-perspective" name="paparan"><option value="semasa" @selected($perspective==='semasa')>Anggaran Semasa</option><option value="muktamad" @selected($perspective==='muktamad')>Jumlah Muktamad</option></select></label>
        <button class="button" type="submit" data-export-context-submit><x-abm-action-label icon="filter">Papar</x-abm-action-label></button>
    </div>
</form>
@if(!$candidates)
    <p class="notice export-width" role="status">Tiada Bidaan tersedia dalam paparan dan skop akses ini.</p>
@else
<section class="home-panel export-width export-panel" aria-labelledby="export-heading">
    <div class="abm-section-heading"><h2 id="export-heading">Skop Ekstrak</h2></div>
    <form method="post" action="{{ route('exports.download') }}" class="export-form" data-export-form>
        @csrf
        <input type="hidden" name="kitaran_id" value="{{ $cycle->id }}">
        <input type="hidden" name="paparan" value="{{ $perspective }}">
        @php
            $allowedScopes=$canExportAll?['keseluruhan','bidaan','os','program']:['bidaan','os','program'];
            $selectedScope=in_array(old('skop'),$allowedScopes,true)?old('skop'):$allowedScopes[0];
        @endphp
        <fieldset class="export-scope-options">
            <legend class="sr-only">Pilih skop ekstrak</legend>
            @if($canExportAll)
                <label><input type="radio" name="skop" value="keseluruhan" @checked($selectedScope==='keseluruhan')> Keseluruhan Data</label>
            @endif
            <label><input type="radio" name="skop" value="bidaan" @checked($selectedScope==='bidaan')> Bidaan Lengkap</label>
            <label><input type="radio" name="skop" value="os" @checked($selectedScope==='os')> OS Terpilih</label>
            <label><input type="radio" name="skop" value="program" @checked($selectedScope==='program')> Program/Aktiviti sahaja</label>
        </fieldset>
        @foreach(['bidaan'=>'Bidaan Lengkap','os'=>'OS Terpilih'] as $scopeKey=>$scopeLabel)
            <fieldset class="export-selection" data-export-selection="{{ $scopeKey }}">
                <legend class="sr-only">{{ $scopeLabel }}</legend>
                <details class="export-picker" data-export-picker @if($errors->has($scopeKey.'_ids')) open @endif>
                    <summary aria-describedby="export-{{ $scopeKey }}-error">
                        <span>{{ $scopeKey==='bidaan'?'Pilih Bidaan':'Pilih OS' }}</span>
                        <span class="export-count" data-export-count hidden aria-live="polite">0 dipilih</span>
                        <x-abm-icon name="chevron"/>
                    </summary>
                    <div class="export-picker-content">
                        <div class="export-search-row" data-export-enhancement hidden>
                            <label class="export-search-label" for="export-{{ $scopeKey }}-search"><span class="sr-only">Cari {{ $scopeKey==='bidaan'?'Bidaan':'OS' }}</span><input type="search" id="export-{{ $scopeKey }}-search" placeholder="Cari {{ $scopeKey==='bidaan'?'Bidaan':'OS' }}" autocomplete="off" data-export-search></label>
                            <button type="button" class="button subtle" data-export-clear><x-abm-action-label icon="reset">Kosongkan Pilihan</x-abm-action-label></button>
                        </div>
                        <div class="export-choice-list">
                            @if($scopeKey==='bidaan')
                                @foreach($candidates as $entry)
                                    <label><input type="checkbox" name="bidaan_ids[]" value="{{ $entry['bid']->id }}" @if(in_array($entry['bid']->id,$reasonBidIds)) data-export-reason-required @endif @checked(in_array((string)$entry['bid']->id,array_map('strval',(array)old('bidaan_ids',[])),true))>
                                        <span>{{ $entry['bid']->ptj->nama }} · {{ $entry['bid']->aktivitiKewangan->nama }} <small>{{ \App\Services\RuangBidaPeruntukan::STATUS[$entry['bid']->status->value] }} · {{ $entry['draft']?'Draf':'Versi '.$entry['submission']->versi }} @if($entry['place']!==null) · Tempat Bertugas anda @endif</small></span>
                                    </label>
                                @endforeach
                            @else
                                @foreach($objects as $object)
                                    <label><input type="checkbox" name="os_ids[]" value="{{ $object->id }}" @if(in_array($object->id,$reasonOsIds)) data-export-reason-required @endif @checked(in_array((string)$object->id,array_map('strval',(array)old('os_ids',[])),true))><span>{{ $object->kod_objek }} · {{ $object->label() }}</span></label>
                                @endforeach
                            @endif
                        </div>
                        <p class="small export-no-results" data-export-no-results role="status" hidden>Tiada padanan.</p>
                    </div>
                </details>
                <p class="field-error" id="export-{{ $scopeKey }}-error" data-export-selection-error @if(!$errors->has($scopeKey.'_ids')) hidden @endif>{{ $errors->first($scopeKey.'_ids') }}</p>
            </fieldset>
        @endforeach
        @if($adminCurrent)
            <div class="export-reason" data-export-reason @if($errors->has('alasan')) data-server-error @endif>
                <label for="export-reason">Alasan Akses Superadmin <span class="required" data-export-required hidden>*</span><span class="export-reason-condition" data-export-reason-condition> (wajib bagi draf Gaji &amp; Emolumen)</span></label>
                <textarea name="alasan" id="export-reason" rows="2" maxlength="1000" aria-describedby="export-reason-error" @if($errors->has('alasan')) aria-invalid="true" @endif>{{ old('alasan') }}</textarea>
                <p class="field-error" id="export-reason-error" @if(!$errors->has('alasan')) hidden @endif>{{ $errors->first('alasan') }}</p>
            </div>
        @endif
        <div class="form-actions export-actions">
            <button type="submit" class="button primary export-excel"><x-abm-action-label icon="excel-file">Ekstrak Excel</x-abm-action-label></button>
            <p class="export-status" role="status" aria-live="polite" data-export-status></p>
        </div>
        <p class="notice error export-error" role="alert" tabindex="-1" data-export-error hidden></p>
    </form>
</section>
@endif
@endif
@endsection
