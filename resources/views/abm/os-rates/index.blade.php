@extends('abm.layout')
@section('title', 'Kadar Rujukan OS21000')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p>
        <h1 id="os-rates-title">Kadar Rujukan OS21000</h1>
        @if($selectedOs)<p class="intro">{{ $selectedOs->label() }}</p>@endif
    </x-slot:heading>
    <a class="button subtle return-action" href="{{ route('references', ['section' => 'os'] + $catalogueContext) }}" title="Kembali ke OS"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke OS</x-abm-action-label></a>
</x-abm-page-header>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($selectedOs)<p class="small">Rujukan ini dikongsi oleh semua varian OS21000 yang berkenaan.</p>@endif
<form class="search-form review-filter-toolbar os-rate-filters" method="get" action="{{ route('os-rates.index') }}" data-live-filter="os-rate-results" aria-label="Tapis kadar rujukan">
    @if($selectedOs)<input type="hidden" name="os" value="{{ $selectedOs->id }}">@endif
    @foreach($catalogueContext as $field => $value)
        <input type="hidden" name="senarai[{{ $field }}]" value="{{ $value }}">
    @endforeach
    <label for="rates-cycle">Kitaran ABM
        <select name="kitaran" id="rates-cycle" aria-describedby="rates-cycle-help">
            <option value="">Rujukan asal (baca sahaja)</option>
            @foreach($cycles as $entry)
                <option value="{{ $entry->id }}" @selected($cycle?->id === $entry->id)>{{ $entry->tahun }}</option>
            @endforeach
        </select>
    </label>
    @foreach(['kategori' => 'Tuntutan', 'lokasi' => 'Lokasi', 'gred' => 'Gred Sumber'] as $field => $label)
        <label for="rates-{{ $field }}" class="rate-filter-{{ $field }}">{{ $label }}
            <select name="{{ $field }}" id="rates-{{ $field }}">
                <option value="">Semua</option>
                @foreach($options[$field] as $value)
                    <option value="{{ $value }}" @selected(($filters[$field] ?? null) === $value)>{{ $field === 'kategori' ? \App\Services\LabelTuntutanOs21000::display($value) : $value }}</option>
                @endforeach
            </select>
        </label>
    @endforeach
    <button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
    <a class="button subtle" href="{{ route('os-rates.index', $osContext) }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
</form>
<div id="os-rate-results" data-live-filter-results>
    @if(!$cycle)
        <p class="notice" id="rates-cycle-help">
            @if($cycles->isEmpty())
                Tiada Kitaran ABM tersedia untuk pindaan. Rujukan asal kekal baca sahaja.
            @else
                Pilih Kitaran ABM untuk meminda kadar. Superadmin boleh meminda kadar sumber, menyemak impak dan menerbitkannya. Gred tanpa padanan kekal tanpa kelayakan baharu.
            @endif
        </p>
    @elseif(!$canEdit)
        <p class="notice" id="rates-cycle-help">Kitaran ini tidak mempunyai fasa aktif. Kadar dipaparkan untuk rujukan sahaja.</p>
    @else
        <p class="small" id="rates-cycle-help">Pindaan dan penerbitan hanya terpakai kepada kitaran yang dipilih.</p>
    @endif
    <p class="small" data-live-filter-count>{{ $records->total() }} kadar rujukan</p>
    <div class="data-table proposal-list os-rate-table" role="region" aria-labelledby="os-rates-title" tabindex="0">
        <table>
            <thead><tr><th scope="col">Tuntutan</th><th scope="col">Lokasi</th><th scope="col">Gred Sumber</th><th scope="col" class="numeric">Kadar</th>@if($cycle)<th class="reference-action-heading" scope="col">Tindakan</th>@endif</tr></thead>
            <tbody>
            @forelse($records as $row)
                @php([$grade, $category, $location, $amount] = $row)
                <tr>
                    <td data-label="Tuntutan">{{ \App\Services\LabelTuntutanOs21000::display($category) }}</td>
                    <td data-label="Lokasi">{{ $location }}</td>
                    <td data-label="Gred Sumber">{{ $grade === '' ? '—' : $grade }}@if($grade==='C')<div class="small">Padanan gred belum ditetapkan</div>@endif</td>
                    <td class="numeric" data-label="Kadar">@if($amount !== '')<x-abm-money :amount="$amount"/>@else<span class="small">Tiada kadar rujukan</span>@endif</td>
                    @if($cycle)
                        <td class="reference-action-cell" data-label="Tindakan">
                            @if($canEdit && \App\Services\RujukanKadarPerjalanan::publishable($row))
                                <x-abm-reference-row-action :href="route('os-rates.edit', [$cycle, 'padanan' => \App\Services\RujukanKadarPerjalanan::key($row)] + $osContext + $filters + ['page' => $records->currentPage()])"
                                    :label="'Pinda kadar '.\App\Services\LabelTuntutanOs21000::display($category).', '.$location.', gred '.$grade" tip="Pinda kadar"/>
                            @elseif($grade === 'C')
                                <span class="small">Padanan gred belum ditetapkan</span>
                            @else
                                <span aria-hidden="true">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td class="table-empty" colspan="{{ $cycle ? 5 : 4 }}">Tiada kadar sepadan dengan penapis.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <x-abm-compact-pager :paginator="$records" live/>
</div>
@endsection
