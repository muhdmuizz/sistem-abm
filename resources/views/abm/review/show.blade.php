@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
<div class="page-heading">
    <div><h1>Semakan Bidaan</h1>
        <p>{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Versi {{ $version }}</p>
    </div>
    <a class="button" href="{{ route('reviews.index') }}">Kembali ke Semakan Bidaan</a>
</div>
<section class="bid-readiness" aria-labelledby="review-amounts">
    <h2 id="review-amounts">Anggaran Dihantar</h2>
    <ul class="bid-readiness-list">
        @foreach($rows as $row)
            <li><strong>OS{{ $row['code'] }} — {{ $row['title'] }}</strong><span>RM {{ $row['amount'] }}</span></li>
        @endforeach
    </ul>
</section>
@endsection
