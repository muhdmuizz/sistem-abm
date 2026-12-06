@php
    $threadKey = ($anchorEstimate ?? 0).':'.($anchorSource ?? 0);
    $openThreads = $threadCounts->get($threadKey)->jumlah ?? 0;
    $anchorParams = array_filter(['bid' => $bid->id, 'anggaran' => $anchorEstimate, 'butiran' => $anchorSource]);
    $preview = $threadCounts->get($threadKey)->latest ?? null;
@endphp
@if($preview)
    <a href="{{ request()->fullUrlWithQuery(['thread' => $preview, 'mesej' => null]) }}#thread-heading">{{ $openThreads }} Ulasan/ Kuiri terbuka</a>
@elseif($canWriteThread)
    <a href="{{ route('reviews.threads', $anchorParams + ['baharu' => 1]) }}#thread-baharu">Mulakan Ulasan/ Kuiri</a>
@endif
