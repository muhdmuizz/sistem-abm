<section class="bid-readiness" aria-labelledby="review-decision-heading">
    <h2 id="review-decision-heading">Keputusan Bidaan</h2>
    @include('abm.review.history')
    @if((int) $version === (int) $latestVersion)
        @if($reviewer && $bid->status->value === 'dalam_semakan' && ! $reviewOpen)
            <p>Semakan rasmi tersedia selepas Fasa ditutup.</p>
        @elseif($reviewer && $bid->status->value === 'dalam_semakan')
            @include('abm.review.decision-form', ['action' => 'pulang', 'label' => 'Kembalikan untuk Pembetulan'])
            @if($reviewer === \App\Enums\Peranan::KetuaBidaan)
                @include('abm.review.decision-form', ['action' => 'muktamad', 'label' => 'Muktamadkan Bidaan'])
            @endif
        @elseif($canReopen && $bid->status->value === 'muktamad')
            @include('abm.review.decision-form', ['action' => 'buka', 'label' => 'Buka Semula'])
        @endif
    @endif
</section>
