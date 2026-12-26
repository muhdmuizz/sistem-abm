@extends('abm.layout')
@section('title', 'Kadar Rujukan '.($familyTitle ?? 'OS29000 Umum'))
@section('page-variant', 'index')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p>
        <h1 id="os-rates-title">Kadar Rujukan {{ $familyTitle ?? 'OS29000 Umum' }}</h1><p class="intro">{{ $selectedOs->label() }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => 'os'] + $catalogueContext) }}" title="Kembali ke OS"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke OS</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
<form class="search-form review-filter-toolbar os-rate-filters" method="get" action="{{ route('os-rates.index') }}">
    <input type="hidden" name="os" value="{{ $selectedOs->id }}">
    @foreach($catalogueContext as $field => $value)<input type="hidden" name="senarai[{{ $field }}]" value="{{ $value }}">@endforeach
    @if($canManage)
    <label for="rates-cycle">Kitaran ABM
        <select id="rates-cycle" name="kitaran">
            <option value="0" @selected($cycle?->id === 0)>Rujukan Semasa (Global)</option>
            <option value="asal" @selected(!$cycle)>Rujukan asal (baca sahaja)</option>
            @foreach($cycles as $entry)<option value="{{ $entry->id }}" @selected($cycle?->id === $entry->id)>{{ $entry->tahun }}</option>@endforeach
        </select>
    </label>
    @endif
    @isset($records)
        <label for="shared-rate-search">Cari rujukan
            <x-abm-reference-search id="shared-rate-search" :value="$search" :placeholder="($family ?? null) === 'personnel' ? 'Jawatan atau gred' : 'Nama rujukan'"/>
        </label>
    @endisset
    <button class="button" type="submit" title="Lihat"><x-abm-action-label icon="eye" :compact="true">Lihat</x-abm-action-label></button>
    <a class="button subtle" href="{{ route('os-catalogue.source', $osContext) }}" title="Lihat Sumber Asal"><x-abm-action-label icon="file" :compact="true">Lihat Sumber Asal</x-abm-action-label></a>
</form>
@if(($family ?? null) === 'personnel')
    <p><a class="button" href="{{ route('personnel.index') }}"><x-abm-action-label icon="users">{{ $canManage ? 'Urus Jawatan dan Gred' : 'Lihat Jawatan dan Gred' }}</x-abm-action-label></a></p>
    <p class="small">Rujukan bersama bagi Gaji &amp; Emolumen (OS11000), Bayaran Lebih Masa (OS14000) dan BIPs (OS15000). Jawatan dan gred asal kekal; KGT VU7 menggunakan parameter peratus dan KGM berasingan, bukan kadar RM tetap.</p>
@elseif(($family ?? null) === 'allowance')
    <p class="small">Kadar bulanan REF-08. Kadar yang belum mempunyai padanan boleh diurus tanpa mewujudkan kelayakan atau padanan baharu. Elaun Lain kekal diisi dalam bidaan.</p>
@elseif(!empty($personnelOs))
    <p class="small">KGT bagi BIPs menggunakan <a href="{{ route('os-rates.index', ['os' => $personnelOs->id] + ($cycle ? ['kitaran' => $cycle->id] : [])) }}">Rujukan Jawatan, Gred, Gaji dan KGT</a> yang dikongsi bersama OS11000.</p>
@endif
@if(!$canManage)
@elseif(!$canEdit)
    <p class="notice">{{ $cycle ? 'Kitaran ini tidak mempunyai fasa aktif. Rujukan baca sahaja.' : 'Rujukan asal kekal baca sahaja.' }}</p>
@else
    <p class="small">Pindaan terpakai kepada Rujukan Global dan semua Kitaran yang terlibat.</p>
@endif
<div class="data-table proposal-list os-rate-table" role="region" aria-labelledby="os-rates-title" tabindex="0">
    <table>
        <thead><tr><th scope="col">{{ !empty($rateOnly) ? 'Rujukan' : 'Perkhidmatan' }}</th>@empty($rateOnly)<th scope="col">Kategori</th><th scope="col">Kumpulan Gred</th>@endempty<th scope="col" class="numeric">Kadar</th>@if($canEdit)<th scope="col" class="reference-action-heading">Tindakan</th>@endif</tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <th scope="row" data-label="{{ !empty($rateOnly) ? 'Rujukan' : 'Perkhidmatan' }}">{{ $row['label'] }}@if(array_key_exists('mapped',$row) && !$row['mapped'])<div class="small">Belum dipadankan</div>@endif</th>
                @empty($rateOnly)<td data-label="Kategori">{{ $row['category'] }}</td>
                <td data-label="Kumpulan Gred">{{ $row['grade'] ?? '–' }}</td>@endempty
                <td class="numeric" data-label="Kadar">
                    @if($row['amount'] === null)
                        <span class="small">Diisi dalam bidaan</span>
                    @elseif($row['unit'] === '%')
                        {{ $row['amount'] }}%
                    @else
                        <x-abm-money :amount="$row['amount']"/> <span class="small">{{ $row['unit'] }}</span>
                    @endif
                </td>
                @if($canEdit)
                    <td class="reference-action-cell" data-label="Tindakan">
                        <x-abm-reference-row-action :href="route('os-rates.edit', [$cycle, 'padanan' => $row['key']] + $osContext)"
                            :label="'Pinda '.$row['label'].($row['grade'] ? ', '.$row['grade'] : '')" tip="Pinda rujukan"/>
                    </td>
                @endif
            </tr>
        @empty
            <tr><td class="table-empty" colspan="{{ (empty($rateOnly) ? 4 : 2) + (int) $canEdit }}">Tiada kadar sepadan dengan carian.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@isset($records)<x-abm-compact-pager :paginator="$records"/>@endisset
@endsection
