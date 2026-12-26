@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Semakan</p>
        <h1>Semakan Bidaan</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('reviews.index') }}" title="Kembali ke Senarai Bidaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai Bidaan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="bid-readiness review-unavailable-panel" aria-labelledby="review-unavailable-heading">
    <h2 id="review-unavailable-heading">Rekod penghantaran tidak dapat disahkan</h2>
    <p>{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }} · Versi {{ $version }}</p>
    <p class="notice error" role="alert">Maklumat kewangan tidak dipaparkan kerana rekod ini tidak dapat disahkan. Rekod asal kekal dan tiada keputusan direkodkan. Hubungi pentadbir untuk semakan.</p>
    <a class="button" href="{{ request()->fullUrl() }}"><x-abm-action-label icon="refresh">Cuba Semula</x-abm-action-label></a>
    @if($comparison ?? false)<a class="button info-action" href="{{ route('reviews.show', $bid->id) }}"><x-abm-action-label icon="folder-open">Buka Semakan Semasa</x-abm-action-label></a>@endif
</section>
@endsection
