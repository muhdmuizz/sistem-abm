@extends('abm.layout')
@section('title', 'Jawatan dan Gred')
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">Pentadbiran/ Rujukan</p><h1 id="personnel-heading">Jawatan dan Gred</h1><p class="intro">Rujukan bersama bagi semua OS berkaitan.</p></div>
    <a class="button subtle" href="{{ route('references', ['section' => 'os']) }}"><x-abm-icon name="arrow-left"/>Kembali ke OS</a>
</div>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
<p class="notice">Kod asal dikekalkan untuk pengiraan dan rekod sedia ada. Nyahaktifkan menghalang penggunaan baharu tanpa memadam rekod terdahulu.</p>
<form class="search-form review-filter-toolbar" method="get" action="{{ route('personnel.index') }}">
    <label for="personnel-search">Cari rujukan <x-abm-reference-search id="personnel-search" :value="$query['q'] ?? ''" placeholder="Jawatan atau gred"/></label>
    <label for="personnel-status">Status <select id="personnel-status" name="status"><option value="">Semua</option><option value="aktif" @selected(($query['status'] ?? '') === 'aktif')>Aktif</option><option value="nyahaktif" @selected(($query['status'] ?? '') === 'nyahaktif')>Tidak Aktif</option></select></label>
    <button class="button" type="submit">Lihat</button><a class="button subtle" href="{{ route('personnel.index') }}">Set Semula</a>
    <a class="button primary" href="{{ route('personnel.create') }}"><x-abm-icon name="plus"/>Tambah</a>
</form>
<div class="data-table proposal-list os-rate-table" role="region" aria-labelledby="personnel-heading" tabindex="0">
<table><thead><tr><th scope="col">Jawatan</th><th scope="col">Gred</th><th scope="col">Klasifikasi</th><th scope="col">Status</th><th scope="col" class="reference-action-heading">Tindakan</th></tr></thead>
<tbody>
@forelse($records as $row)
<tr><td data-label="Jawatan">{{ $row->nama_jawatan }}@if($row->nama_jawatan !== $row->jawatan)<br><span class="small">{{ $row->jawatan }}</span>@endif</td>
<td data-label="Gred">{{ $row->nama_gred }}@if($row->nama_gred !== $row->gred)<br><span class="small">{{ $row->gred }}</span>@endif</td>
<td data-label="Klasifikasi">{{ $row->klasifikasi }}</td><td data-label="Status">{{ $row->nyahaktif_pada ? 'Tidak Aktif' : 'Aktif' }}</td>
<td class="reference-action-cell" data-label="Tindakan">
<x-abm-reference-row-action :href="route('personnel.edit', $row->id)" :label="'Pinda '.$row->nama_jawatan.' / '.$row->nama_gred"/>
@php($action = $row->nyahaktif_pada ? 'aktifkan-semula' : 'nyahaktifkan')
@php([$label, $icon] = \App\Services\KitarHayatRujukanOrganisasi::TINDAKAN[$action])
<x-abm-reference-row-action :href="route('personnel.confirm', [$row->id, $action])" :label="$label.' '.$row->nama_jawatan.' / '.$row->nama_gred" :tip="$label" :icon="$icon"/>
</td></tr>
@empty<tr><td class="table-empty" colspan="5">Tiada rujukan sepadan.</td></tr>@endforelse
</tbody></table>
</div>
<x-abm-compact-pager :paginator="$records"/>
@endsection
