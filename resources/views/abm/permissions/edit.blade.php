@extends('abm.layout')
@section('title', 'Tetapan Akses — '.$target['label'])
@section('page-variant', 'workspace')
@section('content')
<script src="{{ asset('permissions.js') }}" defer></script>
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">{{ match ($target['kind']) { 'tempat' => '3. Tetapan Tempat Bertugas', 'ptj' => '2. Tetapan Individu PTJ', default => '1. Tetapan Asas Kategori PTJ' } }}</p><h1>{{ $target['label'] }}</h1><p class="intro">{{ match ($target['kind']) {
            'tempat' => $target['ptj_label'].' · Tetapan khusus Tempat Bertugas tidak boleh melebihi kebenaran PTJ.',
            'ptj' => 'Kategori '.$target['kategori'].' · Ubah hanya pilihan yang berbeza daripada tetapan kategori.',
            default => 'Tetapkan pilihan umum bagi semua PTJ dalam kategori ini.',
        } }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $target['kind'] === 'tempat' ? route('permissions.edit', ['ptj', $target['ptj_id']]) : route('permissions.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert"><strong>Tetapan belum disimpan.</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
<p class="notice"><strong>Cara menetapkan akses:</strong> Buka Aktiviti Kewangan, pilih sama ada Benarkan atau Sekat, kemudian tentukan OS yang diperlukan. Pilih {{ $target['kind'] === 'kategori' ? 'Belum ditetapkan untuk OS yang tidak diperlukan' : ($target['kind'] === 'tempat' ? 'Ikut Tetapan PTJ jika tiada pengecualian' : 'Ikut Tetapan Kategori jika tiada pengecualian') }}. Menyekat aktiviti tidak memadam pilihan OS.</p>
@if($target['kind'] === 'tempat')
<p class="notice">Sekatan ini hanya terpakai kepada Penyedia Anggaran bagi Tempat Bertugas ini. Penyedia Anggaran dengan penugasan seluruh PTJ (termasuk pegawai Gaji &amp; Emolumen) mengikut tetapan PTJ.</p>
@endif
@if($target['kind'] === 'ptj' && $places->isNotEmpty())
<section class="section"><details class="scope-details"><summary>3. Tetapan Tempat Bertugas (jika perlu) <span class="small">{{ $places->count() }} tempat bertugas</span></summary>
<p class="small">Cari sektor atau sekolah untuk menetapkan sekatan tambahan. Semua Tempat Bertugas lain mengikut tetapan PTJ.</p>
<label for="permission-place-search">Cari Tempat Bertugas</label><div class="inline-controls"><x-abm-reference-search id="permission-place-search" :value="''" placeholder="Nama sektor atau sekolah"/></div>
<div class="data-table"><table><thead><tr><th>Tempat Bertugas</th><th>Tetapan</th><th class="abm-action-heading">Tindakan</th></tr></thead><tbody>
@foreach($places as $place)<tr data-permission-place><td data-label="Tempat Bertugas">{{ $place->nama }}</td><td data-label="Tetapan">{{ ($placeCounts[$place->id] ?? 0) ? $placeCounts[$place->id].' tetapan khusus' : 'Ikut Tetapan PTJ' }}</td>
<td class="abm-action-cell" data-label="Tindakan"><a class="button icon-button" href="{{ route('permissions.edit', ['tempat', $place->id]) }}" aria-label="Urus akses {{ $place->nama }}" title="Urus akses"><x-abm-icon name="pencil"/></a></td></tr>@endforeach
<tr data-permission-place-empty hidden><td colspan="3">Tiada Tempat Bertugas ditemui.</td></tr></tbody></table></div></details></section>
@endif
@foreach($states as $state)
@php($activity = $state['activity'])
@php($useOld = old('permission_target') === $target['kind'].':'.$target['key'] && (string) old('permission_activity_id') === (string) $activity->id)
<details class="permission-activity" data-permission-activity @if($useOld) data-permission-dirty="yes" open @endif>
<summary><span>{{ $activity->nama }}</span><span class="small">{{ $state['parent']['effective'] === true ? 'Dibenarkan' : 'Disekat' }} · {{ $state['count'] }} / {{ $state['rows']->count() }} OS</span></summary>
<form method="post" action="{{ route('permissions.save', [$target['kind'], $target['key'], $activity->id]) }}" data-track-unsaved data-confirm="Simpan tetapan {{ $activity->nama }} untuk {{ $target['label'] }}?">
@csrf<input type="hidden" name="permission_target" value="{{ $target['kind'].':'.$target['key'] }}"><input type="hidden" name="permission_activity_id" value="{{ $activity->id }}">
<input type="hidden" name="revision" value="{{ $useOld ? old('revision') : $state['revision'] }}">
<div class="permission-parent"><h2>1. Akses Aktiviti Kewangan</h2>
@include('abm.permissions.setting', ['field'=>'activity', 'setting'=>$state['parent'], 'oldValues'=>$useOld ? old('activity', []) : []])
<p class="small">Benarkan aktiviti untuk membolehkan OS yang dibenarkan digunakan. Pilihan OS di bawah tidak berubah jika aktiviti disekat.</p></div>
<div class="permission-os-heading"><h2>2. Pilih OS</h2><span class="small permission-preview" role="status">{{ $state['count'] }} OS dibenarkan daripada {{ $state['rows']->count() }}{{ $useOld ? ' · Belum disimpan' : '' }}</span></div>
<p class="small">Pilih setiap OS atau gunakan tindakan pukal untuk aktiviti ini sahaja. Perubahan hanya berkuat kuasa selepas Simpan Tetapan.</p>
@if($state['rows']->isNotEmpty())
<div class="permission-bulk" data-permission-bulk hidden>
    <button type="button" class="button" data-permission-choice-all="allow" title="Benarkan semua OS yang layak"><x-abm-action-label icon="check">Benarkan semua OS layak</x-abm-action-label></button>
    <button type="button" class="button subtle" data-permission-choice-all="deny" title="Sekat semua OS"><x-abm-action-label icon="ban">Sekat semua OS</x-abm-action-label></button>
    <button type="button" class="button subtle" data-permission-choice-all="{{ $target['kind'] === 'kategori' ? 'unset' : 'inherit' }}" title="{{ $target['kind'] === 'kategori' ? 'Tetapkan semua OS kepada Belum ditetapkan' : 'Kembali ikut tetapan induk' }}"><x-abm-action-label icon="reset">{{ $target['kind'] === 'kategori' ? 'Set semula pilihan OS' : ($target['kind'] === 'tempat' ? 'Ikut Tetapan PTJ' : 'Ikut Tetapan Kategori') }}</x-abm-action-label></button>
</div>
@endif
<div class="permission-os-list">
@forelse($state['rows'] as $row)
@php($osId = $row['os']->id)
<div class="permission-os-row"><div class="permission-os-title"><span class="os-code">OS{{ $row['os']->kod_objek }}</span><span>{{ $row['os']->butiran_perbelanjaan }}</span></div>
@include('abm.permissions.setting', ['field'=>'os', 'setting'=>$row, 'oldValues'=>$useOld ? old('settings.'.$osId, []) : []])
</div>
@empty<p class="notice">Tiada OS yang layak dalam rujukan Aktiviti Kewangan ini.</p>@endforelse
</div>
<div class="permission-save"><h2>3. Simpan Tetapan</h2><label for="permission-reason-{{ $activity->id }}">Alasan perubahan <span class="required">*</span></label><textarea id="permission-reason-{{ $activity->id }}" name="reason" rows="2" maxlength="1000" required>{{ $useOld ? old('reason') : '' }}</textarea>
<div class="form-actions"><button class="button primary" type="submit" title="Simpan Tetapan"><x-abm-action-label icon="save" :compact="true">Simpan Tetapan</x-abm-action-label></button></div></div>
</form></details>
@endforeach
@endsection
