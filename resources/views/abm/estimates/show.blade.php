@extends('abm.layout')
@section('title', 'OS'.$os->kod_objek.' — '.$os->butiran_perbelanjaan)
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p><h1>OS{{ $os->kod_objek }} — {{ $os->label() }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('bids.show',$bid->id) }}" title="Kembali ke Senarai Anggaran"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai Anggaran</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
<dl class="bid-context-facts estimate-context-facts">
<div><dt>Kitaran ABM</dt><dd>{{ $bid->kitaran->tahun }}</dd></div><div><dt>PTJ</dt><dd>{{ $bid->ptj->nama }}</dd></div>
<div><dt>Aktiviti Kewangan</dt><dd>{{ $bid->aktivitiKewangan->nama }}</dd></div><div><dt>Status Bidaan</dt><dd>{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</dd></div>
</dl>
@include('abm.estimates.navigation')
@if($editorAvailable)<p class="notice">Sediakan Butiran Anggaran melalui jadual draf.</p><a class="button primary" href="{{ route('estimates.editor',[$bid->id,$estimate->id]) }}" title="Buka Jadual Butiran"><x-abm-action-label icon="folder-open" :compact="true">Buka Jadual Butiran</x-abm-action-label></a>@else<p class="notice">Penyediaan butiran OS ini belum dibuka.</p>@endif
@if(! $open)<p class="small">Tiada Fasa dibuka dalam tempoh. Rekod tersimpan boleh dilihat mengikut skop akses anda.</p>@endif
@if(! $bid->diaktifkan)<p class="small">Bidaan belum aktif.</p>@endif
@if($mystepSummary !== null)
    @include('abm.estimates.mystep-summary', ['summary' => $mystepSummary])
@elseif($rentalSummary !== null)
    @include('abm.estimates.grouped-budget-summary', ['summary' => $rentalSummary])
@elseif($expenseSummary !== null)
    @include('abm.estimates.grouped-budget-summary', ['summary' => $expenseSummary])
@elseif($overtimeSummary !== null)
    @include('abm.estimates.overtime-summary', ['summary' => $overtimeSummary])
@else
<div class="bid-section-heading"><h2>Senarai Butiran Anggaran</h2><p class="small">{{ $sources->total() }} rekod dalam skop anda</p></div>
@if($sources->isEmpty())
<section class="empty-state"><h2>Tiada Butiran Anggaran dalam skop anda.</h2><p>Butiran yang telah disimpan akan dipaparkan di sini.</p></section>
@else
<div class="data-table estimate-sources"><table><caption class="sr-only">Butiran Anggaran OS{{ $os->kod_objek }} dalam skop akses anda</caption><thead><tr><th scope="col">Rujukan Butiran</th><th scope="col">Tempat Bertugas</th><th scope="col">Disimpan Pada</th></tr></thead><tbody>
@foreach($sources as $source)<tr><td data-label="Rujukan Butiran">Butiran #{{ $source->id }}</td><td data-label="Tempat Bertugas">{{ $source->tempatBertugas->nama }}</td><td data-label="Disimpan Pada">{{ $source->updated_at?->timezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}</td></tr>@endforeach
</tbody></table></div>
@endif
@if($sources->hasPages())<nav class="pagination" aria-label="Halaman Butiran"><span>Halaman {{ $sources->currentPage() }} daripada {{ $sources->lastPage() }}</span><div>@if($sources->previousPageUrl())<a href="{{ $sources->previousPageUrl() }}">Sebelumnya</a>@endif @if($sources->nextPageUrl())<a href="{{ $sources->nextPageUrl() }}">Seterusnya</a>@endif</div></nav>@endif

@endif

@include('abm.estimates.estimate-history')

@endsection
