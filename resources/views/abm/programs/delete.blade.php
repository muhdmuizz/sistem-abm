@extends('abm.layout')
@section('title', 'Padam Program/ Aktiviti')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
<div class="page-heading">
    <h1>Padam Program/ Aktiviti</h1>
    <a class="button" href="{{ route('programs.index', $bid->id) }}"><x-abm-icon name="arrow-left"/>Kembali ke Senarai</a>
</div>
@include('abm.bids.feedback')
<section class="form-section">
    <h2>{{ $program->nama ?? 'Draf tanpa nama' }}</h2>
    <p class="small">{{ $program->tempatBertugas->nama }} · {{ $program->tarikh_mula?->format('d/m/Y') ?? 'Tarikh belum ditetapkan' }}@if($program->tarikh_tamat) – {{ $program->tarikh_tamat->format('d/m/Y') }}@endif</p>
    @if($program->butiran_exists)
        <p class="notice caution">Program/ Aktiviti ini masih mempunyai Butiran Anggaran. Buka OS berkaitan untuk menyemak butiran.</p>
        <a class="button" href="{{ route('programs.edit', [$bid->id, $program->id]).'#program-budget' }}">Semak Butiran Anggaran</a>
    @else
        <p class="notice caution">Maklumat draf, bilangan peserta dan komponen program ini akan dipadam.</p>
        <form method="post" action="{{ route('programs.destroy', [$bid->id, $program->id]) }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="semakan_bidaan" value="{{ $bid->semakan }}">
            <input type="hidden" name="semakan_program" value="{{ $program->semakan }}">
            @if($needsReason)<x-abm-override-reason id="program-delete-reason" />@endif
            <div class="form-actions">
                <button class="button danger" type="submit"><x-abm-icon name="trash"/>Padam Program/ Aktiviti</button>
                <a class="button" href="{{ route('programs.index', $bid->id) }}">Batal</a>
            </div>
        </form>
    @endif
</section>
@endsection
