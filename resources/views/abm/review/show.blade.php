@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
@include('abm.review.workspace-header', ['reviewTab' => 'financial'])
@include('abm.bids.feedback')
@if($versions->count() > 1)
    <form class="review-filter-toolbar" method="get" data-live-filter action="{{ route('reviews.show', $bid->id) }}">
        <label>Versi penghantaran <select name="versi">
            @foreach($versions as $item)<option value="{{ $item }}" @selected((int) $item === (int) $version)>Versi {{ $item }}</option>@endforeach
        </select></label>
        <button class="button" type="submit" data-live-filter-submit title="Lihat"><x-abm-action-label icon="eye" :compact="true">Lihat</x-abm-action-label></button>
    </form>
@endif
@if($changes !== null)
    @include('abm.review.changes')
@endif
@include('abm.review.workspace-tabs', ['reviewTab' => 'financial'])
<section class="bid-readiness" aria-labelledby="review-amounts">
    <div class="review-workspace-heading"><h2 id="review-amounts">Butiran Anggaran</h2></div>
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
                    <tr @class(['review-selected-os' => ($detail['id'] ?? null) === $row['id']])>
                        <td>{{ $loop->iteration }}</td>
                        <th scope="row">OS{{ $row['code'] }} — {{ $row['title'] }}@foreach(($row['mapping']??[]) as $old=>$new)<div class="small">Kod Aktiviti semasa: {{ $old }} → {{ $new }}</div>@endforeach</th>
                        <td class="numeric"><x-abm-money :amount="$row['amount']" />
                            @if($row['current'] !== null)<div class="small">Semasa: <x-abm-money :amount="$row['current']" /></div>@endif
                        </td>
                        <td>
                            <div class="review-summary-actions">
                                <a class="button" href="{{ route('reviews.show', ['bid' => $bid->id, 'anggaran' => $row['id'], 'versi' => $version]) }}#butiran-anggaran"
                                    @if(($detail['id'] ?? null) === $row['id']) aria-current="true" @endif title="Lihat Butiran"><x-abm-action-label icon="eye" :compact="true">Lihat Butiran</x-abm-action-label></a>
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
        <a class="button review-panel-close" href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}#butiran-anggaran" title="Tutup panel"><x-abm-action-label icon="x" :compact="true">Tutup panel</x-abm-action-label></a>
        @include('abm.review.thread-messages', ['selected' => $selectedThread, 'submissionVersion' => $latestVersion,
            'canWrite' => $canWriteThread])
    </aside>
@endif
@include('abm.review.decisions')
@endsection
