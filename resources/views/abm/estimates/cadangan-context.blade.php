<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p>
        <h1>{{ $title }}</h1>
        <p class="intro">Urus cadangan rujukan bagi anggaran ini.</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('estimates.editor', [$bid->id, $estimate->id]) }}" title="Kembali ke Jadual"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Jadual</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($canCreate)
    <nav class="proposal-nav" aria-label="Ruang cadangan item">
        <a href="{{ route('estimates.item-proposals', [$bid->id, $estimate->id]) }}" @if(!$tracking) aria-current="page" @endif>Cadangan Item Baharu</a>
        <a href="{{ route('estimates.item-proposals.mine', [$bid->id, $estimate->id]) }}" @if($tracking) aria-current="page" @endif>Cadangan Saya</a>
    </nav>
@endif

<section class="form-section proposal-context" aria-labelledby="proposal-context">
    <h2 id="proposal-context">Maklumat Anggaran</h2>
    <dl class="proposal-facts proposal-origin">
        <div><dt>Kitaran ABM</dt><dd>{{ $bid->kitaran->tahun }}</dd></div>
        <div><dt>Aktiviti Kewangan</dt><dd>{{ $bid->aktivitiKewangan->nama }}</dd></div>
        <div><dt>PTJ</dt><dd>{{ $bid->ptj->nama }}</dd></div>
        <div><dt>OS</dt><dd>OS{{ $os->kod_objek }} — {{ $os->label() }}</dd></div>
    </dl>
</section>
