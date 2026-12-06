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
    @include('abm.review.changes')
@endif
<nav aria-label="Ruang semakan" class="bid-card-actions">
    <a class="button primary" aria-current="page" href="{{ route('reviews.show', ['bid' => $bid->id, 'versi' => $version]) }}">Anggaran &amp; Butiran</a>
    <a class="button" href="{{ route('reviews.threads', $bid->id) }}">Semakan</a>
</nav>
@include('abm.review.anchor-links', ['anchorEstimate' => null, 'anchorSource' => null])
<section class="bid-readiness" aria-labelledby="review-amounts">
    <h2 id="review-amounts">Butiran Anggaran</h2>
    <div class="review-summary-table" tabindex="0" role="region" aria-labelledby="review-amounts">
        <table>
            <thead><tr>
                <th scope="col">#</th>
                <th scope="col">OS</th>
                <th scope="col" class="numeric">Bidaan (RM)</th>
                <th scope="col">Tindakan</th>
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <th scope="row">OS{{ $row['code'] }} — {{ $row['title'] }}</th>
                        <td class="numeric"><x-abm-money :amount="$row['amount']" /></td>
                        <td>
                            <div class="review-summary-actions">
                                <a class="button" href="{{ route('reviews.show', ['bid' => $bid->id, 'anggaran' => $row['id'], 'versi' => $version]) }}#butiran-anggaran"
                                    @if(($detail['id'] ?? null) === $row['id']) aria-current="true" @endif>Lihat Butiran</a>
                                @include('abm.review.anchor-links', ['anchorEstimate' => $row['id'], 'anchorSource' => null])
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">Tiada Anggaran dalam versi penghantaran ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@if($detail)
    @include('abm.review.financial-detail')
@endif
@if($selectedThread)
    <aside class="review-thread-panel" aria-labelledby="thread-heading">
        <a class="button review-panel-close" href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}#butiran-anggaran">Tutup panel</a>
        @include('abm.review.thread-messages', ['selected' => $selectedThread, 'submissionVersion' => $latestVersion,
            'canWrite' => $canWriteThread])
    </aside>
@endif
@include('abm.review.decisions')
@endsection
