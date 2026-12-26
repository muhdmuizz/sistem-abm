@extends('abm.layout')
@section('title', 'Tambah Kitaran')
@section('cycle-context', 'Pentadbiran Kitaran ABM')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Kitaran ABM</p><h1>Tambah Kitaran</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('cycles.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
<form method="post" action="{{ route('cycles.store') }}" class="form-section compact-form" data-track-unsaved>@csrf
<label for="cycle-year">Tahun Kitaran <span class="required">*</span></label><input id="cycle-year" name="tahun" type="number" min="1" max="9999" required value="{{ is_scalar(old('tahun')) ? old('tahun') : '' }}">
<div class="form-actions"><button class="button primary" type="submit" title="Simpan Kitaran"><x-abm-action-label icon="save" :compact="true">Simpan Kitaran</x-abm-action-label></button></div></form>
@endsection
