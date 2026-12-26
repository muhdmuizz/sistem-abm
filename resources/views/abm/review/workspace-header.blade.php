<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Semakan</p>
        <h1>Semakan Bidaan</h1>
        <p class="intro">Semak butiran, ulasan dan keputusan bidaan.</p>
    </x-slot:heading>
    <x-slot:navigation>
        @if($reviewer || $canReopen)
        <a class="button subtle return-action" href="{{ route('reviews.index') }}" title="Kembali ke Senarai Bidaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai Bidaan</x-abm-action-label></a>
    @else
        <a class="button subtle return-action" href="{{ route('bids.show', $bid->id) }}" title="Kembali ke Bidaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Bidaan</x-abm-action-label></a>
    @endif
    </x-slot:navigation>
</x-abm-page-header>
<dl class="bid-context-facts review-workspace-facts">
    <div><dt>PTJ</dt><dd>{{ $bid->ptj->nama }}</dd></div>
    <div><dt>Aktiviti Kewangan</dt><dd>{{ $bid->aktivitiKewangan->nama }}</dd></div>
    <div><dt>Kitaran</dt><dd>{{ $bid->kitaran->tahun }}</dd></div>
    @php($submittedAt = \Carbon\CarbonImmutable::parse($submission->dihantar_pada)->setTimezone('Asia/Kuala_Lumpur'))
    <div>
        <dt>Versi</dt>
        <dd>Versi {{ $version }} - Tarikh Hantar <time datetime="{{ $submittedAt->toDateString() }}">{{ $submittedAt->format('d/m/Y') }}</time></dd>
    </div>
    <div><dt>Status Bidaan</dt><dd><span class="status-pill">{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</span></dd></div>
    @if($total !== null)
        <div><dt>{{ isset($currentTotal) ? 'Jumlah Dihantar' : 'Jumlah Bidaan' }}</dt><dd class="review-numeric"><x-abm-money :amount="$total" /></dd></div>
        @if(isset($currentTotal))<div><dt>Jumlah Semasa</dt><dd class="review-numeric"><x-abm-money :amount="$currentTotal" /></dd></div>@endif
    @endif
</dl>
