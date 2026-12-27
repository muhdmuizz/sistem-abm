@extends('abm.layout')
@section('title', 'OS29000 — MySTEP')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p><h1>OS29000 — MySTEP</h1>
        <p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('bids.show', $bid->id) }}" title="Kembali ke Senarai Anggaran"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai Anggaran</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($canOpen)
    <a class="button primary" href="{{ route('mystep.editor', $bid->id) }}" title="Buka Jadual Butiran"><x-abm-action-label icon="folder-open" :compact="true">Buka Jadual Butiran</x-abm-action-label></a>
@endif
@include('abm.estimates.mystep-summary', ['summary' => $summary])
@include('abm.estimates.estimate-history', ['historyCode' => '29000'])
@endsection
