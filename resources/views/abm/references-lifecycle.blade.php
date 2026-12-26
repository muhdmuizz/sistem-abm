@extends('abm.layout')
@section('title', $label.' '.$title)
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>{{ $label }} {{ $title }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => $section] + $context) }}"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke {{ $title }}</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice {{ $action === 'padam' ? 'error' : '' }}">{{ $message }}</p>
<form class="form-section" method="post" action="{{ route('organisational-references.lifecycle-apply', ['section' => $section, 'record' => $model->id, 'action' => $action] + $context) }}">
    @csrf
    <input type="hidden" name="semakan" value="{{ $revision }}">
    <h2>{{ $model->nama }}</h2>
    <label for="reference-lifecycle-reason">Alasan tindakan</label>
    <textarea id="reference-lifecycle-reason" name="alasan" rows="3" maxlength="1000" required @error('alasan') aria-invalid="true" aria-describedby="reference-lifecycle-error" @enderror>{{ old('alasan') }}</textarea>
    @error('alasan')<p class="field-error" id="reference-lifecycle-error">{{ $message }}</p>@enderror
    <label class="check-label account-active"><input type="checkbox" name="disahkan" value="1" required> Saya mengesahkan tindakan ini.</label>
    @error('disahkan')<p class="field-error">{{ $message }}</p>@enderror
    @error('semakan')<p class="field-error">{{ $message }}</p>@enderror
    <div class="form-actions">
        <button @class(['button', 'danger' => $action === 'padam', 'caution' => $action === 'nyahaktifkan', 'positive-action' => $action === 'aktifkan-semula']) @if($action === 'padam') data-destructive-confirm @endif type="submit"><x-abm-icon :name="$icon"/>{{ $label }}</button>
        <a class="button return-action cancel-action" href="{{ route('references', ['section' => $section] + $context) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
    </div>
</form>
@endsection
