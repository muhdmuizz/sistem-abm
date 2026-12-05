<section id="butiran-anggaran" class="bid-readiness" aria-labelledby="review-detail-heading">
    <h2 id="review-detail-heading">OS{{ $detail['code'] }} — {{ $detail['title'] }}</h2>
    @forelse($detail['sources'] as $source)
        <details class="bid-readiness-details">
            <summary><strong>{{ $detail['workplaceNames'][$source['tempat_bertugas_id']] ?? 'Tempat Bertugas #'.$source['tempat_bertugas_id'] }}</strong> · Butiran #{{ $source['id'] }}</summary>
            @if($source['program_aktiviti_id'])
                <p>Program / Aktiviti #{{ $source['program_aktiviti_id'] }}</p>
            @endif
            <h3>Hasil Pengiraan</h3>
            <ol class="bid-readiness-list">
                @foreach($source['hasil'] as $result)
                    <li>
                        <div>
                            @php
                                $component = collect($source['data_sumber']['komponen'] ?? [])
                                    ->firstWhere('id', $result['data_output']['komponen_id'] ?? null);
                            @endphp
                            @if(count($source['hasil']) > 1)
                                <strong>{{ ($component['kategori2'] ?? $component['kategori1'] ?? null) ?: 'Hasil '.$result['turutan'] }}</strong>
                            @endif
                            @include('abm.review.snapshot-fields', ['fields' => $result['data_output']])
                        </div>
                        <x-abm-money :amount="$result['amaun']" />
                    </li>
                @endforeach
            </ol>
            @include('abm.review.snapshot-fields', ['fields' => $source['data_sumber']])
        </details>
    @empty
        @forelse($detail['payroll'] as $workplace => $draft)
            <details class="bid-readiness-details">
                <summary><strong>{{ $detail['workplaceNames'][$workplace] ?? 'Tempat Bertugas #'.$workplace }}</strong></summary>
                <ul>
                    @foreach($draft['wizard'] ?? [] as $entry)
                        <li>{{ $entry['position'] }} · {{ $entry['vacant'] ? 'Kosong' : ($entry['fields'][0] ?? '—') }}
                            @if(filled($entry['fields'][2] ?? null)) · {{ $entry['fields'][2] }} @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @empty
            <p>Tiada butiran dalam versi penghantaran ini.</p>
        @endforelse
    @endforelse

    @if($detail['sources']->hasPages())
        <nav class="pagination" aria-label="Halaman Butiran Anggaran">
            <span>Halaman {{ $detail['sources']->currentPage() }} daripada {{ $detail['sources']->lastPage() }}</span>
            <div>
                @if($detail['sources']->onFirstPage() === false)
                    <a href="{{ $detail['sources']->previousPageUrl() }}#butiran-anggaran">Sebelumnya</a>
                @endif
                @if($detail['sources']->hasMorePages())
                    <a href="{{ $detail['sources']->nextPageUrl() }}#butiran-anggaran">Seterusnya</a>
                @endif
            </div>
        </nav>
    @endif
</section>
