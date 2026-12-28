@extends('abm.layout')
@section('title', $admin ? 'Pengguna & Peranan' : 'Permohonan Pendaftaran')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading><p class="eyebrow">{{ $admin ? 'Pentadbiran' : 'Ruang Kerja' }}</p>
        <h1>{{ $admin ? 'Pengguna & Peranan' : 'Permohonan Pendaftaran' }}</h1>
        <p class="intro">{{ $admin ? 'Semak permohonan penugasan Penyedia Anggaran.' : 'Mohon penugasan Penyedia Anggaran mengikut skop PTJ dan Aktiviti Kewangan anda.' }}</p>
    </x-slot:heading>
    @if(!$admin)<a class="button primary" href="{{ route('registration.create') }}" title="Mohon Pendaftaran"><x-abm-action-label icon="file-plus" :compact="true">Mohon Pendaftaran</x-abm-action-label></a>@endif
</x-abm-page-header>
@if($admin)@include('abm.users.tabs',['activeUsers'=>'requests'])@endif
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if($admin)
<form method="get" action="{{ route('users.registrations.index') }}" class="search-form registration-filter" data-live-filter>
    <label for="registration-status">Status Permohonan</label>
    <div class="inline-controls"><select id="registration-status" name="status">
        <option value="">Semua Status</option>
        @foreach(\App\Models\PermohonanPendaftaran::LABELS as $key=>$label)<option value="{{ $key }}" @selected($status===$key)>{{ $label }}</option>@endforeach
    </select><button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
    <a class="button subtle filter-reset" href="{{ route('users.registrations.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a></div>
</form>
@endif
<div class="registration-results">
<p class="small">{{ $rows->total() }} permohonan</p>
<div class="data-table"><table><thead><tr><th>Nama & E-mel MyGovUC</th><th>Skop Penugasan</th>@if($admin)<th>Pemohon</th>@endif<th>Status</th><th class="abm-action-heading">Tindakan</th></tr></thead><tbody>
@forelse($rows as $entry)
<tr>
    <td data-label="Nama & E-mel MyGovUC"><div><strong>{{ $entry->nama }}</strong><br><span class="small">{{ $entry->email }}</span></div></td>
    <td data-label="Skop Penugasan"><div>{{ $entry->aktivitiKewangan->nama }}<br><span class="small">{{ $entry->ptj->nama }} · {{ $entry->tempatBertugas->nama }}</span></div></td>
    @if($admin)<td data-label="Pemohon"><div>{{ $entry->pemohon->name }}<br><span class="small">{{ str($entry->peranan_pemohon)->headline() }}</span></div></td>@endif
    <td data-label="Status"><span class="status-pill {{ $entry->status==='diluluskan'?'positive':'' }}">{{ \App\Models\PermohonanPendaftaran::LABELS[$entry->status] }}</span></td>
    <td data-label="Tindakan" class="abm-action-cell"><a class="button icon-button info-action" href="{{ route($admin?'users.registrations.show':'registration.show',$entry->id) }}" title="Lihat Permohonan" aria-label="Lihat permohonan {{ $entry->nama }}"><x-abm-icon name="eye"/></a></td>
</tr>
@empty<tr><td class="table-empty" colspan="{{ $admin ? 5 : 4 }}">Tiada permohonan ditemui.</td></tr>@endforelse
</tbody></table></div>
<div class="pagination"><span>Halaman {{ $rows->currentPage() }} daripada {{ $rows->lastPage() }}</span><div>@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Sebelumnya</a>@endif @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
</div>
@endsection
