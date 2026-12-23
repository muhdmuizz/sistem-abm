<section id="butiran-terpilih" aria-labelledby="review-source-heading">
    <div class="bid-readiness-heading">
        <h3 id="review-source-heading">Butiran #{{ $row['id'] }} · {{ $row['workplace'] }}</h3>
        <a class="button return-action" href="{{ route('reviews.show', $pageParams) }}#butiran-anggaran" title="Tutup butiran"><x-abm-action-label icon="x" :compact="true">Tutup butiran</x-abm-action-label></a>
    </div>

    @foreach($row['source']['hasil'] as $result)
        @php
            $component = collect($row['source']['data_sumber']['komponen'] ?? [])
                ->firstWhere('id', $result['data_output']['komponen_id'] ?? null);
        @endphp
        <p><strong>{{ ($component['kategori2'] ?? $component['kategori1'] ?? null) ?: 'Amaun Rasmi' }}</strong>
            <x-abm-money class="review-numeric" :amount="$result['amaun']" /></p>
        @include('abm.review.snapshot-fields', ['fields' => $result['data_output']])
    @endforeach
    @include('abm.review.snapshot-fields', ['fields' => $row['source']['data_sumber']])
</section>
