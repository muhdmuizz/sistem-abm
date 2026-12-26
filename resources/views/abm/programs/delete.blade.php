@extends('abm.layout')
@section('title', 'Padam Program/ Aktiviti')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Penyediaan</p>
        <h1>Padam Program/ Aktiviti</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('programs.index', $bid->id) }}" title="Kembali ke Senarai"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@include('abm.bids.feedback')
<section class="form-section">
    <h2>{{ $program->nama ?? 'Draf tanpa nama' }}</h2>
    <p class="small"><span class="mobile-record-cycle">Kitaran ABM {{ $bid->kitaran->tahun }} · </span>{{ $program->tempatBertugas->nama }} · {{ $program->tarikh_mula?->format('d/m/Y') ?? 'Tarikh belum ditetapkan' }}@if($program->tarikh_tamat) – {{ $program->tarikh_tamat->format('d/m/Y') }}@endif</p>
    @if($outsideScope)
        <p class="notice error" role="alert">Program/ Aktiviti ini mempunyai Butiran Anggaran di luar skop akses anda.</p>
    @else
        <p class="notice caution">Maklumat draf, bilangan peserta, komponen program dan Butiran Anggaran yang dipautkan akan dipadam.</p>
        @if($linked->isNotEmpty())
            <h3>Butiran Anggaran yang akan dipadam</h3>
            <ul>
                @foreach($linked as $group)
                    <li>OS{{ $group->anggaran->rujukanOs->kod_objek }} · {{ $group->anggaran->rujukanOs->butiran_perbelanjaan }} · {{ $group->jumlah }} butiran</li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ route('programs.destroy', [$bid->id, $program->id]) }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="semakan_bidaan" value="{{ $bid->semakan }}">
            <input type="hidden" name="semakan_program" value="{{ $program->semakan }}">
            @if($needsReason)<x-abm-override-reason id="program-delete-reason" />@endif
            <div class="form-actions">
                <button class="button danger" data-destructive-confirm type="submit"><x-abm-icon name="trash"/>Padam Program/ Aktiviti</button>
                <a class="button return-action cancel-action" href="{{ route('programs.index', $bid->id) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
            </div>
        </form>
    @endif
</section>
@endsection
