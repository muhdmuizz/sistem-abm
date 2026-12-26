@extends('abm.layout')
@section('title','Pinda Struktur Rujukan')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>Pinda Struktur Rujukan</h1>
        <p class="intro">{{ $kind==='pemetaan' ? $record->aktivitiKewangan->nama.' / OS'.$record->rujukanOs->kod_objek : $record->nama }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ $kind==='pemetaan'?route('structure.index'):route('references',$kind) }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">Pindaan hanya untuk Kitaran aktif dan akan datang. Rekod penghantaran asal dan Kitaran yang telah ditutup dikekalkan. Pindaan berskop atau kewangan yang tidak dapat diselaraskan akan disekat.</p>
<form class="form-section reference-edit-form" method="post" data-track-unsaved action="{{ route('structure.preview',[$kind,$id]) }}">@csrf
<div class="form-grid reference-edit-grid">
@if($kind==='ptj')
<div><label for="kod_ptj">Kod PTJ</label><input name="kod_ptj" id="kod_ptj" required maxlength="8" value="{{ old('kod_ptj',$before['kod_ptj']) }}">@error('kod_ptj')<p class="field-error">{{ $message }}</p>@enderror</div>
<div><label for="kategori">Kategori</label><select id="kategori" name="kategori" required>@foreach(\App\Services\UrusRujukanOrganisasi::KATEGORI as $category)<option @selected(old('kategori',$record->kategori)===$category)>{{ $category }}</option>@endforeach</select></div>
<div><label for="daerah">Daerah</label><select id="daerah" name="daerah" required>@foreach($districts as $key=>$name)<option value="{{ $key }}" @selected(old('daerah',$before['daerah'])===$key)>{{ $name }}</option>@endforeach</select>@error('daerah')<p class="field-error">{{ $message }}</p>@enderror</div>
@elseif($kind==='pemetaan')
<div><dl class="reference-locked"><dt>Kod asal (kanonik)</dt><dd>{{ $record->kodAktiviti?->kod_aktiviti ?? '—' }}</dd><dt>Objek</dt><dd>{{ $record->rujukanOs->kod_objek }} — {{ $record->rujukanOs->butiran_perbelanjaan }}</dd></dl></div>
<div><label for="kod_aktiviti">Kod Aktiviti Berkuat Kuasa</label><input name="kod_aktiviti" id="kod_aktiviti" inputmode="numeric" maxlength="6" value="{{ old('kod_aktiviti',$before['kod_aktiviti']) }}" required>@error('kod_aktiviti')<p class="field-error">{{ $message }}</p>@enderror</div>
@else
<div><label for="jenis">Jenis Tempat Bertugas</label><select id="jenis" name="jenis" required>@foreach(\App\Services\UrusRujukanOrganisasi::JENIS as $key=>$name)<option value="{{ $key }}" @selected(old('jenis',$record->jenis)===$key)>{{ $name }}</option>@endforeach</select></div>
<div><label for="ptj">PTJ</label><select id="ptj" name="ptj_id" required>@foreach($ptjs as $ptj)<option value="{{ $ptj->id }}" @selected((int)old('ptj_id',$record->ptj_id)===$ptj->id)>{{ $ptj->nama }}</option>@endforeach</select></div>
@endif
<div class="reference-edit-reason"><label for="reason">Alasan pindaan dan rujukan kelulusan</label><textarea id="reason" name="alasan" required maxlength="1000" rows="3">{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error">{{ $message }}</p>@enderror</div></div>
<div class="form-actions"><button class="button primary" type="submit" title="Semak Impak"><x-abm-action-label icon="impact" :compact="true">Semak Impak</x-abm-action-label></button><a class="button return-action cancel-action" href="{{ $kind==='pemetaan'?route('structure.index'):route('references',$kind) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div></form>
@endsection
