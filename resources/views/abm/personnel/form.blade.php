@extends('abm.layout')
@section('title', ($row ? 'Pinda' : 'Tambah').' Jawatan dan Gred')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>{{ $row ? 'Pinda' : 'Tambah' }} Jawatan dan Gred</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('personnel.index') }}" title="Kembali ke Jawatan dan Gred"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Jawatan dan Gred</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">{{ $row ? 'Nama paparan Jawatan dikongsi bagi semua grednya. Kod asal dan kadar rujukan tidak berubah melalui borang ini.' : 'Masukkan maklumat daripada rujukan rasmi. Tambahan gred yang mengubah asas kekosongan atau pemetaan rasmi memerlukan semakan dasar.' }}</p>
<form class="form-section reference-edit-form" data-track-unsaved method="post" action="{{ $row ? route('personnel.update', $row->id) : route('personnel.store') }}">
@csrf
@if($row)@method('PUT')<input type="hidden" name="semakan" value="{{ $revision }}">@endif
<div class="form-grid reference-edit-grid">
@if($row)
<div><dl class="reference-locked"><dt>Jawatan Asal</dt><dd>{{ $row->jawatan }}</dd></dl></div>
<div><dl class="reference-locked"><dt>Gred Asal</dt><dd>{{ $row->gred }}</dd></dl></div>
@foreach(['nama_jawatan'=>'Nama Jawatan', 'nama_gred'=>'Nama Gred'] as $field=>$label)
<div><label for="{{ $field }}">{{ $label }}</label><input name="{{ $field }}" id="{{ $field }}" value="{{ old($field, $row->{$field}) }}" required maxlength="{{ $field==='nama_gred' ? 60 : 200 }}">@error($field)<p class="field-error">{{ $message }}</p>@enderror</div>
@endforeach
@else
<div><label for="jawatan">Jawatan</label><input id="jawatan" name="jawatan" required maxlength="200" value="{{ old('jawatan') }}">@error('jawatan')<p class="field-error">{{ $message }}</p>@enderror</div>
<div><label for="gred">Gred SSPA</label><select name="gred" id="gred" required><option value="">Pilih Gred</option>@foreach($grades as $grade)<option @selected(old('gred') === $grade)>{{ $grade }}</option>@endforeach</select>@error('gred')<p class="field-error">{{ $message }}</p>@enderror</div>
<div><label for="klasifikasi">Klasifikasi Perkhidmatan</label><input name="klasifikasi" id="klasifikasi" value="{{ old('klasifikasi') }}" required maxlength="100">@error('klasifikasi')<p class="field-error">{{ $message }}</p>@enderror</div>
@foreach(['gaji_minimum'=>'Gaji Minimum (RM)', 'gaji_maksimum'=>'Gaji Maksimum (RM)', 'gaji_median'=>'Gaji Median (RM)', 'kgt'=>'KGT Tetap (RM)'] as $field=>$label)
<div><label for="{{ $field }}">{{ $label }}</label><input type="number" min="0.01" max="9999999999.99" step="0.01" inputmode="decimal" name="{{ $field }}" id="{{ $field }}" value="{{ old($field) }}" required>@error($field)<p class="field-error">{{ $message }}</p>@enderror</div>
@endforeach
<div><label for="rujukan_kelulusan">Rujukan Kelulusan</label><textarea name="rujukan_kelulusan" id="rujukan_kelulusan" required maxlength="1000" rows="2">{{ old('rujukan_kelulusan') }}</textarea>@error('rujukan_kelulusan')<p class="field-error">{{ $message }}</p>@enderror</div>
@endif
<div class="reference-edit-reason"><label for="reason">Alasan {{ $row ? 'pindaan' : 'penambahan' }}</label><textarea id="reason" name="alasan" required maxlength="1000" rows="3">{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error">{{ $message }}</p>@enderror</div>
</div>
<div class="form-actions"><button class="button primary" type="submit"><x-abm-action-label icon="save" :compact="true">{{ $row ? 'Simpan Pindaan' : 'Simpan Rujukan' }}</x-abm-action-label></button><a class="button return-action cancel-action" href="{{ route('personnel.index') }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div>
</form>
@endsection
