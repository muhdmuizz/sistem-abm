<section aria-labelledby="rumusan-anggaran-title">
    <div class="bid-section-heading">
        <h2 id="rumusan-anggaran-title">Rumusan Anggaran</h2>
        <p class="small">Orang-bulan = bilangan orang × bilangan bulan.</p>
    </div>
    @if($summary['incomplete'])
        <p class="notice">{{ $summary['incomplete'] }} butiran belum lengkap tidak dimasukkan dalam jumlah.
            Semak dalam Jadual Butiran.</p>
    @endif
    @if(!$summary['rows'])
        <div class="empty-state">
            <h3>Tiada butiran lengkap untuk dirumuskan.</h3>
        </div>
    @else
        <div class="data-table review-summary-table" tabindex="0" role="region" aria-label="Jadual Rumusan Anggaran MySTEP">
            <table>
                <caption class="sr-only">Anggaran MySTEP mengikut kategori dan taraf akademik</caption>
                <thead><tr>
                    <th scope="col">Kategori MySTEP</th>
                    <th scope="col">Taraf Akademik</th>
                    <th scope="col" class="numeric">Orang-Bulan</th>
                    <th scope="col" class="numeric">Subtotal (RM)</th>
                </tr></thead>
                <tbody>
                @foreach($summary['rows'] as $group)
                    <tr>
                        <td>{{ $group['category'] }}</td>
                        <th scope="row">{{ $group['qualification'] }}</th>
                        <td class="numeric">{{ $group['person_months'] }}</td>
                        <td class="numeric"><x-abm-money :amount="$group['amount']" /></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr>
                    <th colspan="2" scope="row">Jumlah Anggaran (RM)</th>
                    <td class="numeric">{{ $summary['person_months'] }}</td>
                    <td class="numeric"><x-abm-money :amount="$summary['total']" /></td>
                </tr></tfoot>
            </table>
        </div>
    @endif
</section>
