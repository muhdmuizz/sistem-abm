@extends('abm.layout')
@section('title', 'OS29000 — MySTEP')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">Anggaran</p><h1>OS29000 — MySTEP</h1>
        <p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · {{ $bid->kitaran->tahun }}</p>
    </div>
    <a class="button subtle" href="{{ route('bids.show', $bid->id) }}"><x-abm-icon name="arrow-left"/>Kembali ke Senarai Anggaran</a>
</div>
@if($canOpen)
    <a class="button primary" href="{{ route('mystep.editor', $bid->id) }}">Buka Jadual Butiran<x-abm-icon name="chevron"/></a>
@endif
@include('abm.estimates.mystep-summary', ['summary' => $summary])
<details class="section" @if(!$canOpen) open @endif>
    <summary><x-abm-icon name="chevron"/><span>Status Kategori MySTEP</span></summary>
    <ul>
    @foreach($options as $category => $option)
        <li id="os-{{ $option['os']->id }}">
            {{ $category }} · {{ $option['estimate']?->diaktifkan ? 'Diaktifkan' : 'Belum Aktif' }}
            @if(! $option['estimate']?->diaktifkan && $option['activation']['allowed'])
                <x-abm-override :active="$option['activation']['needs_reason']" :label="'Aktifkan '.$category">
                    <a class="button" href="{{ route('bids.os-form', [$bid->id, $option['os']->id]) }}">Aktifkan {{ $category }}</a>
                </x-abm-override>
            @elseif($option['estimate']?->diaktifkan && $canManage && ($option['activation']['admin'] || ($option['activation']['central'] && $option['activation']['open'])))
                <a class="button caution" href="{{ route('bids.os-deactivate-form', [$bid->id, $option['os']->id]) }}">Nyahaktifkan {{ $category }}</a>
            @endif
        </li>
    @endforeach
    </ul>
</details>
@include('abm.estimates.estimate-history', ['historyCode' => '29000'])
@endsection
