@props(['id', 'restore' => true, 'conditional' => false, 'label' => 'Alasan wajib'])
@php
    $error = $restore ? ($errors->first('reason') ?: $errors->first('rekod.reason') ?: $errors->first('form.reason')) : '';
    $value = $restore && is_string(old('reason')) ? old('reason') : '';
@endphp
<x-abm-override :label="$label" :expanded="$error !== '' || $value !== ''">
    {{ $slot }}
    <p class="small">Tindakan ini menggunakan pintasan Superadmin dan akan direkod dalam jejak audit.</p>
    <label for="{{ $id }}">Alasan pintasan Superadmin (wajib)</label>
    <textarea id="{{ $id }}" name="reason" rows="2" maxlength="1000" @required(!$conditional)
        @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>{{ $value }}</textarea>
    @if($error)<p class="field-error" id="{{ $id }}-error">{{ $error }}</p>@endif
    {{ $actions ?? '' }}
</x-abm-override>
