@extends('abm.layout')
@section('title', 'Pengurusan Aktiviti Kewangan')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Pentadbiran</p>
        <h1>Pengurusan Aktiviti Kewangan</h1>
        <p class="intro">Tentukan Bidaan dan OS yang boleh disediakan oleh setiap PTJ.</p>
    </x-slot:heading>
</x-abm-page-header>
<section class="section"><h2>1. Tetapan Asas Kategori PTJ</h2><p class="small">Mulakan di sini. Tetapkan aktiviti dan OS yang biasanya diperlukan oleh semua PTJ dalam sesuatu kategori.</p><div class="category-links">
@foreach($categories as $key => $label)<a class="button" href="{{ route('permissions.edit', ['kategori', $key]) }}">{{ $label }}<x-abm-icon name="chevron"/></a>@endforeach
</div></section>
<section class="section"><h2>2. Tetapan Individu PTJ</h2><p class="small">Urus PTJ tertentu hanya jika keperluannya berbeza daripada kategori. Untuk sekatan sektor atau sekolah bukan PTJ, buka PTJ tersebut dan pilih Tetapan Tempat Bertugas.</p>
<form class="search-form" method="get" data-live-filter="permission-results"><label for="permission-search">Cari nama atau kod PTJ</label><div class="inline-controls"><x-abm-reference-search id="permission-search" :value="$search" placeholder="Nama atau kod PTJ"/><button class="button" type="submit" data-live-filter-submit title="Cari"><x-abm-action-label icon="search" :compact="true">Cari</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('permissions.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a></div></form>
<div id="permission-results" data-live-filter-results>
<p class="small" data-live-filter-count>{{ $ptjs->total() }} PTJ</p>
<div class="data-table"><table><thead><tr><th>PTJ</th><th>Kategori</th><th>Tetapan</th><th class="abm-action-heading">Tindakan</th></tr></thead><tbody>
@forelse($ptjs as $ptj)<tr><td data-label="PTJ"><div>{{ $ptj->nama }}<br><span class="small">{{ $ptj->kod_ptj }}</span></div></td><td data-label="Kategori">{{ $ptj->kategori }}</td>
<td data-label="Tetapan">@php($count = ($overrides[$ptj->id] ?? collect())->count()){{ $count ? $count.' tetapan khusus' : 'Ikut Tetapan Kategori' }}</td>
<td class="abm-action-cell" data-label="Tindakan"><a class="button icon-button" href="{{ route('permissions.edit', ['ptj', $ptj->id]) }}" aria-label="Urus akses {{ $ptj->nama }}" title="Urus akses"><x-abm-icon name="pencil"/></a></td></tr>
@empty<tr><td colspan="4">Tiada PTJ ditemui.</td></tr>@endforelse
</tbody></table></div>
<div class="pagination"><span>Halaman {{ $ptjs->currentPage() }} daripada {{ $ptjs->lastPage() }}</span><div>@if($ptjs->previousPageUrl())<a href="{{ $ptjs->previousPageUrl() }}">Sebelumnya</a>@endif @if($ptjs->nextPageUrl())<a href="{{ $ptjs->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
</div>
</section>
@endsection
