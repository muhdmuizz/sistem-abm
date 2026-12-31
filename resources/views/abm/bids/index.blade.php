@extends('abm.layout')
@section('title', 'Bida Peruntukan')
@section('cycle-context', $cycle ? 'Kitaran ABM '.$cycle->tahun : 'Bida Peruntukan')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Penyediaan</p><h1>Bida Peruntukan</h1><p class="intro">Paparkan Bidaan mengikut Kitaran ABM dan PTJ.</p>
    </x-slot:heading>
</x-abm-page-header>
@include('abm.bids.feedback')
@if($cycles->isEmpty())
<section class="empty-state" aria-label="Kitaran belum tersedia"><h2>Belum ada Kitaran ABM.</h2><p>Pentadbir perlu menambah Kitaran sebelum Bidaan boleh disediakan.</p>
@if(app(\App\Services\RuangBidaPeruntukan::class)->admin(auth()->user()))<a class="button info-action" href="{{ route('cycles.create') }}" title="Tambah Kitaran"><x-abm-action-label icon="plus" :compact="true">Tambah Kitaran</x-abm-action-label></a>@endif</section>
@elseif($ptjs->isEmpty())
<section class="empty-state"><h2>Tiada PTJ dalam skop anda.</h2><p>Hubungi pentadbir untuk menyemak penugasan peranan.</p></section>
@else
<form method="get" action="{{ route('bids.index') }}" @class(['workspace-context','workspace-context--fixed-ptj'=>!$selectPtj]) aria-label="Pilihan Bidaan" data-live-filter>
<div><label for="bid-cycle">Kitaran ABM <span class="required">*</span></label><select id="bid-cycle" name="kitaran_id" required><option value="">Pilih Kitaran</option>@foreach($cycles as $option)<option value="{{ $option->id }}" @selected($cycle?->id === $option->id)>{{ $option->tahun }}</option>@endforeach</select></div>
@if($selectPtj)
<div><label for="bid-ptj">PTJ <span class="required">*</span></label><div data-ptj-combobox><select id="bid-ptj" name="ptj_id" required><option value="">Pilih PTJ</option>@foreach($ptjs as $option)<option value="{{ $option->id }}" @selected($ptj?->id === $option->id)>{{ $option->nama }}</option>@endforeach</select></div></div>
@else
<dl class="bid-fixed-ptj abm-fixed-field"><dt>PTJ</dt><dd>{{ $ptj->nama }}</dd></dl>
@endif
<div class="context-actions"><button class="button primary" type="submit" data-live-filter-submit title="Papar Bidaan"><x-abm-action-label icon="search" :compact="true">Papar Bidaan</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('bids.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a></div>
</form>
@if(! $cycle || ! $ptj)
<section class="empty-state"><h2>Pilih Kitaran ABM dan PTJ.</h2><p>Aktiviti Kewangan yang dibenarkan akan dipaparkan di sini.</p></section>
@elseif($cards->isEmpty())
<section class="empty-state"><h2>Tiada Aktiviti Kewangan dibenarkan.</h2><p>Semak penugasan dan kebenaran pusat bagi {{ $ptj->nama }}.</p></section>
@else
<div class="bid-section-heading"><h2>Aktiviti Kewangan</h2><p class="small">{{ $ptj->nama }} · Kitaran {{ $cycle->tahun }}</p></div>
<div class="bid-catalogue">
@foreach($cards as $card)
@php($bid=$card['bid'])
<article @class(['bid-card','inactive'=>!$bid?->diaktifkan])>
<div class="bid-card-heading"><h3>{{ $card['activity']->nama }}</h3><span class="status-pill {{ $bid?->diaktifkan ? 'positive' : '' }}">{{ $bid?->diaktifkan ? 'Diaktifkan' : 'Belum Aktif' }}</span></div>
@if($bid?->diaktifkan)
<p class="bid-state">{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</p>
<div class="bid-card-actions">
    <a class="button primary" href="{{ route('bids.show',$bid->id) }}" title="Buka Bidaan"><x-abm-action-label icon="folder-open" :compact="true">Buka Bidaan</x-abm-action-label></a>
    @if($card['deactivation']['allowed'])
        @if($card['deactivation']['blocked'])
            <div class="bid-deactivation-context">
                <button class="button caution" type="button" disabled aria-describedby="bid-blocked-{{ $bid->id }}" title="Nyahaktifkan Bidaan"><x-abm-action-label icon="power-off" :compact="true">Nyahaktifkan Bidaan</x-abm-action-label></button>
                <p class="small bid-deactivation-hint" id="bid-blocked-{{ $bid->id }}"><x-abm-icon name="info"/><span>Nyahaktifkan semua Anggaran (OS) terlebih dahulu.</span></p>
            </div>
        @else
            <a class="button caution" href="{{ route('bids.deactivate-form', $bid->id) }}" title="Nyahaktifkan Bidaan"><x-abm-action-label icon="power-off" :compact="true">Nyahaktifkan Bidaan</x-abm-action-label></a>
        @endif
    @endif
</div>
@elseif($card['activation']['allowed'])
<p class="small">Aktifkan Bidaan sebelum menyediakan OS.</p>
@if($card['activation']['needs_reason'])
<div class="bid-card-actions"><a class="button positive-action" href="{{ route('bids.activate-form',[$cycle->id,$ptj->id,$card['activity']->id]) }}" title="Aktifkan Bidaan"><x-abm-action-label icon="power" :compact="true">Aktifkan Bidaan</x-abm-action-label></a></div>
@else
<form class="bid-card-actions" method="post" action="{{ route('bids.activate',[$cycle->id,$ptj->id,$card['activity']->id]) }}" data-bid-activate>
    @csrf
    <input type="hidden" name="activation_context" value="bid/{{ $cycle->id }}/{{ $ptj->id }}/{{ $card['activity']->id }}">
    <input type="hidden" name="semakan" value="{{ $bid?->semakan ?? 0 }}">
    <button class="button positive-action" type="submit" title="Aktifkan Bidaan"><x-abm-action-label icon="power" :compact="true">Aktifkan Bidaan</x-abm-action-label></button>
</form>
@endif
@else<p class="small">{{ $card['activation']['explanation'] }}</p>@endif
</article>
@endforeach
</div>
@endif
@endif
@endsection
