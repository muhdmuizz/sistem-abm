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
@include('abm.bids.feedback')
@if($versions->count() > 1)
    <form class="bid-card-actions" method="get" action="{{ route('reviews.show', $bid->id) }}">
        <label>Versi penghantaran <select name="versi">
            @foreach($versions as $item)<option value="{{ $item }}" @selected((int) $item === (int) $version)>Versi {{ $item }}</option>@endforeach
        </select></label>
        <button class="button" type="submit">Lihat</button>
    </form>
@endif
@if($changes !== null)
    <section class="bid-readiness" aria-label="Perubahan Sejak Penghantaran Terdahulu">
        <h2>Perubahan Sejak Penghantaran Terdahulu</h2>
        <dl class="bid-context-facts">
            @foreach($changes as $label => $count)<div><dt>{{ $label }}</dt><dd>{{ $count }}</dd></div>@endforeach
        </dl>
        @if($submissionNote['tiada_perubahan'] ?? false)<p><strong>Tiada Perubahan</strong> · {{ $submissionNote['justifikasi'] }}</p>@endif
    </section>
@endif
<nav aria-label="Ruang semakan" class="bid-card-actions">
    <a class="button primary" aria-current="page" href="{{ route('reviews.show', ['bid' => $bid->id, 'versi' => $version]) }}">Anggaran &amp; Butiran</a>
    <a class="button" href="{{ route('reviews.threads', $bid->id) }}">Semakan</a>
</nav>
@include('abm.review.anchor-links', ['anchorEstimate' => null, 'anchorSource' => null])
<section class="bid-readiness" aria-labelledby="review-amounts">
    <h2 id="review-amounts">Anggaran &amp; Butiran</h2>
    <ul class="bid-readiness-list">
        @foreach($rows as $row)
            <li>
                <a href="{{ route('reviews.show', ['bid' => $bid->id, 'anggaran' => $row['id'], 'versi' => $version]) }}#butiran-anggaran"
                    @if(($detail['id'] ?? null) === $row['id']) aria-current="true" @endif>
                    <strong>OS{{ $row['code'] }} — {{ $row['title'] }}</strong>
                </a>
                <x-abm-money :amount="$row['amount']" />
                @include('abm.review.anchor-links', ['anchorEstimate' => $row['id'], 'anchorSource' => null])
            </li>
        @endforeach
    </ul>
</section>
@if($detail)
    @include('abm.review.financial-detail')
@endif
@if($selectedThread)
    <aside class="review-thread-panel" aria-labelledby="thread-heading">
        <a href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}#butiran-anggaran">Tutup panel</a>
        @include('abm.review.thread-messages', ['selected' => $selectedThread, 'submissionVersion' => $latestVersion,
            'canWrite' => $canWriteThread])
    </aside>
@endif
@include('abm.review.decisions')
@endsection
