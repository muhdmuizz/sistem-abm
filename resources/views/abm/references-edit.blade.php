@extends('abm.layout')
@section('title', 'Pinda '.$title)
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>Pinda {{ $title }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => $section] + $context) }}"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke {{ $title }}</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">Medan identiti dan skop hanya boleh dipinda sebelum rekod digunakan. Pemetaan kewangan dan akses sedia ada tidak diubah melalui borang ini.</p>
<form class="form-section reference-edit-form" method="post" data-track-unsaved action="{{ route('organisational-references.update', ['section' => $section, 'record' => $model->id] + $context) }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="semakan" value="{{ $revision }}">
    <div class="form-grid reference-edit-grid">
        @foreach($labels as $field => $label)
            @if(in_array($field, $editable, true))
                <div>
                    <label for="org-{{ $field }}">{{ $label }}@if($field === 'singkatan') (pilihan)@else <span class="required" aria-hidden="true">*</span>@endif</label>
                    @if(isset($options[$field]))
                        <select id="org-{{ $field }}" name="{{ $field }}" required
                            @error($field) aria-invalid="true" aria-describedby="org-{{ $field }}-error" @enderror>
                            <option value="">Pilih {{ $label }}</option>
                            @foreach($options[$field] as $value => $text)
                                <option value="{{ $value }}" @selected((string) old($field, $model->{$field}) === (string) $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    @else
                        <input id="org-{{ $field }}" name="{{ $field }}" value="{{ old($field, $model->{$field}) }}"
                            maxlength="{{ match ($field) { 'singkatan' => 30, 'kod_ptj' => 8, default => 255 } }}"
                            @if($field !== 'singkatan') required @endif
                            @error($field) aria-invalid="true" aria-describedby="org-{{ $field }}-error" @enderror>
                    @endif
                    @error($field)<p class="field-error" id="org-{{ $field }}-error">{{ $message }}</p>@enderror
                </div>
            @else
                <div>
                    <dl class="reference-locked">
                        <dt>{{ $label }}</dt>
                        <dd>{{ match ($field) {
                            'ptj_id' => $model->ptj?->nama ?? '—',
                            'jenis' => $model->labelJenis(),
                            default => $model->{$field} ?? '—',
                        } }}</dd>
                    </dl>
                </div>
            @endif
        @endforeach
        <div class="reference-edit-reason">
            <label for="org-reason">Alasan pindaan <span class="required" aria-hidden="true">*</span></label>
            <textarea id="org-reason" name="alasan" rows="3" maxlength="1000" required @error('alasan') aria-invalid="true" aria-describedby="org-reason-error" @enderror>{{ old('alasan') }}</textarea>
            @error('alasan')<p class="field-error" id="org-reason-error">{{ $message }}</p>@enderror
        </div>
    </div>
    @error('semakan')<p class="field-error">{{ $message }}</p>@enderror
    <div class="form-actions">
        <button class="button primary" type="submit" title="Simpan Pindaan"><x-abm-action-label icon="save" :compact="true">Simpan Pindaan</x-abm-action-label></button>
        <a class="button return-action cancel-action" href="{{ route('references', ['section' => $section] + $context) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
    </div>
</form>
@endsection
