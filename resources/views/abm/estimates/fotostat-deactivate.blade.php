@extends('abm.layout')
@section('title','Nyahaktifkan Pasangan Fotostat')
@section('page-variant', 'form')
@section('content')
<link rel="stylesheet" href="{{ asset('fotostat-review.css') }}">
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p>
        <h1>Nyahaktifkan Pasangan Fotostat</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('estimates.editor',[$bid->id,$rental->id]) }}" title="Kembali ke Sewaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Sewaan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="panel fotostat-review"><p>Kedua-dua OS akan dinyahaktifkan bersama. Semua butiran sewaan, bacaan meter dan pautannya dikekalkan untuk pengaktifan semula.</p>
<ul><li>OS24000 Sewaan Mesin Fotostat dan Riso</li><li>OS29000 Bacaan Meter Mesin Fotostat</li></ul>
<form method="post" action="{{ route('fotostat.deactivate',$bid->id) }}">@csrf
<input type="hidden" name="semakan_bidaan" value="{{ $bid->semakan }}">
@if($needsReason)<x-abm-override-reason id="fotostat-deactivate-reason" />@endif
<label><input type="checkbox" name="sahkan" value="1" required> Saya mengesahkan kedua-dua OS dinyahaktifkan dan draf dikekalkan.</label>
<button class="button caution" type="submit"><x-abm-action-label icon="power-off">Nyahaktifkan Pasangan</x-abm-action-label></button></form></section>
@endsection
