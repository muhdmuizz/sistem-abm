<section id="butiran-terpilih" class="abm-nested-section" aria-labelledby="review-source-heading">
    <div class="bid-readiness-heading abm-section-heading">
        <h3 id="review-source-heading">Butiran #{{ $row['id'] }} · {{ $row['workplace'] }}</h3>
        <a class="button return-action" href="{{ route('reviews.show', $pageParams) }}#butiran-anggaran" title="Tutup butiran"><x-abm-action-label icon="x" :compact="true">Tutup butiran</x-abm-action-label></a>
    </div>

    @foreach($row['source']['hasil'] as $result)
        @php
            $component = collect($row['source']['data_sumber']['komponen'] ?? [])
                ->firstWhere('id', $result['data_output']['komponen_id'] ?? null);
            $output = $result['data_output'];
            $sourceFields = $row['source']['data_sumber'];
            // OS14000 canonical monthly days is already displayed with its source fields.
            // Keep the derived value for legacy frequency × days rows, or if values differ.
            if ($detail['code'] === '14000'
                && ! filled($sourceFields['bil_hari'] ?? null)
                && is_numeric($sourceFields['kekerapan'] ?? null)
                && is_numeric($output['bil_hari_sebulan'] ?? null)
                && \Brick\Math\BigDecimal::of($sourceFields['kekerapan'])->isEqualTo($output['bil_hari_sebulan'])) {
                unset($output['bil_hari_sebulan']);
            }
        @endphp
        <p><strong>{{ ($component['kategori2'] ?? $component['kategori1'] ?? null) ?: 'Amaun Rasmi' }}</strong>
            <x-abm-money class="review-numeric" :amount="$result['amaun']" /></p>
        @include('abm.review.snapshot-fields', ['fields' => $output])
    @endforeach
    @include('abm.review.snapshot-fields', ['fields' => $row['source']['data_sumber']])
</section>
