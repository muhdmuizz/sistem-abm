@extends('abm.layout')
@section('title', 'Padam OS')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p>
        <h1>Padam OS</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => 'os'] + $filters) }}" title="Kembali ke OS"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke OS</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="form-section">
    <h2>{{ $os->kod_objek }} · {{ $os->butiran_perbelanjaan }}</h2>
    <p>Padam rekod OS ini daripada senarai rujukan?</p>
    <form class="form-actions" method="post" action="{{ route('os-catalogue.destroy', [$os] + $filters) }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="semakan" value="{{ $os->semakanIdentiti() }}">
        <button class="button danger" data-destructive-confirm type="submit" name="disahkan" value="1"><x-abm-icon name="trash"/>Sahkan Padam</button>
        <a class="button return-action cancel-action" href="{{ route('references', ['section' => 'os'] + $filters) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
    </form>
</section>
@endsection
