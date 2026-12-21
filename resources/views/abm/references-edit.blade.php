@extends('abm.layout')
@section('title', 'Pinda '.$title)
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">Pentadbiran/ Rujukan</p><h1>Pinda {{ $title }}</h1></div>
    <a class="button subtle" href="{{ route('references', ['section' => $section] + $context) }}">Kembali ke {{ $title }}</a>
</div>
<p class="notice">Identiti, pemetaan kewangan dan skop akses yang digunakan tidak diubah melalui borang ini. Medan terkunci dipaparkan untuk rujukan.</p>
<form class="form-section reference-edit-form" method="post" data-track-unsaved action="{{ route('organisational-references.update', ['section' => $section, 'record' => $model->id] + $context) }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="semakan" value="{{ $revision }}">
    <div class="form-grid reference-edit-grid">
        @foreach($labels as $field => $label)
            @if(in_array($field, $editable, true))
                <div>
                    <label for="org-{{ $field }}">{{ $label }}</label>
                    <input id="org-{{ $field }}" name="{{ $field }}" value="{{ old($field, $model->{$field}) }}"
                        maxlength="{{ $field === 'singkatan' ? 30 : 255 }}" @if($field !== 'singkatan') required @endif
                        @error($field) aria-invalid="true" aria-describedby="org-{{ $field }}-error" @enderror>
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
            <label for="org-reason">Alasan pindaan</label>
            <textarea id="org-reason" name="alasan" rows="3" maxlength="1000" required @error('alasan') aria-invalid="true" aria-describedby="org-reason-error" @enderror>{{ old('alasan') }}</textarea>
            @error('alasan')<p class="field-error" id="org-reason-error">{{ $message }}</p>@enderror
        </div>
    </div>
    @error('semakan')<p class="field-error">{{ $message }}</p>@enderror
    <div class="form-actions">
        <button class="button primary" type="submit"><x-abm-icon name="save"/>Simpan Pindaan</button>
        <a class="button" href="{{ route('references', ['section' => $section] + $context) }}">Batal</a>
    </div>
</form>
@endsection
