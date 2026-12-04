@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('content')
<div class="page-heading"><h1>Semakan Bidaan</h1></div>
@forelse($bids as $bid)
    <article class="bid-card">
        <div class="bid-card-heading">
            <div><h2>{{ $bid->aktivitiKewangan->nama }}</h2><p class="small">{{ $bid->ptj->nama }} · Kitaran {{ $bid->kitaran->tahun }}</p></div>
            <span class="status-pill">{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</span>
        </div>
        <a class="button" href="{{ route('reviews.show', $bid->id) }}">Buka Semakan</a>
    </article>
@empty
    <p class="notice">Tiada Bidaan dihantar dalam skop semakan anda.</p>
@endforelse
{{ $bids->links() }}
@endsection
