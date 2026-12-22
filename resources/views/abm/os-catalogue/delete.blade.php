@extends('abm.layout')
@section('title', 'Padam OS')
@section('content')
<div class="page-heading proposal-heading">
    <h1>Padam OS</h1>
    <a class="button subtle return-action" href="{{ route('references', ['section' => 'os'] + $filters) }}"><x-abm-icon name="arrow-left"/>Kembali ke OS</a>
</div>
<section class="form-section">
    <h2>{{ $os->kod_objek }} · {{ $os->butiran_perbelanjaan }}</h2>
    <p>Padam rekod OS ini daripada senarai rujukan?</p>
    <form class="form-actions" method="post" action="{{ route('os-catalogue.destroy', [$os] + $filters) }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="semakan" value="{{ $os->semakanIdentiti() }}">
        <button class="button danger" data-destructive-confirm type="submit" name="disahkan" value="1"><x-abm-icon name="trash"/>Sahkan Padam</button>
        <a class="button return-action" href="{{ route('references', ['section' => 'os'] + $filters) }}">Batal</a>
    </form>
</section>
@endsection
