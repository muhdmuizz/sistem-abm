@extends('abm.layout')
@section('title', 'Tambah '.$title)
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>Tambah {{ $title }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => $section] + $context) }}"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke {{ $title }}</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">Rekod ini tidak memberikan akses pengguna atau menambah pemetaan kewangan secara automatik.</p>
<form class="form-section reference-edit-form" method="post" data-track-unsaved action="{{ route('organisational-references.store', ['section' => $section] + $context) }}">
    @csrf
    <div class="form-grid reference-edit-grid">
        @foreach($labels as $field => $label)
            <div>
                <label for="org-{{ $field }}">{{ $label }}@if($field === 'singkatan') (pilihan)@else <span class="required" aria-hidden="true">*</span>@endif</label>
                @if(isset($options[$field]))
                    <select id="org-{{ $field }}" name="{{ $field }}" required @error($field) aria-invalid="true" aria-describedby="org-{{ $field }}-error" @enderror>
                        <option value="">Pilih {{ $label }}</option>
                        @foreach($options[$field] as $value => $text)
                            <option value="{{ $value }}" @selected((string) old($field) === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                @else
                    <input id="org-{{ $field }}" name="{{ $field }}" value="{{ old($field) }}"
                        maxlength="{{ match ($field) { 'singkatan' => 30, 'kod_ptj' => 8, default => 255 } }}"
                        @if($field !== 'singkatan') required @endif @error($field) aria-invalid="true" aria-describedby="org-{{ $field }}-error" @enderror>
                @endif
                @error($field)<p class="field-error" id="org-{{ $field }}-error">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div class="reference-edit-reason">
            <label for="org-reason">Alasan penambahan <span class="required" aria-hidden="true">*</span></label>
            <textarea id="org-reason" name="alasan" rows="3" maxlength="1000" required @error('alasan') aria-invalid="true" aria-describedby="org-reason-error" @enderror>{{ old('alasan') }}</textarea>
            @error('alasan')<p class="field-error" id="org-reason-error">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="form-actions">
        <a class="button return-action cancel-action" href="{{ route('references', ['section' => $section] + $context) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
        <button class="button primary" type="submit" title="Simpan Rujukan"><x-abm-action-label icon="save" :compact="true">Simpan Rujukan</x-abm-action-label></button>
    </div>
</form>
@endsection
