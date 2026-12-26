@extends('abm.layout')
@section('title', ($row ? 'Pinda' : 'Tambah').' Rujukan OS')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>{{ $row ? 'Pinda' : 'Tambah' }} Rujukan</h1>
        <p class="intro">{{ app(\App\Services\RujukanPilihanOs::class)->groupInfo($group)[0] }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('os-options.index',[$os,'kumpulan'=>$group]) }}" title="Kembali ke Rujukan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Rujukan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">{{ $row ? 'Pinda nama paparan sahaja. Nilai kanonik kekal untuk pengiraan dan rekod sedia ada.' : 'Gunakan rujukan yang diluluskan. Pilihan baharu mengikut kaedah pengiraan sedia ada; kadar tidak ditetapkan di sini.' }}</p>
<form class="form-section reference-edit-form" data-track-unsaved method="post" action="{{ $row ? route('os-options.update',[$os,$group,$key]) : route('os-options.store',[$os,$group]) }}">@csrf
@if($row) @method('PUT') <input type="hidden" name="semakan" value="{{ $revision }}"><dl class="reference-locked"><dt>Nama Asal</dt><dd>{{ $row->kanonik }}</dd></dl>@endif
<div class="form-grid reference-edit-grid"><div><label for="nama">Nama Rujukan</label><input id="nama" name="nama" required maxlength="255" value="{{ old('nama',$row?->nama) }}">@error('nama')<p class="field-error">{{ $message }}</p>@enderror</div>
@if(!$row)<div><label for="rujukan_kelulusan">Rujukan Kelulusan</label><textarea id="rujukan_kelulusan" name="rujukan_kelulusan" required maxlength="1000" rows="2">{{ old('rujukan_kelulusan') }}</textarea>@error('rujukan_kelulusan')<p class="field-error">{{ $message }}</p>@enderror</div>@endif
<div class="reference-edit-reason"><label for="reason">Alasan</label><textarea id="reason" name="alasan" required maxlength="1000" rows="3">{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error">{{ $message }}</p>@enderror</div></div>
<div class="form-actions"><button class="button primary" type="submit"><x-abm-action-label icon="save" :compact="true">{{ $row ? 'Simpan Pindaan' : 'Simpan Rujukan' }}</x-abm-action-label></button><a class="button return-action cancel-action" href="{{ route('os-options.index',[$os,'kumpulan'=>$group]) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div></form>
@endsection
