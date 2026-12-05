@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('content')
<div class="page-heading"><h1>Semakan Bidaan</h1></div>
@if($canBulk)
<form id="review-bulk" method="post" action="{{ route('reviews.bulk') }}">@csrf</form>
@endif
@forelse($bids as $bid)
    <article class="bid-card">
        <div class="bid-card-heading">
            <div><h2>{{ $bid->aktivitiKewangan->nama }}</h2><p class="small">{{ $bid->ptj->nama }} · Kitaran {{ $bid->kitaran->tahun }}</p></div>
            <span class="status-pill">{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</span>
        </div>
        @if($canBulk && in_array($bid->id, $reviewable, true))
            <label><input form="review-bulk" type="checkbox" name="pilihan[]" value="{{ $bid->id }}:{{ $versions[$bid->id] }}:{{ $bid->semakan }}">
                Pilih {{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }}</label>
        @endif
        <a href="{{ route('reviews.threads', $bid->id) }}">{{ $counts[$bid->id] ?? 0 }} Ulasan/ Kuiri terbuka</a>
        <a class="button" href="{{ route('reviews.show', $bid->id) }}">Buka Semakan</a>
    </article>
@empty
    <p class="notice">Tiada Bidaan dihantar dalam skop semakan anda.</p>
@endforelse
@if($canBulk && $reviewable !== [])
    <button form="review-bulk" class="button primary" type="submit">Semak pilihan untuk dimuktamadkan</button>
@endif
{{ $bids->links() }}
@endsection
