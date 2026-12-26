@extends('abm.layout')
@section('title', 'Pintasan Gaji & Emolumen')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p>
        <h1>Buka Gaji &amp; Emolumen</h1>
        <p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('bids.show', $bid->id) }}" title="Kembali ke Aktiviti Kewangan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Aktiviti Kewangan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="section compact-form" aria-labelledby="payroll-override-heading">
    <h2 id="payroll-override-heading">Pintasan Superadmin</h2>
    <p>Nyatakan alasan sebelum membuka draf. Jejak audit merekodkan alasan untuk membuka dan menyimpan draf melalui pintasan.</p>
    <form method="post" action="{{ route('gaji.permanent-open', $bid->id) }}">
        @csrf
        @if($initialTab === 'jik')
            <input type="hidden" name="tab" value="jik">
        @endif
        @if($selection !== null)
            <input type="hidden" name="tempat" value="{{ $selection }}">
        @endif
        <div class="action-field">
            <label for="payroll-override-reason">Alasan pintasan Superadmin (wajib)</label>
            <textarea id="payroll-override-reason" name="reason" required maxlength="1000"
                @error('reason') aria-invalid="true" aria-describedby="payroll-override-error" @enderror>{{ old('reason') }}</textarea>
            @error('reason') <p id="payroll-override-error" class="error">{{ $message }}</p> @enderror
        </div>
        <button class="button primary" type="submit" title="Buka Draf"><x-abm-action-label icon="folder-open" :compact="true">Buka Draf</x-abm-action-label></button>
    </form>
</section>
@endsection
