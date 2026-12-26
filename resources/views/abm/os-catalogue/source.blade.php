@extends('abm.layout')
@section('title', 'Rujukan OS'.$os->kod_objek)
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>OS{{ $os->kod_objek }} · {{ $os->label() }}</h1>
        <p class="intro">Semak sumber asal bagi objek perbelanjaan.</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => 'os'] + $context) }}" title="Kembali ke OS"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke OS</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<p class="notice">Paparan baca sahaja bagi sumber asal.
    @if(\App\Services\RujukanKadarUmum::supports($os) || \App\Services\RujukanKadarBerkongsi::family($os) !== null)
        Pilih Kitaran aktif dalam <a href="{{ route('os-rates.index', ['os' => $os->id, 'senarai' => $context]) }}">Kadar Rujukan</a> untuk membuat pindaan.
    @else
        Pindaan kadar belum tersedia untuk OS ini.
    @endif
    Nilai kosong bukan RM0; masukkan kadar dalam Jadual Butiran jika peraturan OS menetapkannya.
</p>
<form class="search-form review-filter-toolbar os-reference-filters" method="get" action="{{ route('os-catalogue.source', $os) }}">
    @foreach($context as $key => $value)<input type="hidden" name="senarai[{{ $key }}]" value="{{ $value }}">@endforeach
    <label for="os-source">Sumber
        <select id="os-source" name="sumber">
            @foreach($sources as $key => [$label])<option value="{{ $key }}" @selected($selected === $key)>{{ $label }}</option>@endforeach
        </select>
    </label>
    @if($rows !== null)
        <label for="os-source-query">Cari dalam sumber
            <x-abm-reference-search id="os-source-query" :value="$search" placeholder="Kategori, gred atau nilai"/>
        </label>
    @endif
    <button class="button" type="submit" title="Papar"><x-abm-action-label icon="eye" :compact="true">Papar</x-abm-action-label></button>
    @if($search !== '')
        <a class="button subtle filter-reset" href="{{ route('os-catalogue.source', [$os, 'sumber' => $selected, 'senarai' => $context]) }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
    @endif
</form>
<h2>{{ $sourceTitle }}</h2>
@if($rows !== null)
    <p class="small">{{ number_format($rows->total()) }} rekod sumber</p>
    <div class="data-table reference-source-table" role="region" aria-label="{{ $sourceTitle }}" tabindex="0">
        <table>
            <caption class="sr-only">{{ $sourceTitle }}</caption>
            <thead><tr>@foreach($headers as $header)<th scope="col" @class(['numeric' => \App\Services\PaparanSumberOs::ialahWang($header)])>{{ \App\Services\PaparanSumberOs::tajuk($header) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>@foreach($row as $cell)<td data-label="{{ \App\Services\PaparanSumberOs::tajuk($headers[$loop->index]) }}" @class(['numeric' => \App\Services\PaparanSumberOs::ialahWang($headers[$loop->index])])>{{ $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td class="table-empty" colspan="{{ count($headers) }}">Tiada rekod sumber sepadan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-abm-compact-pager :paginator="$rows"/>
@else
    <section class="data-table reference-source-article" aria-label="{{ $sourceTitle }}">{!! str_replace(['<table>', '</table>'], ['<div class="reference-source-table-scroll" role="region" aria-label="Jadual sumber rujukan" tabindex="0"><table>', '</table></div>'], $article) !!}</section>
@endif
@endsection
