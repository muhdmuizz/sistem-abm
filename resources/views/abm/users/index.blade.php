@extends('abm.layout')
@section('title', 'Pengguna & Peranan')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Pentadbiran</p><h1>Pengguna & Peranan</h1><p class="intro">Urus identiti, status akaun dan penugasan peranan.</p>
    </x-slot:heading>
    <div class="inline-controls"><a class="button subtle" href="{{ route('security-events.index') }}" title="Peristiwa Keselamatan"><x-abm-action-label icon="shield-check" :compact="true">Peristiwa Keselamatan</x-abm-action-label></a>
    <a class="button primary" href="{{ route('users.create') }}" title="Tambah Pengguna"><x-abm-action-label icon="plus" :compact="true">Tambah Pengguna</x-abm-action-label></a></div>
</x-abm-page-header>
@include('abm.users.tabs',['activeUsers'=>'list'])
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
<form class="search-form" method="get" data-live-filter="user-results"><label for="user-search">Cari nama atau e-mel</label><div class="inline-controls"><x-abm-reference-search id="user-search" :value="$search" placeholder="Nama atau e-mel"/><button class="button" type="submit" data-live-filter-submit title="Cari"><x-abm-action-label icon="search" :compact="true">Cari</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('users.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a></div></form>
<div id="user-results" data-live-filter-results>
<p class="small" data-live-filter-count>{{ $users->total() }} pengguna</p>
<div class="data-table user-directory" tabindex="0" role="region" aria-label="Senarai Pengguna">
<table>
<colgroup>
    <col class="user-directory-name">
    <col>
    <col class="user-directory-status">
    <col class="user-directory-scope">
    <col class="user-directory-action">
</colgroup>
<thead><tr><th scope="col">Pengguna</th><th scope="col">Organisasi</th><th scope="col">Status</th><th scope="col">Peranan &amp; Skop</th><th class="abm-action-heading" scope="col">Tindakan</th></tr></thead><tbody>
@forelse($users as $account)
<tr><td data-label="Pengguna"><div><strong>{{ $account->name }}</strong><br><span class="small">{{ $account->email }}</span></div></td>
<td data-label="Organisasi"><div>{{ $account->ptj?->nama ?? 'Belum ditetapkan' }}<br><span class="small">{{ $account->tempatBertugas?->nama }}</span></div></td>
<td data-label="Status"><span class="status-pill {{ $account->is_active ? 'positive' : '' }}">{{ $account->is_active ? 'Aktif' : 'Tidak Aktif' }}</span></td>
<td data-label="Peranan & Skop"><details class="scope-details"><summary>{{ $account->penugasanPeranan->count() }} penugasan</summary><ul>
@forelse($account->penugasanPeranan->sortBy(fn ($assignment) => $assignment->peranan->susunanPaparan()) as $assignment)
<li>{{ str($assignment->peranan->value)->headline() }}<span class="small"> · PTJ {{ $assignment->ptj?->nama ?? 'semua' }} · Aktiviti {{ $assignment->aktivitiKewangan?->nama ?? 'semua' }}@if($assignment->tempat_bertugas_id) · Tempat Bertugas {{ $assignment->tempatBertugas?->nama }}@endif</span></li>
@empty<li>Tiada penugasan. Akses dilindungi tidak dibenarkan.</li>@endforelse
</ul></details></td>
<td class="abm-action-cell" data-label="Tindakan"><a class="button icon-button info-action" href="{{ route('users.edit', $account) }}" aria-label="Pinda {{ $account->name }}" title="Pinda pengguna"><x-abm-icon name="pencil"/></a></td></tr>
@empty<tr><td class="table-empty" colspan="5">Tiada pengguna ditemui.</td></tr>@endforelse
</tbody></table></div>
<div class="pagination"><span>Halaman {{ $users->currentPage() }} daripada {{ $users->lastPage() }}</span><div>@if($users->previousPageUrl())<a href="{{ $users->previousPageUrl() }}">Sebelumnya</a>@endif @if($users->nextPageUrl())<a href="{{ $users->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
</div>
@endsection
