@extends('abm.layout')
@section('title', $account->exists ? 'Pinda Pengguna' : 'Tambah Pengguna')
@section('page-variant', 'workspace')
@section('content')
@php($roleLabels = ['superadmin'=>'Superadmin','ketua_bidaan'=>'Ketua Bidaan','penyelia_bidaan'=>'Penyelia Bidaan','penyedia_bidaan'=>'Penyedia Bidaan','penolong_penyedia_bidaan'=>'Penolong Penyedia Bidaan','penyedia_anggaran'=>'Penyedia Anggaran','pemantau_bidaan'=>'Pemantau Bidaan'])
@php($accountOldInput = old('form_kind') === 'account')
@php($formRoles = $accountOldInput ? old('roles', []) : $roles)
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Pengguna & Peranan</p><h1>{{ $account->exists ? 'Pinda Pengguna' : 'Tambah Pengguna' }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('users.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert"><strong>Perubahan belum disimpan.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ $account->exists ? route('users.update', $account) : route('users.store') }}" class="access-form" data-track-unsaved data-confirm="Simpan perubahan untuk {{ $account->exists ? $account->email : 'pengguna baharu' }}? Sesi ABM terdahulu pengguna ini akan ditamatkan.">
@csrf <input type="hidden" name="form_kind" value="account"> @if($account->exists) @method('PUT') @endif
<input type="hidden" name="access_revision" value="{{ $accountOldInput ? old('access_revision', 0) : ($account->access_revision ?? 0) }}">
<section class="form-section"><h2>Identiti & Organisasi</h2><div class="form-grid">
<div><label for="name">Nama <span class="required">*</span></label><input id="name" name="name" required maxlength="255" value="{{ old('name', $account->name) }}">@error('name')<p class="field-error">{{ $message }}</p>@enderror</div>
<div><label for="email">E-mel MyGovUC <span class="required">*</span></label><input id="email" name="email" type="email" required maxlength="255" value="{{ old('email', $account->email) }}">@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
<div><label for="identity-ptj">PTJ <span class="required">*</span></label><div data-ptj-combobox="PTJ" data-picker-preserve-selection><select id="identity-ptj" name="ptj_id" required @error('ptj_id') aria-invalid="true" aria-describedby="identity-ptj-error" @enderror><option value="">Pilih PTJ</option>@foreach($ptjs as $ptj)<option value="{{ $ptj->id }}" @selected(old('ptj_id', $account->ptj_id) == $ptj->id)>{{ $ptj->nama }}</option>@endforeach</select></div>@error('ptj_id')<p class="field-error" id="identity-ptj-error">{{ $message }}</p>@enderror</div>
<div><label for="identity-workplace">Tempat Bertugas</label><div data-ptj-combobox="Tempat Bertugas" data-picker-preserve-selection data-picker-empty-option><select id="identity-workplace" name="tempat_bertugas_id" @error('tempat_bertugas_id') aria-invalid="true" aria-describedby="identity-workplace-error" @enderror><option value="">Belum ditetapkan</option>@foreach($workplaces as $place)<option value="{{ $place->id }}" data-parent="{{ $place->ptj_id }}" @selected(old('tempat_bertugas_id', $account->tempat_bertugas_id) == $place->id)>{{ $place->nama }} — {{ $place->ptj->nama }}</option>@endforeach</select></div>@error('tempat_bertugas_id')<p class="field-error" id="identity-workplace-error">{{ $message }}</p>@enderror</div>
</div>
<input type="hidden" name="is_active" value="0"><label class="check-label account-active"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account->is_active))>Akaun Aktif</label>
<p class="small">Log masuk memerlukan akaun aktif, identiti Google yang sah dan sekurang-kurangnya satu penugasan. Tiada kata laluan ABM diperlukan.</p>
</section>
<section class="form-section"><h2>Peranan & Skop Penugasan</h2><p class="small">Tandakan peranan dan pilih setiap penugasan secara berasingan. Penugasan tidak mengubah kebenaran OS di peringkat PTJ.</p>
@foreach($roleCases as $role)
@php($key = $role->value)
@php($group = $formRoles[$key] ?? [])
<details class="role-group" data-role="{{ $key }}" @if($group['enabled'] ?? false) open @endif>
<summary><span>{{ $roleLabels[$key] }}</span><span class="small assignment-count"></span></summary>
<div class="role-content"><label class="check-label"><input type="checkbox" class="role-enabled" name="roles[{{ $key }}][enabled]" value="1" @checked($group['enabled'] ?? false)>Berikan peranan {{ $roleLabels[$key] }}</label>
@if($key === 'superadmin')
<p class="small">Seluruh sistem, semua PTJ dan Aktiviti Kewangan. Semua tindakan kekal diaudit.</p>
@else
@if(in_array($key, ['ketua_bidaan','penyelia_bidaan']))<p class="small">Semua PTJ dalam setiap Aktiviti Kewangan yang dipilih. Ketua Bidaan hanya untuk pengguna JPNT.</p>@endif
@if($key === 'penolong_penyedia_bidaan')<p class="small">PTJ pengguna dan Aktiviti Kewangan yang ditetapkan sahaja. Akses Analisis Bidaan dan Jana Laporan; tiada kuasa penyediaan atau penghantaran Bidaan.</p>@endif
@if($key === 'pemantau_bidaan')<p class="small">Setiap baris: seluruh JPNT, satu PTJ untuk semua aktiviti, atau satu aktiviti untuk semua PTJ. Jangan pilih kedua-dua PTJ dan aktiviti dalam baris yang sama.</p>@endif
<div class="assignment-rows">@foreach($group['rows'] ?? [] as $index => $row)@include('abm.users.assignment-row')@endforeach</div>
<button class="button add-assignment info-action" type="button" title="Tambah Penugasan"><x-abm-action-label icon="plus" :compact="true">Tambah Penugasan</x-abm-action-label></button>
<template class="assignment-template">@include('abm.users.assignment-row', ['index' => 'NEWROW', 'row' => ['selected' => '1']])</template>
@endif
</div></details>
@endforeach
@error('roles')<p class="field-error">{{ $message }}</p>@enderror
</section>
<section class="form-section"><label for="reason">Alasan perubahan <span class="required">*</span></label><textarea id="reason" name="reason" required maxlength="1000" rows="3">{{ $accountOldInput ? old('reason') : '' }}</textarea>
<p class="small">Perubahan direkod dalam jejak audit. Menyimpan perubahan menamatkan sesi ABM terdahulu pengguna ini.</p>
<div class="form-actions"><a class="button return-action cancel-action" href="{{ route('users.index') }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a><button class="button primary" type="submit" title="Simpan"><x-abm-action-label icon="save" :compact="true">Simpan</x-abm-action-label></button></div></section>
</form>
@if($account->exists)
<section class="form-section revoke-section"><h2>Sesi Pengguna</h2><p class="small">Tamatkan semua sesi ABM tanpa menyahaktifkan akaun atau melog keluar akaun Google.</p>
<form method="post" action="{{ route('users.revoke', $account) }}" data-confirm="Tamatkan semua sesi ABM untuk {{ $account->email }}?">@csrf<input type="hidden" name="form_kind" value="revoke"><input type="hidden" name="access_revision" value="{{ $account->access_revision }}"><label for="revoke-reason">Alasan penamatan sesi <span class="required">*</span></label><input id="revoke-reason" name="reason" required maxlength="1000"><button class="button caution" type="submit"><x-abm-action-label icon="logout">Tamatkan Semua Sesi</x-abm-action-label></button></form></section>
@endif
@endsection
