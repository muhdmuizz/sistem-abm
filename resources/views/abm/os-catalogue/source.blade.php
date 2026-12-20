@extends('abm.layout')
@section('title', 'Rujukan OS'.$os->kod_objek)
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">Pentadbiran/ Rujukan OS</p><h1>OS{{ $os->kod_objek }} · {{ $os->butiran_perbelanjaan }}</h1></div>
    <a class="button" href="{{ route('references', ['section' => 'os'] + $context) }}">Kembali ke OS</a>
</div>
<p class="notice">Paparan baca sahaja. Sumber ini tidak boleh diterbitkan sebagai kadar baharu di sini. Nilai kosong bukan RM0; masukkan kadar dalam Jadual Butiran jika peraturan OS menetapkannya.</p>
<form class="search-form review-filter-toolbar os-reference-filters" method="get" action="{{ route('os-catalogue.source', $os) }}">
    @foreach($context as $key => $value)<input type="hidden" name="senarai[{{ $key }}]" value="{{ $value }}">@endforeach
    <label for="os-source">Sumber
        <select id="os-source" name="sumber">
            @foreach($sources as $key => [$label])<option value="{{ $key }}" @selected($selected === $key)>{{ $label }}</option>@endforeach
        </select>
    </label>
    @if($rows !== null)
        <label for="os-source-query">Cari dalam sumber
            <input id="os-source-query" type="search" name="q" value="{{ $search }}" maxlength="255">
        </label>
    @endif
    <button class="button" type="submit">Papar</button>
</form>
<h2>{{ $sourceTitle }}</h2>
@if($rows !== null)
    <p class="small">{{ number_format($rows->total()) }} rekod sumber</p>
    <div class="data-table" role="region" aria-label="{{ $sourceTitle }}" tabindex="0">
        <table>
            <caption class="sr-only">{{ $sourceTitle }}</caption>
            <thead><tr>@foreach($headers as $header)<th scope="col" @class(['numeric' => str_contains($header, '(RM') || in_array($header, ['GAJI MINIMUM', 'GAJI MAKSIMUM', 'GAJI MEDIAN', 'KGT'], true)])>{{ $header }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>@foreach($row as $cell)<td data-label="{{ $headers[$loop->index] }}" @class(['numeric' => str_contains($headers[$loop->index], '(RM') || in_array($headers[$loop->index], ['GAJI MINIMUM', 'GAJI MAKSIMUM', 'GAJI MEDIAN', 'KGT'], true)])>{{ $cell === null || $cell === '' ? '—' : $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td class="table-empty" colspan="{{ count($headers) }}">Tiada rekod sumber sepadan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-abm-compact-pager :paginator="$rows"/>
@else
    <section class="data-table" aria-label="{{ $sourceTitle }}">{!! $article !!}</section>
@endif
@endsection
