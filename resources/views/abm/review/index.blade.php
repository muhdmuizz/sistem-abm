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
            <button class="button primary" type="submit" disabled>Semak pilihan untuk dimuktamadkan</button>
        </form>
    @endif
    @if($bids->isNotEmpty())
        <div class="review-summary-table" role="region" aria-labelledby="review-list-heading" tabindex="0">
            <table>
                <thead><tr>
                    <th scope="col">PTJ</th>
                    <th scope="col" class="numeric">Jumlah Bidaan (RM)</th>
                    <th scope="col">Status Ulasan/ Kuiri</th>
                    <th scope="col">Status Bidaan</th>
                    <th scope="col">Tindakan</th>
                </tr></thead>
                <tbody>
                    @foreach($bids as $bid)
                        @php
                            $discussion = $counts->get($bid->id);
                            $openCount = (int) ($discussion->terbuka ?? 0);
                        @endphp
                        <tr>
                            <th scope="row">
                                <div class="review-list-ptj">
                                    @if(in_array($bid->id, $reviewable, true))
                                        <input form="review-bulk" type="checkbox" name="pilihan[]" value="{{ $bid->id }}:{{ $versions[$bid->id] }}:{{ $bid->semakan }}"
                                            aria-label="Pilih {{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}">
                                    @endif
                                    <span id="review-bid-context-{{ $bid->id }}">{{ $bid->ptj->nama }}
                                        <small>{{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}</small>
                                    </span>
                                </div>
                            </th>
                            <td class="numeric"><x-abm-money :amount="$amounts->get($bid->id)" /></td>
                            <td>
                                @if($discussion)
                                    <a href="{{ route('reviews.threads', $bid->id) }}">{{ $openCount ? $openCount.' terbuka' : 'Semua ditutup' }}</a>
                                @else
                                    Tiada
                                @endif
                            </td>
                            <td><span class="status-pill">{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</span></td>
                            <td><a class="button" href="{{ route('reviews.show', $bid->id) }}" aria-describedby="review-bid-context-{{ $bid->id }}">Buka Semakan</a></td>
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
