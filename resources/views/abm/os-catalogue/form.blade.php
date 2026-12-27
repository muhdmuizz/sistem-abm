@extends('abm.layout')
@section('title', $os ? 'Pinda OS' : 'Tambah OS')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p>
        <h1>{{ $os ? 'Pinda OS' : 'Tambah OS' }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => 'os'] + $filters) }}" title="Kembali ke OS"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke OS</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<form class="form-section" method="post" data-track-unsaved
    action="{{ $os ? route('os-catalogue.update', [$os] + $filters) : route('os-catalogue.store', $filters) }}">
    @csrf
    @if($os)
        @method('PUT')
        <input type="hidden" name="semakan" value="{{ $os->semakanIdentiti() }}">
    @endif
    @if($os && $os->sedangDigunakan())
    <p class="notice">Kod dan butiran kanonik berkaitan aturan pengiraan dan rekod terdahulu. Pinda nama paparan tanpa mengubah identiti asal.</p>
    <dl class="reference-locked"><dt>Rujukan asal</dt><dd>{{ $os->kod_objek }} — {{ $os->butiran_perbelanjaan }}</dd></dl>
    <div class="form-grid"><div><label for="os-display-name">Nama Paparan <span class="required" aria-hidden="true">*</span></label><input id="os-display-name" name="nama_paparan" maxlength="255" value="{{ old('nama_paparan',$os->label()) }}" required @error('nama_paparan') aria-invalid="true" aria-describedby="os-display-name-error" @enderror>@error('nama_paparan')<p class="field-error" id="os-display-name-error">{{ $message }}</p>@enderror</div><div><label for="os-display-reason">Alasan Pindaan <span class="required" aria-hidden="true">*</span></label><textarea id="os-display-reason" name="alasan" required maxlength="1000" rows="3" @error('alasan') aria-invalid="true" aria-describedby="os-display-reason-error" @enderror>{{ old('alasan') }}</textarea>@error('alasan')<p class="field-error" id="os-display-reason-error">{{ $message }}</p>@enderror</div></div>
    @else
    <div class="form-grid">
        <div>
            <label for="os-code">Kod Objek <span class="required" aria-hidden="true">*</span></label>
            <input id="os-code" name="kod_objek" inputmode="numeric" maxlength="5" value="{{ old('kod_objek', $os?->kod_objek) }}" required
                @error('kod_objek') aria-invalid="true" aria-describedby="os-code-error" @enderror>
            @error('kod_objek')<p class="field-error" id="os-code-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="os-name">Butiran Perbelanjaan <span class="required" aria-hidden="true">*</span></label>
            <input id="os-name" name="butiran_perbelanjaan" maxlength="255" value="{{ old('butiran_perbelanjaan', $os?->butiran_perbelanjaan) }}" required
                @error('butiran_perbelanjaan') aria-invalid="true" aria-describedby="os-name-error" @enderror>
            @error('butiran_perbelanjaan')<p class="field-error" id="os-name-error">{{ $message }}</p>@enderror
        </div>
    </div>
    @endif
    @error('semakan')<p class="field-error">{{ $message }}</p>@enderror
    <div class="form-actions">
        <button class="button primary" type="submit" title="Simpan OS"><x-abm-action-label icon="save" :compact="true">Simpan OS</x-abm-action-label></button>
        <a class="button return-action cancel-action" href="{{ route('references', ['section' => 'os'] + $filters) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
    </div>
</form>
@endsection
