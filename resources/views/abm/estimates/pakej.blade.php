@extends('abm.layout')
@section('title','OS'.$os->kod_objek.' — '.$os->butiran_perbelanjaan)
@section('cycle-context','Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
<template id="pakej-action-icons"><x-abm-icon name="plus" data-action-icon="add"/><x-abm-icon name="copy-calendar" data-action-icon="copy-activity"/><x-abm-icon name="copy-component" data-action-icon="copy-component"/><x-abm-icon name="trash" data-action-icon="delete"/><x-abm-icon name="reset" data-action-icon="undo"/></template>
@php($origin = app(\App\Services\KonteksNavigasiProgram::class)->asal(request(), $bid))
<link rel="stylesheet" href="{{ asset('anggaran-grid.css').'?v=195' }}">
<link rel="stylesheet" href="{{ asset('pakej-grid.css') }}">
<script src="{{ asset('abm-money.js') }}" defer></script>
<script src="{{ asset('abm-draft.js').'?v=195' }}" defer></script>
<script src="{{ asset('pakej-grid.js').'?v=195' }}" defer></script>
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p><h1>OS{{ $os->kod_objek }} — {{ $os->label() }}</h1><p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $program ? route('programs.edit',[$bid->id,$program->id] + $origin) : route('estimates.show',[$bid->id,$estimate->id]) }}"><x-abm-action-label icon="arrow-left" :compact="true">{{ $program ? 'Kembali ke Program/ Aktiviti' : 'Kembali ke Anggaran' }}</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($program)<p class="notice">Program/ Aktiviti: {{ $program->nama ?? '—' }}</p>@endif
@if($program && $groupLabel === 'Pakej')
<p class="small">Kuantiti Makan Minum diisi daripada jumlah Peserta dan Jemputan/ Urus Setia dalam Program/ Aktiviti.</p>
@endif
@if($groupLabel === 'Umum' && !$program)
<nav class="grid-toolbar" aria-label="Paparan Anggaran Umum">
    <a class="button" href="{{ route('estimates.editor', [$bid->id, $estimate->id, 'bebas'=>1]) }}"><x-abm-action-label icon="file">Butiran Bebas</x-abm-action-label></a>
    @include('abm.estimates.programme-link', ['inline' => true])
</nav>
@else
    @include('abm.estimates.programme-link')
@endif
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
<section class="notice" aria-label="Ringkasan butiran tersimpan"><p><strong>{{ $completeness['status'] }}</strong> · Jumlah butiran lengkap <x-abm-money :amount="$completeness['total']" /></p>
@if($completeness['incomplete'])<p>{{ $completeness['incomplete'] }} butiran memerlukan semakan.</p><ul>@foreach($completeness['issues'] as $id=>$issue)<li>Butiran #{{ $id }} · {{ $issue }}</li>@endforeach</ul>@endif
</section>
@if(!$editable)<p class="notice">Paparan sahaja. Penyediaan tertakluk pada peranan, kebenaran OS, status Bidaan dan Fasa semasa.</p>@endif
<form data-pakej-grid data-track-unsaved method="post" action="{{ route('estimates.editor-save',[$bid->id,$estimate->id] + ($program ? ['program'=>$program->id] + $origin : [])) }}"
 data-columns="{{ json_encode($columns) }}" data-reference-selector="{{ $referenceSelector }}" data-reference-child-selector="{{ $referenceChildSelector }}" data-group-label="{{ $groupLabel }}" data-total-label="{{ $groupLabel==='Umum' ? 'Jumlah Aktiviti' : 'Jumlah Pakej' }} — Pratonton" data-program-choices="{{ json_encode($programChoices ?? []) }}" data-program-id="{{ $program?->id }}" data-records="{{ json_encode($records) }}" data-places="{{ json_encode($places) }}" data-references="{{ json_encode($references) }}" data-year="{{ $bid->kitaran->tahun }}"
 data-editable="{{ $editable ? 'yes' : 'no' }}" data-draft-context="{{ $draftContext ?? '' }}" data-bid-revision="{{ $bid->semakan }}" data-estimate-revision="{{ $estimate->semakan }}">
@csrf
<div class="notice error" role="alert" tabindex="-1" data-pakej-error hidden></div>
@include('abm.estimates.draft-conflict')
@if($editable)
<div class="grid-toolbar">
    @if($groupLabel === 'Umum' && $program)
        <button type="button" class="button info-action" data-add-activity title="Tambah Aktiviti"><x-abm-action-label icon="plus" :compact="true">Tambah Aktiviti</x-abm-action-label></button>
    @else
        <a class="button" data-create-programme href="{{ route('programs.create', [$bid->id, 'asal_anggaran'=>$estimate->id] + ($groupLabel === 'Pakej' ? ['pakej'=>1] : [])) }}"><x-abm-action-label icon="plus">Tambah Program/ Aktiviti</x-abm-action-label></a>
    @endif
    <button type="button" class="button positive-action" data-undo-activity hidden><x-abm-action-label icon="x">Batal Padam</x-abm-action-label></button>
</div>
@endif
<div data-activities></div>
<p class="empty-state" data-pakej-empty>Tiada aktiviti {{ $groupLabel }}.@if($editable && !$program) Mulakan melalui Program/ Aktiviti.@endif</p>
<noscript><p class="notice error">Aktifkan JavaScript untuk menyediakan Pakej.</p></noscript>
@if($editable)
@if($needsReason)<x-abm-override-reason id="pakej-reason" />@endif
<div class="grid-save"><button type="submit" class="button primary" title="Simpan Draf"><x-abm-action-label icon="save" :compact="true">Simpan Draf</x-abm-action-label></button><span role="status" class="small" data-pakej-status>Tiada perubahan belum disimpan.</span></div>
@endif
</form>
<div class="pagination"><span>Halaman {{ $sources->currentPage() }} daripada {{ $sources->lastPage() }} · {{ $sources->total() }} aktiviti dalam skop anda</span><div>@if($sources->previousPageUrl())<a href="{{ $sources->previousPageUrl() }}">Sebelumnya</a>@endif @if($sources->nextPageUrl())<a href="{{ $sources->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
@include('abm.estimates.catatan', ['grouped' => true])
@endsection
