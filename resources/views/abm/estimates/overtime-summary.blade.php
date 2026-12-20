<section aria-labelledby="rumusan-anggaran-title">
    <div class="bid-section-heading"><h2 id="rumusan-anggaran-title">Rumusan Anggaran</h2></div>
    @if($summary['incomplete'])
        <p class="notice">{{ $summary['incomplete'] }} butiran belum lengkap tidak dimasukkan dalam jumlah.
            Semak dalam Jadual Butiran.</p>
    @endif
    @if($summary['officers'] === 0)
        <div class="empty-state"><h3>Tiada butiran lengkap untuk dirumuskan.</h3></div>
    @else
        <dl class="bid-context-facts estimate-context-facts">
            <div><dt>Bil. Pegawai</dt><dd>{{ number_format($summary['officers']) }}</dd></div>
            <div><dt>Bil. Jam</dt><dd>{{ $summary['hours'] }}</dd></div>
            <div><dt>Jumlah Anggaran (RM)</dt><dd><x-abm-money :amount="$summary['total']" /></dd></div>
        </dl>
        <p class="small">Bil. Pegawai dikira berdasarkan nama dan tempat bertugas. Bil. Jam ialah jumlah jam setahun.</p>
    @endif
</section>
