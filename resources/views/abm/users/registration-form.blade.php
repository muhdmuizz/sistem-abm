@extends('abm.layout')
@section('title', 'Mohon Pendaftaran')
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading><p class="eyebrow">Permohonan Pendaftaran</p><h1>Mohon Pendaftaran</h1></x-slot:heading>
    <x-slot:navigation><a class="button subtle return-action" href="{{ route('registration.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a></x-slot:navigation>
</x-abm-page-header>
@if($errors->any())<div class="notice error" role="alert"><strong>Permohonan belum dihantar.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('registration.store') }}" class="access-form" data-track-unsaved data-confirm="Hantar permohonan penugasan Penyedia Anggaran kepada Superadmin?">
@csrf
<section class="form-section"><h2>Identiti & Skop Penugasan</h2>
<div class="form-grid">
    <div><label for="registration-name">Nama <span class="required">*</span></label><input id="registration-name" name="nama" required maxlength="255" value="{{ old('nama') }}">@error('nama')<p class="field-error">{{ $message }}</p>@enderror</div>
    <div><label for="registration-email">E-mel MyGovUC <span class="required">*</span></label><input id="registration-email" name="email" type="email" required maxlength="255" value="{{ old('email') }}">@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
    <div><p class="small">PTJ</p><p>{{ $ptj->nama }}</p></div>
    <div><p class="small">Peranan</p><p>Penyedia Anggaran</p></div>
    <div><label for="registration-activity">Aktiviti Kewangan <span class="required">*</span></label><select id="registration-activity" name="aktiviti_kewangan_id" required><option value="">Pilih Aktiviti Kewangan</option>@foreach($activities as $activity)<option value="{{ $activity->id }}" data-restricted-place="{{ $activity->tempat_bertugas_terhad_id }}" @selected(old('aktiviti_kewangan_id')==$activity->id)>{{ $activity->nama }}</option>@endforeach</select></div>
    <div><label for="registration-place">Tempat Bertugas <span class="required">*</span></label><input type="search" class="selector-search" data-search-select="registration-place" aria-label="Cari Tempat Bertugas" placeholder="Cari Tempat Bertugas"><select id="registration-place" name="tempat_bertugas_id" required><option value="">Pilih Tempat Bertugas</option>@foreach($places as $place)<option value="{{ $place->id }}" @selected(old('tempat_bertugas_id')==$place->id)>{{ $place->nama }}</option>@endforeach</select></div>
</div>
@if(request()->attributes->get(\App\Services\UjiPeranan::ACTOR))<p class="small">Untuk ujian peranan, gunakan alamat rekaan @role-test.invalid.</p>@endif
<p class="small">Akses hanya diberikan selepas kelulusan Superadmin. Pengguna berdaftar boleh menerima penugasan tambahan tanpa akaun pendua.</p>
</section>
<div class="form-actions"><button class="button primary" type="submit"><x-abm-action-label icon="send">Hantar Permohonan</x-abm-action-label></button><a class="button subtle return-action" href="{{ route('registration.index') }}"><x-abm-action-label icon="x">Batal</x-abm-action-label></a></div>
</form>
@endsection
