@extends('abm.layout')
@section('title', 'Tetapan Akses — '.$target['label'])
@section('page-variant', 'workspace')
@section('content')
<script src="{{ asset('permissions.js') }}" defer></script>
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Pengurusan Aktiviti Kewangan</p><h1>{{ $target['label'] }}</h1><p class="intro">{{ match ($target['kind']) {
            'tempat' => $target['ptj_label'].' · Tetapan khusus Tempat Bertugas tidak boleh melebihi kebenaran PTJ.',
            'ptj' => 'Kategori '.$target['kategori'].' · Tetapan khusus mengatasi tetapan asas kategori bagi setiap pilihan.',
            default => 'Tetapan asas ini digunakan oleh PTJ yang tidak mempunyai tetapan khusus bagi pilihan berkenaan.',
        } }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $target['kind'] === 'tempat' ? route('permissions.edit', ['ptj', $target['ptj_id']]) : route('permissions.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert"><strong>Tetapan belum disimpan.</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
<p class="notice">Benarkan Aktiviti Kewangan tidak memilih semua OS. OS yang belum ditetapkan tidak memberikan akses. Menutup aktiviti mengekalkan tetapan OS yang disimpan.</p>
@if($target['kind'] === 'tempat')
<p class="notice">Tetapan ini terpakai kepada Penyedia Anggaran yang ditugaskan mengikut Tempat Bertugas. Penugasan seluruh PTJ (termasuk Gaji &amp; Emolumen) kekal mengikut tetapan PTJ. Sekatan PTJ mengatasi kebenaran Tempat Bertugas.</p>
@endif
@if($target['kind'] === 'ptj' && $places->isNotEmpty())
<section class="section"><details class="scope-details"><summary>Tetapan Tempat Bertugas <span class="small">{{ $places->count() }} tempat bertugas</span></summary>
<p class="small">Tetapkan pengecualian untuk Penyedia Anggaran di Tempat Bertugas tertentu. Tanpa tetapan khusus, kebenaran PTJ digunakan.</p>
<div class="data-table"><table><thead><tr><th>Tempat Bertugas</th><th>Tetapan</th><th class="abm-action-heading">Tindakan</th></tr></thead><tbody>
@foreach($places as $place)<tr><td data-label="Tempat Bertugas">{{ $place->nama }}</td><td data-label="Tetapan">{{ $placeCounts[$place->id] ?? 0 }} tetapan khusus</td>
<td class="abm-action-cell" data-label="Tindakan"><a class="button icon-button" href="{{ route('permissions.edit', ['tempat', $place->id]) }}" aria-label="Urus akses {{ $place->nama }}" title="Urus akses"><x-abm-icon name="pencil"/></a></td></tr>@endforeach
</tbody></table></div></details></section>
@endif
@foreach($states as $state)
@php($activity = $state['activity'])
@php($useOld = old('permission_target') === $target['kind'].':'.$target['key'] && (string) old('permission_activity_id') === (string) $activity->id)
<details class="permission-activity" data-permission-activity @if($useOld) open @endif>
<summary><span>{{ $activity->nama }}</span><span class="small">Disimpan: {{ $state['count'] }} OS dibenarkan</span></summary>
<form method="post" action="{{ route('permissions.save', [$target['kind'], $target['key'], $activity->id]) }}" data-track-unsaved data-confirm="Simpan tetapan {{ $activity->nama }} untuk {{ $target['label'] }}?">
@csrf<input type="hidden" name="permission_target" value="{{ $target['kind'].':'.$target['key'] }}"><input type="hidden" name="permission_activity_id" value="{{ $activity->id }}">
<input type="hidden" name="revision" value="{{ $useOld ? old('revision') : $state['revision'] }}">
<div class="permission-parent"><h2>Akses Aktiviti Kewangan</h2>
@include('abm.permissions.setting', ['field'=>'activity', 'setting'=>$state['parent'], 'oldValues'=>$useOld ? old('activity', []) : []])
@if($target['kind'] !== 'kategori')<p class="small">Buang tanda Tetapan khusus untuk kembali mengikut {{ $target['kind'] === 'tempat' ? 'tetapan PTJ' : 'tetapan asas kategori' }}.</p>@endif</div>
<div class="permission-os-heading"><h2>Pilihan OS</h2><span class="small permission-preview" role="status">Pratonton pilihan belum disimpan</span></div>
<p class="small">Setiap baris ialah satu OS berbeza berdasarkan kod dan butiran perbelanjaan.</p>
<div class="permission-os-list">
@forelse($state['rows'] as $row)
@php($osId = $row['os']->id)
<div class="permission-os-row"><div class="permission-os-title"><span class="os-code">OS{{ $row['os']->kod_objek }}</span><span>{{ $row['os']->butiran_perbelanjaan }}</span></div>
@include('abm.permissions.setting', ['field'=>'os', 'setting'=>$row, 'oldValues'=>$useOld ? old('settings.'.$osId, []) : []])
</div>
@empty<p class="notice">Tiada OS yang layak dalam rujukan Aktiviti Kewangan ini.</p>@endforelse
</div>
<div class="permission-save"><label for="permission-reason-{{ $activity->id }}">Alasan perubahan <span class="required">*</span></label><textarea id="permission-reason-{{ $activity->id }}" name="reason" rows="2" maxlength="1000" required>{{ $useOld ? old('reason') : '' }}</textarea>
<div class="form-actions"><button class="button primary" type="submit" title="Simpan Tetapan"><x-abm-action-label icon="save" :compact="true">Simpan Tetapan</x-abm-action-label></button></div></div>
</form></details>
@endforeach
@endsection
