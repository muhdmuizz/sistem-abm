@extends('abm.layout')
@section('title', 'Butiran Semakan Cadangan Item')
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">Pentadbiran</p>
        <h1>Butiran Semakan Cadangan Item</h1>
        <p class="intro">Semak maklumat dan keputusan cadangan item.</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('item-proposals.index', $filters) }}" title="Kembali ke Senarai"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
<div class="proposal-decision-layout">
    <section class="form-section" aria-labelledby="proposal-facts">
        <h2 id="proposal-facts">Maklumat Cadangan</h2>
        <dl class="proposal-facts">
            <div class="proposal-wide"><dt>OS</dt><dd>OS{{ $item->kod_os }}@if($item->anggaran?->rujukanOs) — {{ $item->anggaran->rujukanOs->butiran_perbelanjaan }}@endif</dd></div>
            <div><dt>Kategori</dt><dd>{{ $item->kategoriCadangan() }}</dd></div>
            @if($item->subkategoriCadangan() !== null)
                <div><dt>Subkategori</dt><dd>{{ $item->subkategoriCadangan() }}</dd></div>
            @endif
            <div><dt>Nama Item</dt><dd>{{ $item->nama }}</dd></div>
            <div><dt>Unit</dt><dd>{{ $item->unit }}</dd></div>
            <div><dt>Harga Seunit Dicadangkan</dt><dd><x-abm-money :amount="$item->kadar_cadangan" /></dd></div>
            <div><dt>PTJ Pencadang</dt><dd>{{ $item->ptj->nama }}</dd></div>
            <div><dt>Pencadang</dt><dd>{{ $item->pemohon->name }}</dd></div>
            <div><dt>Tarikh Cadangan</dt><dd><time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->timezone('Asia/Kuala_Lumpur')->format('d/m/Y · H:i') }}</time></dd></div>
            <div><dt>Status</dt><dd><x-abm-proposal-status :status="$item->status" /></dd></div>
        </dl>
        <x-abm-authored-note label="Justifikasi Cadangan" :message="$item->justifikasi"
            :author="$item->pemohon->name" :timestamp="$item->created_at" />
    </section>

    @if($item->status === 'menunggu')
        <form class="form-section" method="post" action="{{ route('item-proposals.decide', [$item->id] + $filters) }}" data-track-unsaved aria-labelledby="proposal-decision">
            @csrf
            <h2 id="proposal-decision">Keputusan</h2>
            @error('status')<p class="notice error" role="alert">{{ $message }}</p>@enderror
            <div class="proposal-fields">
                <div>
                    <label for="proposal-approved-rate">Harga Seunit Diluluskan (RM)</label>
                    <input id="proposal-approved-rate" name="kadar" inputmode="decimal" maxlength="19" value="{{ old('kadar', $item->kadar_cadangan) }}"
                        @error('kadar') aria-invalid="true" aria-describedby="proposal-rate-error" @enderror>
                    @error('kadar')<p id="proposal-rate-error" class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="proposal-decision-note">Catatan Keputusan</label>
                    <textarea id="proposal-decision-note" name="catatan" maxlength="2000" rows="4" required
                        @error('catatan') aria-invalid="true" aria-describedby="proposal-note-error" @enderror>{{ old('catatan') }}</textarea>
                    @error('catatan')<p id="proposal-note-error" class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="form-actions">
                <button class="button positive-action" type="submit" name="status" value="diluluskan"><x-abm-action-label icon="check">Luluskan</x-abm-action-label></button>
                <button class="button caution" type="submit" name="status" value="ditolak"><x-abm-action-label icon="ban">Tolak</x-abm-action-label></button>
            </div>
        </form>
    @else
        <section class="form-section" aria-labelledby="proposal-decision">
            <h2 id="proposal-decision">Keputusan</h2>
            <dl class="proposal-facts">
                <div><dt>Status</dt><dd><x-abm-proposal-status :status="$item->status" /></dd></div>
                <div><dt>Harga Seunit Diluluskan</dt><dd>@if($item->kadar_diluluskan !== null)<x-abm-money :amount="$item->kadar_diluluskan" />@else — @endif</dd></div>
            </dl>
            <x-abm-authored-note label="Catatan Keputusan" :message="$item->catatan_keputusan"
                :author="$item->penyemak?->name" :timestamp="$item->diputuskan_pada" />
        </section>
    @endif
</div>
@endsection
