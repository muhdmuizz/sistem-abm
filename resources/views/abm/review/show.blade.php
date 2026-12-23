@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('page-spacing', 'stack')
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
@if($comparisonUnavailable ?? false)
    <p class="notice error" role="alert">Versi terdahulu tidak dapat disahkan. Perbandingan tidak dipaparkan; maklumat versi ini masih boleh dilihat.</p>
@endif
@if($changes !== null)
    @include('abm.review.changes')
@endif
@include('abm.review.workspace-tabs', ['reviewTab' => 'financial'])
<section class="bid-readiness" aria-labelledby="review-amounts">
    <div class="review-workspace-heading abm-section-heading"><h2 id="review-amounts" tabindex="-1">Butiran Anggaran</h2></div>
    <div class="review-summary-table review-os-summary-table" tabindex="0" role="region" aria-labelledby="review-amounts">
        <table role="table">
            <thead role="rowgroup"><tr role="row">
                <th role="columnheader" scope="col" class="review-ordinal">#</th>
                <th role="columnheader" scope="col">OS</th>
                <th role="columnheader" scope="col" class="numeric">Bidaan (RM)</th>
                <th role="columnheader" scope="col" class="review-action-heading">Tindakan</th>
            </tr></thead>
            <tbody role="rowgroup">
                @forelse($rows as $row)
                    <tr role="row" @class(['review-selected-os' => ($detail['id'] ?? null) === $row['id']])>
                        <td role="cell" class="review-ordinal">{{ $loop->iteration }}</td>
                        <th role="rowheader" scope="row">OS{{ $row['code'] }} — {{ $row['title'] }}@foreach(($row['mapping']??[]) as $old=>$new)<div class="small">Kod Aktiviti semasa: {{ $old }} → {{ $new }}</div>@endforeach</th>
                        <td role="cell" class="numeric"><span class="review-mobile-label" aria-hidden="true">Bidaan (RM)</span><x-abm-money :amount="$row['amount']" />
                            @if($row['current'] !== null)<div class="small">Semasa: <x-abm-money :amount="$row['current']" /></div>@endif
                        </td>
                        <td role="cell" class="review-action-cell">
                            <div class="review-summary-actions">
                                <x-abm-reference-row-action :href="route('reviews.show', ['bid' => $bid->id, 'anggaran' => $row['id'], 'versi' => $version]).'#butiran-anggaran'"
                                    :label="'Lihat Butiran OS'.$row['code'].' — '.$row['title']" tip="Lihat Butiran" icon="eye" :current="($detail['id'] ?? null) === $row['id']" />
                                @include('abm.review.anchor-links', ['anchorEstimate' => $row['id'], 'anchorSource' => null])
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="4" class="review-table-empty">Tiada Anggaran dalam versi penghantaran ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@if($detail)
    @include('abm.review.financial-detail')
@endif
@if($selectedThread)
    @php($returnAnchor = 'review-thread-'.($selectedThread->anggaran_id ?? 0).'-'.($selectedThread->butiran_id ?? 0))
    <aside class="review-thread-panel" aria-labelledby="thread-heading" data-review-panel>
        <a class="button return-action review-panel-close" data-review-panel-close href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}#{{ $returnAnchor }}" title="Tutup panel"><x-abm-action-label icon="x" :compact="true">Tutup panel</x-abm-action-label></a>
        @include('abm.review.thread-messages', ['selected' => $selectedThread, 'submissionVersion' => $latestVersion,
            'canWrite' => $canWriteThread])
    </aside>
@endif
@include('abm.review.decisions')
@endsection
