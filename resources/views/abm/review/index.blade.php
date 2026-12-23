@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Semua Kitaran')
@section('content')
<div class="page-heading"><h1>Semakan Bidaan</h1></div>

<section class="review-queue" aria-labelledby="review-list-heading">
    <h2 id="review-list-heading">Senarai Bidaan</h2>
    @if($reviewable !== [])
        <form id="review-bulk" class="review-bulk-bar" method="post" action="{{ route('reviews.bulk') }}">
            @csrf
            <span role="status" data-review-selection-count>0 dipilih</span>
            <button class="button positive-action" type="submit" disabled><x-abm-action-label icon="shield-check">Muktamadkan</x-abm-action-label></button>
        </form>
    @endif
    @if($bids->isNotEmpty())
        <div class="review-summary-table" role="region" aria-labelledby="review-list-heading" tabindex="0">
            <table role="table">
                <thead role="rowgroup" @class(['review-queue-selectable' => $reviewable !== []])><tr role="row">
                    <th role="columnheader" scope="col">@if($reviewable)<label class="review-queue-select-all"><input type="checkbox" data-select-all="[data-review-row-select]" aria-label="Pilih semua rekod pada jadual ini" disabled><span>Pilih semua</span></label>@endif <span class="review-queue-ptj-heading">PTJ</span></th>
                    <th role="columnheader" scope="col" class="numeric">Jumlah Bidaan (RM)</th>
                    <th role="columnheader" scope="col">Status Ulasan/ Kuiri</th>
                    <th role="columnheader" scope="col">Status Bidaan</th>
                    <th role="columnheader" scope="col">Tindakan</th>
                </tr></thead>
                <tbody role="rowgroup">
                    @foreach($bids as $bid)
                        @php
                            $discussion = $counts->get($bid->id);
                            $openCount = (int) ($discussion->terbuka ?? 0);
                        @endphp
                        <tr role="row">
                            <th role="rowheader" scope="row">
                                <div class="review-list-ptj">
                                    @if(in_array($bid->id, $reviewable, true))
                                        <input data-review-row-select form="review-bulk" type="checkbox" name="pilihan[]" value="{{ $bid->id }}:{{ $versions[$bid->id] }}:{{ $bid->semakan }}"
                                            aria-label="Pilih {{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}">
                                    @endif
                                    <span id="review-bid-context-{{ $bid->id }}">{{ $bid->ptj->nama }}
                                        <small>{{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}</small>
                                    </span>
                                </div>
                            </th>
                            <td role="cell" class="numeric review-queue-amount">
                                <span class="review-mobile-label" aria-hidden="true">Jumlah Bidaan (RM)</span>
                                <x-abm-money :amount="$amounts->get($bid->id)" />
                                @if(isset($originalAmounts[$bid->id]))
                                    <div class="small">Dihantar: <x-abm-money :amount="$originalAmounts[$bid->id]" /></div>
                                @endif
                            </td>
                            <td role="cell">
                                <span class="review-mobile-label" aria-hidden="true">Status Ulasan/ Kuiri</span>
                                @if($discussion)
                                    <a href="{{ route('reviews.threads', $bid->id) }}">{{ $openCount ? $openCount.' terbuka' : 'Semua ditutup' }}</a>
                                @else
                                    Tiada
                                @endif
                            </td>
                            <td role="cell"><span class="review-mobile-label" aria-hidden="true">Status Bidaan</span><span class="status-pill">{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</span></td>
                            <td role="cell" class="review-queue-action"><a class="button info-action" href="{{ route('reviews.show', $bid->id) }}" aria-describedby="review-bid-context-{{ $bid->id }}" title="Buka Semakan"><x-abm-action-label icon="folder-open" :compact="true">Buka Semakan</x-abm-action-label></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $bids->links() }}
    @else
        <p class="notice">Tiada Bidaan dihantar dalam skop semakan anda.</p>
    @endif
</section>
@endsection
