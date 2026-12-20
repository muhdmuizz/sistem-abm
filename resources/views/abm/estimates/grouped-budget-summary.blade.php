<section aria-labelledby="rumusan-anggaran-title">
    <div class="bid-section-heading">
        <h2 id="rumusan-anggaran-title">Rumusan Anggaran</h2>
    </div>
    @if($summary['incomplete'])
        <p class="notice">{{ $summary['incomplete'] }} butiran belum lengkap tidak dimasukkan dalam jumlah.
            Semak dalam Jadual Butiran.</p>
    @endif
    @if(!$summary['rows'])
        <div class="empty-state"><h3>Tiada butiran lengkap untuk dirumuskan.</h3></div>
    @else
        <div class="data-table review-summary-table" tabindex="0" role="region" aria-label="Jadual Rumusan Anggaran">
            <table>
                <caption class="sr-only">Anggaran mengikut {{ $summary['first_label'] }} dan {{ $summary['second_label'] }}</caption>
                <thead><tr>
                    <th scope="col">{{ $summary['first_label'] }}</th>
                    <th scope="col">{{ $summary['second_label'] }}</th>
                    <th scope="col" class="numeric">Bil. Butiran</th>
                    <th scope="col" class="numeric">Subtotal (RM)</th>
                </tr></thead>
                <tbody>
                @foreach($summary['rows'] as $group)
                    <tr>
                        <td>{{ $group['first'] }}</td>
                        <th scope="row">{{ $group['second'] }}</th>
                        <td class="numeric">{{ number_format($group['count']) }}</td>
                        <td class="numeric"><x-abm-money :amount="$group['amount']" /></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr>
                    <th scope="row" colspan="2">Jumlah Anggaran (RM)</th>
                    <td class="numeric">{{ number_format($summary['complete']) }}</td>
                    <td class="numeric"><x-abm-money :amount="$summary['total']" /></td>
                </tr></tfoot>
            </table>
        </div>
    @endif
</section>
