@php
    $threadKey = ($anchorEstimate ?? 0).':'.($anchorSource ?? 0);
    $openThreads = $threadCounts->get($threadKey)->jumlah ?? 0;
    $anchorParams = array_filter(['bid' => $bid->id, 'anggaran' => $anchorEstimate, 'butiran' => $anchorSource]);
    $preview = $threadCounts->get($threadKey)->latest ?? null;
    $anchorId = 'review-thread-'.($anchorEstimate ?? 0).'-'.($anchorSource ?? 0);
    $anchorContext = $anchorSource ? 'Butiran #'.$anchorSource : 'Anggaran OS';
@endphp
@if($preview)
    <span class="review-thread-anchor">
        <x-abm-reference-row-action :href="request()->fullUrlWithQuery(['thread' => $preview, 'mesej' => null]).'#thread-heading'" :label="$openThreads.' Ulasan/ Kuiri terbuka — '.$anchorContext" :tip="$openThreads.' Ulasan/ Kuiri terbuka'" icon="message" :action-id="$anchorId" />
        <span class="status-pill" aria-hidden="true">{{ $openThreads }}</span>
    </span>
@elseif($canWriteThread)
    <x-abm-reference-row-action :href="route('reviews.threads', $anchorParams + ['baharu' => 1]).'#thread-baharu'" :label="'Mulakan Ulasan/ Kuiri — '.$anchorContext" tip="Mulakan Ulasan/ Kuiri" icon="message-plus" variant="primary" :action-id="$anchorId" />
@endif
