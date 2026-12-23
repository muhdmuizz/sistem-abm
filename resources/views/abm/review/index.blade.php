@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Semua Kitaran')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Semakan</p>
        <h1>Semakan Bidaan</h1>
        <p class="intro">Semak bidaan yang dihantar mengikut skop akses anda.</p>
    </x-slot:heading>
</x-abm-page-header>

@if(!empty($unavailableSnapshots))
    <p class="notice error" role="alert">Sebahagian rekod penghantaran tidak dapat disahkan. Amaun tidak dipaparkan dan rekod tersebut tidak layak dipilih. Rekod lain masih boleh disemak.</p>
@endif
<section class="review-queue" aria-labelledby="review-list-heading">
    <h2 id="review-list-heading">Senarai Bidaan</h2>
    @if($reviewable !== [])
        <form id="review-bulk" class="review-bulk-bar" method="post" action="{{ route('reviews.bulk') }}">
            @csrf
            <div class="review-selection-summary" role="status" aria-live="polite">
                <span data-review-selection-count>0 dipilih</span>
                <strong data-review-selection-total>RM 0.00</strong>
            </div>
            <div class="review-bulk-actions">
                <button class="button subtle" type="button" data-review-selection-clear disabled><x-abm-action-label icon="reset" :compact="true">Kosongkan Pilihan</x-abm-action-label></button>
            <button class="button positive-action" type="submit" disabled><x-abm-action-label icon="shield-check">Muktamadkan</x-abm-action-label></button>
            </div>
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
                    <th role="columnheader" scope="col" class="review-action-heading">Tindakan</th>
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
                                            data-review-amount-cents="{{ \Brick\Math\BigDecimal::of($amounts->get($bid->id))->toScale(2, \Brick\Math\RoundingMode::HalfUp)->getUnscaledValue() }}" aria-label="Pilih {{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}">
                                    @elseif($reviewable !== [])
                                        <span class="review-selection-placeholder" aria-hidden="true"></span>
                                    @endif
                                    <span id="review-bid-context-{{ $bid->id }}">{{ $bid->ptj->nama }}
                                        <small>{{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}</small>
                                    </span>
                                </div>
                            </th>
                            <td role="cell" class="numeric review-queue-amount">
                                <span class="review-mobile-label" aria-hidden="true">Jumlah Bidaan (RM)</span>
                                @if(in_array($bid->id, $unavailableSnapshots ?? [], true))
                                    <span class="review-unavailable">Tidak tersedia</span>
                                @else
                                    <x-abm-money :amount="$amounts->get($bid->id)" />
                                @endif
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
                            <td role="cell" class="review-queue-action"><x-abm-reference-row-action :href="route('reviews.show', $bid->id)" label="Buka Semakan" tip="Buka Semakan" icon="folder-open" variant="info-action" :description="'review-bid-context-'.$bid->id" /></td>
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
