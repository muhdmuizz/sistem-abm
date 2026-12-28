@extends('abm.layout')
@section('title', 'Pengurusan Aktiviti Kewangan')
@section('page-variant', 'index')
@section('content')
<link rel="stylesheet" href="{{ asset('permissions.css').'?v=208' }}">
<script src="{{ asset('permissions.js').'?v=208' }}" defer></script>
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Pentadbiran</p>
        <h1>Pengurusan Aktiviti Kewangan</h1>
        <p class="intro">Tentukan Bidaan dan OS yang boleh disediakan oleh setiap PTJ.</p>
    </x-slot:heading>
</x-abm-page-header>
<div class="permission-index">
    <p class="notice"><strong>Tetapan Asas Kategori PTJ</strong> digunakan secara lalai. Urus Tetapan Individu PTJ atau Tempat Bertugas hanya untuk pengecualian dan sekatan tambahan.</p>
    <form class="search-form permission-search-form" method="get" action="{{ route('permissions.index') }}" role="search" data-permission-search>
        <label for="permission-search">Cari PTJ atau Tempat Bertugas</label>
        <div class="inline-controls">
            <x-abm-reference-search id="permission-search" :value="$search" placeholder="Nama atau kod PTJ" :clearable="true"/>
            <button class="button" type="submit" data-permission-search-submit title="Cari"><x-abm-action-label icon="search" :compact="true">Cari</x-abm-action-label></button>
            <a class="button subtle filter-reset" href="{{ route('permissions.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
        </div>
    </form>
    <p class="small permission-search-feedback" data-permission-search-progress role="status" hidden>Mengemas kini senarai.</p>
    <div class="notice error permission-search-feedback" data-permission-search-error role="alert" hidden>
        <p>Carian gagal. Senarai terdahulu masih dipaparkan.</p>
        <button type="button" class="button" data-permission-search-retry><x-abm-action-label icon="refresh">Cuba Semula</x-abm-action-label></button>
    </div>
    <p class="sr-only" data-permission-search-status role="status"></p>
    <div id="permission-results" data-live-filter-results>
        <p class="small permission-result-count" data-live-filter-count>{{ $ptjs->total() }} PTJ</p>
        @foreach($categories as $key => $label)
            @php
                $group = $ptjs->getCollection()->where('kategori', $label);
            @endphp
            @if($search === '' || $group->isNotEmpty())
                <section class="permission-category" data-permission-category="{{ $key }}">
                    <div class="permission-category-heading">
                        <h2>{{ $label }}</h2>
                        <a class="button info-action" href="{{ route('permissions.edit', ['kategori', $key]) }}" aria-label="Tetapan Asas Kategori PTJ: {{ $label }}" title="Tetapan Asas Kategori PTJ: {{ $label }}"><x-abm-action-label icon="settings">Tetapan Asas Kategori PTJ</x-abm-action-label></a>
                    </div>
                    @if($group->isNotEmpty())
                        <div class="data-table permission-hierarchy-table">
                            <table>
                                <colgroup><col class="permission-col-name"><col class="permission-col-state"><col class="permission-col-action"></colgroup>
                                <thead><tr><th scope="col">PTJ / Tempat Bertugas</th><th scope="col">Tetapan</th><th scope="col" class="abm-action-heading">Tindakan</th></tr></thead>
                                @foreach($group as $ptj)
                                    @php
                                        $places = $placesByPtj->get($ptj->id, collect());
                                        $count = ($overrides[$ptj->id] ?? collect())->count();
                                        $matchingPlaces = $search !== '' ? $places->filter(fn ($place) => mb_stripos($place->nama, $search) !== false) : collect();
                                        $showPlaces = $matchingPlaces->isNotEmpty() ? $matchingPlaces : $places;
                                    @endphp
                                    <tbody class="permission-ptj-group">
                                    <tr data-permission-ptj="{{ $ptj->id }}" class="permission-ptj-row">
                                        <td data-label="PTJ / Tempat Bertugas"><span data-permission-match>{{ $ptj->nama }}</span> <span class="small" data-permission-match>{{ $ptj->kod_ptj }}</span></td>
                                        <td data-label="Tetapan">{{ $count ? $count.' tetapan khusus' : 'Ikut Tetapan Kategori' }}</td>
                                        <td class="abm-action-cell" data-label="Tindakan"><x-abm-reference-row-action :href="route('permissions.edit', ['ptj', $ptj->id])" :label="'Urus akses '.$ptj->nama" tip="Tetapan Individu PTJ"/></td>
                                    </tr>
                                    @if($places->isNotEmpty())
                                        <tr class="permission-workplace-row">
                                            <td colspan="3">
                                                <details class="scope-details permission-tree" @if($matchingPlaces->isNotEmpty()) open @endif>
                                                    <summary>Tempat Bertugas <span class="small">{{ $showPlaces->count() }}{{ $showPlaces->count() !== $places->count() ? ' / '.$places->count() : '' }}</span></summary>
                                                    <ul class="permission-children">
                                                        @foreach($showPlaces as $place)
                                                            <li>
                                                                <span class="permission-child-name" data-permission-match>{{ $place->nama }}</span>
                                                                <span class="permission-child-state small">{{ ($placeCounts[$place->id] ?? 0) ? $placeCounts[$place->id].' tetapan khusus' : 'Ikut Tetapan PTJ' }}</span>
                                                                <span class="permission-child-action"><x-abm-reference-row-action :href="route('permissions.edit', ['tempat', $place->id])" :label="'Urus akses '.$place->nama" tip="Tetapan Tempat Bertugas"/></span>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            </td>
                                        </tr>
                                    @endif
                                    </tbody>
                                @endforeach
                            </table>
                        </div>
                    @elseif($search === '')
                        <p class="small permission-category-note">PTJ kategori ini pada halaman lain.</p>
                    @endif
                </section>
            @endif
        @endforeach
        @if($ptjs->isEmpty())
            <div class="notice permission-empty"><p>Tiada PTJ atau Tempat Bertugas ditemui.</p><a href="{{ route('permissions.index') }}">Set Semula carian</a></div>
        @elseif($ptjs->hasPages())
            <div class="pagination"><span>Halaman {{ $ptjs->currentPage() }} daripada {{ $ptjs->lastPage() }}</span><div>@if($ptjs->previousPageUrl())<a href="{{ $ptjs->previousPageUrl() }}">Sebelumnya</a>@endif @if($ptjs->nextPageUrl())<a href="{{ $ptjs->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
        @endif
    </div>
</div>
@endsection
