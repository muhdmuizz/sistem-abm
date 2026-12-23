@extends('abm.layout')
@section('title', $label.' Jawatan dan Gred')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Pentadbiran/ Rujukan</p><h1>{{ $label }} Jawatan dan Gred</h1></div><a class="button subtle return-action" href="{{ route('personnel.index') }}" title="Kembali ke Jawatan dan Gred"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Jawatan dan Gred</x-abm-action-label></a></div>
<p class="notice">{{ $message }}</p>
<form class="form-section" method="post" action="{{ route('personnel.apply', [$row->id, $action]) }}">
@csrf
<input type="hidden" name="semakan" value="{{ $revision }}">
<h2>{{ $row->nama_jawatan }} / {{ $row->nama_gred }}</h2>
<label for="personnel-reason">Alasan tindakan</label><textarea id="personnel-reason" name="alasan" required maxlength="1000" rows="3">{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error">{{ $message }}</p>@enderror
<label class="check-label account-active"><input type="checkbox" name="disahkan" value="1" required> Saya mengesahkan tindakan ini.</label>
@error('disahkan')<p class="field-error">{{ $message }}</p>@enderror
<div class="form-actions"><button @class(['button', 'caution' => $action === 'nyahaktifkan', 'positive-action' => $action === 'aktifkan-semula']) type="submit"><x-abm-icon :name="$icon"/>{{ $label }}</button><a class="button return-action" href="{{ route('personnel.index') }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div>
</form>
@endsection
