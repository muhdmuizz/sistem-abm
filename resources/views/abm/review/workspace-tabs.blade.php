<nav aria-label="Ruang semakan" class="review-workspace-tabs">
    @if($reviewer || $canReopen)
        @if($reviewTab === 'financial')
            <a aria-current="page" href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}">Butiran Anggaran</a>
        @else
            <a href="{{ route('reviews.show', array_filter(['bid' => $bid->id,
                'versi' => $filters['kembali_versi'] ?? null, 'anggaran' => $filters['kembali_os'] ?? null])) }}{{ isset($filters['kembali_os']) ? '#butiran-anggaran' : '' }}">Butiran Anggaran</a>
        @endif
    @endif
    @if($reviewTab === 'discussion')
        <a aria-current="page" href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}">Ulasan/ Kuiri</a>
    @else
        <a href="{{ route('reviews.threads', array_filter(['bid' => $bid->id, 'kembali_versi' => $version,
            'kembali_os' => $detail['id'] ?? null])) }}">Ulasan/ Kuiri</a>
    @endif
    @if($openDiscussionCount > 0)
        <span class="status-pill">{{ $openDiscussionCount }} terbuka</span>
    @endif
</nav>
