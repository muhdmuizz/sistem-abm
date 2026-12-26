@extends('abm.layout')
@section('title', 'Jawatan dan Gred')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1 id="personnel-heading">Jawatan dan Gred</h1><p class="intro">Rujukan bersama bagi semua OS berkaitan.</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('references', ['section' => 'os']) }}" title="Kembali ke OS"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke OS</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($canManage)<p class="notice">Kod asal dikekalkan untuk pengiraan dan rekod sedia ada. Nyahaktifkan menghalang penggunaan baharu tanpa memadam rekod terdahulu.</p>@endif
<form class="search-form review-filter-toolbar os-reference-filters" method="get" action="{{ route('personnel.index') }}" data-live-filter="personnel-results">
    <label for="personnel-search">Cari rujukan <x-abm-reference-search id="personnel-search" :value="$query['q'] ?? ''" placeholder="Jawatan atau gred"/></label>
    <label for="personnel-status">Status <select id="personnel-status" name="status"><option value="">Semua</option><option value="aktif" @selected(($query['status'] ?? '') === 'aktif')>Aktif</option><option value="nyahaktif" @selected(($query['status'] ?? '') === 'nyahaktif')>Tidak Aktif</option></select></label>
    <button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('personnel.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
</form>
<div id="personnel-results" data-live-filter-results>
<div class="bid-section-heading os-list-heading"><p class="small" data-live-filter-count>{{ number_format($records->total()) }} rekod rujukan</p>@if($canManage)<a class="button primary" href="{{ route('personnel.create') }}" title="Tambah Jawatan dan Gred"><x-abm-action-label icon="plus" :compact="true">Tambah Jawatan dan Gred</x-abm-action-label></a>@endif</div>
<div class="data-table reference-list-table os-rate-table" role="region" aria-labelledby="personnel-heading" tabindex="0">
<table><thead><tr><th scope="col">Jawatan</th><th scope="col">Gred</th><th scope="col">Klasifikasi</th><th scope="col">Status</th>@if($canManage)<th scope="col" class="reference-action-heading">Tindakan</th>@endif</tr></thead>
<tbody>
@forelse($records as $row)
<tr><td data-label="Jawatan">{{ $row->nama_jawatan }}@if($row->nama_jawatan !== $row->jawatan)<br><span class="small">{{ $row->jawatan }}</span>@endif</td>
<td data-label="Gred">{{ $row->nama_gred }}@if($row->nama_gred !== $row->gred)<br><span class="small">{{ $row->gred }}</span>@endif</td>
<td data-label="Klasifikasi">{{ $row->klasifikasi }}</td><td data-label="Status"><span @class(['status-pill', 'positive' => $row->nyahaktif_pada === null])>{{ $row->nyahaktif_pada ? 'Tidak aktif' : 'Aktif' }}</span></td>
@if($canManage)<td class="reference-action-cell" data-label="Tindakan">
@php($action = $row->nyahaktif_pada ? 'aktifkan-semula' : 'nyahaktifkan')
@php([$label, $icon] = \App\Services\KitarHayatRujukanOrganisasi::TINDAKAN[$action])
@php($menuId = 'personnel-actions-'.$row->id)
<div class="reference-lifecycle-actions">
    <x-abm-reference-row-action :href="route('personnel.edit', $row->id)" :label="'Pinda '.$row->nama_jawatan.' / '.$row->nama_gred"/>
    <span class="reference-action">
        <button class="button subtle icon-button" type="button" popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}" aria-label="Tindakan lain {{ $row->nama_jawatan }} / {{ $row->nama_gred }}"><x-abm-icon name="ellipsis"/></button>
        <span class="reference-action-tip" aria-hidden="true">Tindakan lain</span>
    </span>
    <div class="os-action-popover" id="{{ $menuId }}" popover role="group" aria-label="Tindakan lain {{ $row->nama_jawatan }} / {{ $row->nama_gred }}">
        <a class="button subtle" autofocus href="{{ route('personnel.confirm', [$row->id, $action]) }}"><x-abm-icon :name="$icon"/>{{ $label }}</a>
    </div>
</div>
</td>@endif</tr>
@empty<tr><td class="table-empty" colspan="{{ 4 + (int) $canManage }}">Tiada rujukan sepadan.</td></tr>@endforelse
</tbody></table>
</div>
<x-abm-compact-pager :paginator="$records" :live="true"/>
</div>
@endsection
