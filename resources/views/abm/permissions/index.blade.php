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
<p class="notice"><strong>Mulakan dengan Tetapan Asas Kategori PTJ.</strong> Ubah Tetapan Individu PTJ hanya apabila ada pengecualian. Buka Tempat Bertugas untuk sekatan tambahan bagi sektor atau sekolah bukan PTJ.</p>
<form class="search-form" method="get" data-live-filter="permission-results"><label for="permission-search">Cari PTJ atau Tempat Bertugas</label><div class="inline-controls"><x-abm-reference-search id="permission-search" :value="$search" placeholder="Nama, kod PTJ atau Tempat Bertugas"/><button class="button" type="submit" data-live-filter-submit title="Cari"><x-abm-action-label icon="search" :compact="true">Cari</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('permissions.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a></div></form>
<div id="permission-results" data-live-filter-results>
<p class="small" data-live-filter-count>{{ $ptjs->total() }} PTJ</p>
@foreach($categories as $key => $label)
@php
    $group = $ptjs->getCollection()->where('kategori', $label);
@endphp
@if($search === '' || $group->isNotEmpty())
<section class="section permission-category" data-permission-category="{{ $key }}">
    <div class="page-heading">
        <h2>{{ $label }}</h2>
        <a class="button" href="{{ route('permissions.edit', ['kategori', $key]) }}" title="Tetapan Asas Kategori PTJ: {{ $label }}"><x-abm-action-label icon="settings">Tetapan Asas Kategori PTJ</x-abm-action-label></a>
    </div>
    @if($group->isNotEmpty())
    <div class="data-table"><table><thead><tr><th>PTJ / Tempat Bertugas</th><th>Tetapan</th><th class="abm-action-heading">Tindakan</th></tr></thead><tbody>
    @foreach($group as $ptj)
    @php
        $places = $placesByPtj->get($ptj->id, collect());
        $count = ($overrides[$ptj->id] ?? collect())->count();
        $matchingPlaces = $search !== '' ? $places->filter(fn ($place) => mb_stripos($place->nama, $search) !== false) : collect();
        $showPlaces = $matchingPlaces->isNotEmpty() ? $matchingPlaces : $places;
    @endphp
    <tr data-permission-ptj="{{ $ptj->id }}">
        <td data-label="PTJ / Tempat Bertugas">
            <div>{{ $ptj->nama }} <span class="small">{{ $ptj->kod_ptj }}</span></div>
            @if($places->isNotEmpty())
            <details class="scope-details permission-tree" @if($matchingPlaces->isNotEmpty()) open @endif>
                <summary>Tempat Bertugas <span class="small">{{ $showPlaces->count() }}{{ $showPlaces->count() !== $places->count() ? ' / '.$places->count() : '' }}</span></summary>
                <ul class="permission-children">
                    @foreach($showPlaces as $place)
                    <li><div><span>{{ $place->nama }}</span><span class="small">{{ ($placeCounts[$place->id] ?? 0) ? $placeCounts[$place->id].' tetapan khusus' : 'Ikut Tetapan PTJ' }}</span></div>
                        <a class="button icon-button" href="{{ route('permissions.edit', ['tempat', $place->id]) }}" aria-label="Urus akses {{ $place->nama }}" title="Urus akses"><x-abm-icon name="pencil"/></a></li>
                    @endforeach
                </ul>
            </details>
            @endif
        </td>
        <td data-label="Tetapan">{{ $count ? $count.' tetapan khusus' : 'Ikut Tetapan Kategori' }}</td>
        <td class="abm-action-cell" data-label="Tindakan"><a class="button icon-button" href="{{ route('permissions.edit', ['ptj', $ptj->id]) }}" aria-label="Urus akses {{ $ptj->nama }}" title="Tetapan Individu PTJ"><x-abm-icon name="pencil"/></a></td>
    </tr>
    @endforeach
    </tbody></table></div>
    @elseif($search === '')
    <p class="small">Tiada PTJ kategori ini pada halaman semasa.</p>
    @endif
</section>
@endif
@endforeach
@if($ptjs->isEmpty())<p class="notice">Tiada PTJ atau Tempat Bertugas ditemui.</p>@endif
<div class="pagination"><span>Halaman {{ $ptjs->currentPage() }} daripada {{ $ptjs->lastPage() }}</span><div>@if($ptjs->previousPageUrl())<a href="{{ $ptjs->previousPageUrl() }}">Sebelumnya</a>@endif @if($ptjs->nextPageUrl())<a href="{{ $ptjs->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
</div>
@endsection
