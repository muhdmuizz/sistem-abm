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
<div><label for="kod_ptj">Kod PTJ <span class="required" aria-hidden="true">*</span></label><input name="kod_ptj" id="kod_ptj" required maxlength="8" value="{{ old('kod_ptj',$before['kod_ptj']) }}" @error('kod_ptj') aria-invalid="true" aria-describedby="kod_ptj-error" @enderror>@error('kod_ptj')<p class="field-error" id="kod_ptj-error">{{ $message }}</p>@enderror</div>
<div><label for="kategori">Kategori <span class="required" aria-hidden="true">*</span></label><select id="kategori" name="kategori" required @error('kategori') aria-invalid="true" aria-describedby="kategori-error" @enderror>@foreach(\App\Services\UrusRujukanOrganisasi::KATEGORI as $category)<option @selected(old('kategori',$record->kategori)===$category)>{{ $category }}</option>@endforeach</select>@error('kategori')<p class="field-error" id="kategori-error">{{ $message }}</p>@enderror</div>
<div><label for="daerah">Daerah <span class="required" aria-hidden="true">*</span></label><select id="daerah" name="daerah" required @error('daerah') aria-invalid="true" aria-describedby="daerah-error" @enderror>@foreach($districts as $key=>$name)<option value="{{ $key }}" @selected(old('daerah',$before['daerah'])===$key)>{{ $name }}</option>@endforeach</select>@error('daerah')<p class="field-error" id="daerah-error">{{ $message }}</p>@enderror</div>
@elseif($kind==='pemetaan')
<div><dl class="reference-locked"><dt>Kod asal (kanonik)</dt><dd>{{ $record->kodAktiviti?->kod_aktiviti ?? '—' }}</dd><dt>Objek</dt><dd>{{ $record->rujukanOs->kod_objek }} — {{ $record->rujukanOs->butiran_perbelanjaan }}</dd></dl></div>
<div><label for="kod_aktiviti">Kod Aktiviti Berkuat Kuasa <span class="required" aria-hidden="true">*</span></label><input name="kod_aktiviti" id="kod_aktiviti" inputmode="numeric" maxlength="6" value="{{ old('kod_aktiviti',$before['kod_aktiviti']) }}" required @error('kod_aktiviti') aria-invalid="true" aria-describedby="kod_aktiviti-error" @enderror>@error('kod_aktiviti')<p class="field-error" id="kod_aktiviti-error">{{ $message }}</p>@enderror</div>
@else
<div><label for="jenis">Jenis Tempat Bertugas <span class="required" aria-hidden="true">*</span></label><select id="jenis" name="jenis" required @error('jenis') aria-invalid="true" aria-describedby="jenis-error" @enderror>@foreach(\App\Services\UrusRujukanOrganisasi::JENIS as $key=>$name)<option value="{{ $key }}" @selected(old('jenis',$record->jenis)===$key)>{{ $name }}</option>@endforeach</select>@error('jenis')<p class="field-error" id="jenis-error">{{ $message }}</p>@enderror</div>
<div><label for="ptj">PTJ <span class="required" aria-hidden="true">*</span></label><select id="ptj" name="ptj_id" required @error('ptj_id') aria-invalid="true" aria-describedby="ptj-error" @enderror>@foreach($ptjs as $ptj)<option value="{{ $ptj->id }}" @selected((int)old('ptj_id',$record->ptj_id)===$ptj->id)>{{ $ptj->nama }}</option>@endforeach</select>@error('ptj_id')<p class="field-error" id="ptj-error">{{ $message }}</p>@enderror</div>
@endif
<div class="reference-edit-reason"><label for="reason">Alasan pindaan dan rujukan kelulusan <span class="required" aria-hidden="true">*</span></label><textarea id="reason" name="alasan" required maxlength="1000" rows="3" @error('alasan') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error" id="reason-error">{{ $message }}</p>@enderror</div></div>
<div class="form-actions"><button class="button primary" type="submit" title="Semak Impak"><x-abm-action-label icon="impact" :compact="true">Semak Impak</x-abm-action-label></button><a class="button return-action cancel-action" href="{{ $kind==='pemetaan'?route('structure.index'):route('references',$kind) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div></form>
@endsection
