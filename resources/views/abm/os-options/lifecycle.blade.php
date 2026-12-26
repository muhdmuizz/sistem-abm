@extends('abm.layout')
@section('title', $label.' Rujukan OS')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>{{ $label }} Rujukan</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('os-options.index',[$os,'kumpulan'=>$group]) }}" title="Kembali ke Rujukan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Rujukan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">{{ $message }}</p>
<form class="form-section" method="post" action="{{ route('os-options.apply',[$os,$group,$key,$action]) }}">@csrf
<input type="hidden" name="semakan" value="{{ $revision }}"><h2>{{ $row->nama }}</h2>
<label for="option-reason">Alasan tindakan</label><textarea id="option-reason" name="alasan" required maxlength="1000" rows="3">{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error">{{ $message }}</p>@enderror
<label class="check-label account-active"><input type="checkbox" name="disahkan" value="1" required> Saya mengesahkan tindakan ini.</label>@error('disahkan')<p class="field-error">{{ $message }}</p>@enderror
<div class="form-actions"><button @class(['button','caution'=>$action==='nyahaktifkan','positive-action'=>$action==='aktifkan-semula','danger'=>$action==='padam']) @if($action === 'padam') data-destructive-confirm @endif type="submit"><x-abm-icon :name="$icon"/>{{ $label }}</button><a class="button return-action cancel-action" href="{{ route('os-options.index',[$os,'kumpulan'=>$group]) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div></form>
@endsection
