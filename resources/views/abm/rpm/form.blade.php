@extends('abm.layout')
@section('title',($row?'Pinda':'Tambah').' '.$title)
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>{{ $row?'Pinda':'Tambah' }} {{ $title }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('rpm.index',['jenis'=>$level]) }}" title="Kembali ke RPM"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke RPM</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">{{ $row?'Nama paparan sahaja boleh dipinda; identiti, induk dan tajuk asal dikekalkan.':'Gunakan nombor, tajuk dan induk daripada rujukan yang diluluskan.' }}</p>
<form class="form-section reference-edit-form" data-track-unsaved method="post" action="{{ $row?route('rpm.update',[$level,$row->id]):route('rpm.store',$level) }}">@csrf
@if($row)@method('PUT')<input type="hidden" name="semakan" value="{{ $revision }}"><dl class="reference-locked"><dt>Rujukan asal</dt><dd>{{ $row->nombor }} — {{ $row->tajuk }}</dd></dl>@endif
<div class="form-grid reference-edit-grid">
@if(!$row)<div><label for="nombor">Nombor</label><input type="number" id="nombor" name="nombor" required min="1" max="9999" value="{{ old('nombor') }}">@error('nombor')<p class="field-error">{{ $message }}</p>@enderror</div>@if($fk)<div><label for="induk">Rujukan Induk</label><select name="induk" id="induk" required><option value="">Pilih induk</option>@foreach($parents as $p)<option value="{{ $p->id }}" @selected((string)old('induk')===(string)$p->id)>{{ $p->nombor }} — {{ $p->nama_paparan ?? $p->tajuk }}</option>@endforeach</select>@error('induk')<p class="field-error">{{ $message }}</p>@enderror</div>@endif @endif
<div><label for="nama">Tajuk</label><textarea id="nama" name="nama" required maxlength="1000" rows="3">{{ old('nama',$row?->nama_paparan ?? $row?->tajuk) }}</textarea>@error('nama')<p class="field-error">{{ $message }}</p>@enderror</div>
@if(!$row)<div><label for="rujukan_kelulusan">Rujukan Kelulusan</label><textarea name="rujukan_kelulusan" id="rujukan_kelulusan" required maxlength="1000" rows="2">{{ old('rujukan_kelulusan') }}</textarea>@error('rujukan_kelulusan')<p class="field-error">{{ $message }}</p>@enderror</div>@endif
<div class="reference-edit-reason"><label for="reason">Alasan</label><textarea id="reason" name="alasan" required maxlength="1000" rows="3">{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error">{{ $message }}</p>@enderror</div></div><div class="form-actions"><button class="button primary" type="submit"><x-abm-icon name="save"/>{{ $row?'Simpan Pindaan':'Simpan Rujukan' }}</button><a class="button return-action cancel-action" href="{{ route('rpm.index',['jenis'=>$level]) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div></form>
@endsection
