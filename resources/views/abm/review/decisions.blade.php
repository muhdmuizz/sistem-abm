<section class="bid-readiness" aria-labelledby="review-decision-heading">
    <h2 id="review-decision-heading">Keputusan Bidaan</h2>
    @include('abm.review.history')
    @if((int) $version === (int) $latestVersion)
        @if($reviewer && $bid->status->value === 'dalam_semakan' && ! $reviewOpen)
            <p>Semakan rasmi tersedia selepas Fasa ditutup.</p>
        @elseif($reviewer && $bid->status->value === 'dalam_semakan')
            @include('abm.review.decision-form', ['action' => 'pulang', 'label' => 'Kembalikan untuk Pembetulan'])
            @if($reviewer === \App\Enums\Peranan::KetuaBidaan)
                @if($openDiscussionCount > 0)
                    <button class="button positive-action" type="button" disabled aria-describedby="finalisation-blocker"><x-abm-action-label icon="shield-check">Muktamadkan Bidaan</x-abm-action-label></button>
                    <p class="notice" id="finalisation-blocker">Tutup semua Ulasan/ Kuiri terbuka sebelum memuktamadkan Bidaan.
                        <a href="{{ route('reviews.threads', $bid->id) }}">Lihat Ulasan/ Kuiri</a>
                    </p>
                @else
                    @include('abm.review.decision-form', ['action' => 'muktamad', 'label' => 'Muktamadkan Bidaan'])
                @endif
            @endif
        @elseif($canReopen && $bid->status->value === 'muktamad')
            @include('abm.review.decision-form', ['action' => 'buka', 'label' => 'Buka Semula'])
        @endif
    @endif
</section>
