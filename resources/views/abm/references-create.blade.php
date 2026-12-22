@extends('abm.layout')
@section('title', 'Tambah '.$title)
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">Pentadbiran/ Rujukan</p><h1>Tambah {{ $title }}</h1></div>
    <a class="button subtle return-action" href="{{ route('references', ['section' => $section] + $context) }}">Kembali ke {{ $title }}</a>
</div>
<p class="notice">Rekod ini tidak memberikan akses pengguna atau menambah pemetaan kewangan secara automatik.</p>
<form class="form-section reference-edit-form" method="post" data-track-unsaved action="{{ route('organisational-references.store', ['section' => $section] + $context) }}">
    @csrf
    <div class="form-grid reference-edit-grid">
        @foreach($labels as $field => $label)
            <div>
                <label for="org-{{ $field }}">{{ $label }}{{ $field === 'singkatan' ? ' (pilihan)' : '' }}</label>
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
            <label for="org-reason">Alasan penambahan</label>
            <textarea id="org-reason" name="alasan" rows="3" maxlength="1000" required @error('alasan') aria-invalid="true" aria-describedby="org-reason-error" @enderror>{{ old('alasan') }}</textarea>
            @error('alasan')<p class="field-error" id="org-reason-error">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="form-actions">
        <button class="button primary" type="submit"><x-abm-icon name="save"/>Simpan Rujukan</button>
        <a class="button return-action" href="{{ route('references', ['section' => $section] + $context) }}">Batal</a>
    </div>
</form>
@endsection
