@extends('abm.layout')
@section('title', 'Tetapan Akses - '.$target['label'])
@section('page-variant', 'workspace')
@section('content')
<link rel="stylesheet" href="{{ asset('permissions.css').'?v=208' }}">
<script src="{{ asset('permissions.js').'?v=208' }}" defer></script>
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Aktiviti Kewangan / {{ match ($target['kind']) { 'tempat' => 'Tetapan Tempat Bertugas', 'ptj' => 'Tetapan Individu PTJ', default => 'Tetapan Asas Kategori PTJ' } }}</p>
        <h1>{{ $target['label'] }}</h1>
        <p class="intro">{{ match ($target['kind']) {
            'tempat' => $target['ptj_label'].' · Tetapan khusus Tempat Bertugas tidak boleh melebihi kebenaran PTJ.',
            'ptj' => 'Kategori '.$target['kategori'].' · Ubah hanya pilihan yang berbeza daripada tetapan kategori.',
            default => 'Tetapkan pilihan umum bagi semua PTJ dalam kategori ini.',
        } }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $target['kind'] === 'tempat' ? route('permissions.edit', ['ptj', $target['ptj_id']]) : route('permissions.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<div class="permission-editor">
    @if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
    @if(isset($conflictDraft))
        <div class="notice error" role="alert">
            <strong>Tetapan belum disimpan.</strong>
            <p>Tetapan atau rujukan telah berubah sejak halaman dibuka. Pilihan yang dihantar dipaparkan sebagai draf, bukan tetapan semasa. Semak pilihan dan muat semula sebelum membuat perubahan baharu.</p>
            <a class="button caution" href="{{ route('permissions.edit', [$target['kind'], $target['key']]) }}"><x-abm-action-label icon="refresh">Muat semula tetapan</x-abm-action-label></a>
        </div>
    @elseif($errors->any())
        <div class="notice error" role="alert"><strong>Tetapan belum disimpan.</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
    @endif
    <p class="notice">
        @if($target['kind'] === 'kategori')
            Pilih aktiviti dan OS yang dibenarkan. OS yang belum ditetapkan tidak diberi akses.
        @elseif($target['kind'] === 'ptj')
            Pilih Ikut Tetapan Kategori jika tiada pengecualian.
        @else
            Pilih Ikut Tetapan PTJ jika tiada pengecualian. Sekatan Tempat Bertugas terpakai kepada Penyedia Anggaran di tempat ini; penugasan seluruh PTJ (termasuk Gaji &amp; Emolumen) mengikut tetapan PTJ.
        @endif
        Menyekat aktiviti tidak memadam pilihan OS.
        @if($target['kind'] === 'ptj' && $places->isNotEmpty()) <a href="#permission-workplaces">Tetapan Tempat Bertugas</a>. @endif
    </p>
    @foreach($states as $state)
        @php
            $activity = $state['activity'];
            $draft = $conflictDraft ?? session()->getOldInput();
            $useOld = data_get($draft, 'permission_target') === $target['kind'].':'.$target['key'] && (string) data_get($draft, 'permission_activity_id') === (string) $activity->id;
            $isConflict = isset($conflictDraft) && $useOld;
            $reason = $useOld && is_string(data_get($draft, 'reason')) ? data_get($draft, 'reason') : '';
            $revision = $useOld ? (is_string(data_get($draft, 'revision')) ? data_get($draft, 'revision') : '') : $state['revision'];
        @endphp
        <details class="permission-activity" data-permission-activity @if($useOld) data-permission-dirty="yes" open @endif @if($isConflict) data-permission-conflict="yes" @endif>
            <summary>
                <span>{{ $activity->nama }}</span>
                <span class="permission-summary-status"><span class="small" data-permission-summary>{{ $state['parent']['effective'] === true ? 'Aktiviti dibenarkan' : 'Aktiviti disekat' }} · {{ $state['count'] }} / {{ $state['rows']->count() }} OS</span><span class="permission-draft small" data-permission-draft @unless($useOld) hidden @endunless>Belum disimpan</span></span>
            </summary>
            <form method="post" action="{{ route('permissions.save', [$target['kind'], $target['key'], $activity->id]) }}" data-track-unsaved data-confirm="Simpan tetapan {{ $activity->nama }} untuk {{ $target['label'] }}?">
                @csrf
                <input type="hidden" name="permission_target" value="{{ $target['kind'].':'.$target['key'] }}">
                <input type="hidden" name="permission_activity_id" value="{{ $activity->id }}">
                <input type="hidden" name="revision" value="{{ $revision }}">
                <div class="permission-parent">
                    <h2>Akses Aktiviti Kewangan</h2>
                    @include('abm.permissions.setting', ['field'=>'activity', 'setting'=>$state['parent'], 'oldValues'=>$useOld ? data_get($draft, 'activity', []) : []])
                    @if($isConflict)
                        <p class="small">Akses semasa: {{ $state['parent']['effective'] === true ? 'Dibenarkan' : 'Disekat' }} · {{ $state['count'] }} OS</p>
                    @endif
                </div>
                <div class="permission-os-heading">
                    <div><h2>Objek Sebagai (OS)</h2><p class="small permission-preview" role="status">{{ $state['count'] }} OS dibenarkan daripada {{ $state['rows']->count() }}{{ $useOld ? ' · Belum disimpan' : '' }}</p></div>
                    <a class="button subtle permission-review-link" href="#permission-reason-{{ $activity->id }}" data-permission-review><x-abm-action-label icon="arrow-down">Ke Simpan Tetapan</x-abm-action-label></a>
                </div>
                <p class="small">Tindakan pukal hanya untuk aktiviti ini. Perubahan berkuat kuasa selepas disimpan.</p>
                @if($state['rows']->isNotEmpty())
                    <div class="permission-bulk" data-permission-bulk hidden>
                        <button type="button" class="button positive-action" data-permission-choice-all="allow" title="Benarkan semua OS yang layak"><x-abm-action-label icon="check">Benarkan semua OS layak</x-abm-action-label></button>
                        <button type="button" class="button caution" data-permission-choice-all="deny" title="Sekat semua OS"><x-abm-action-label icon="ban">Sekat semua OS</x-abm-action-label></button>
                        <button type="button" class="button subtle" data-permission-choice-all="{{ $target['kind'] === 'kategori' ? 'unset' : 'inherit' }}" title="{{ $target['kind'] === 'kategori' ? 'Tetapkan semua OS kepada Belum ditetapkan' : 'Kembali ikut tetapan induk' }}"><x-abm-action-label icon="reset">{{ $target['kind'] === 'kategori' ? 'Set Semula pilihan OS' : ($target['kind'] === 'tempat' ? 'Ikut Tetapan PTJ' : 'Ikut Tetapan Kategori') }}</x-abm-action-label></button>
                    </div>
                @endif
                <div class="permission-os-list">
                    @forelse($state['rows'] as $row)
                        @php
                            $osId = $row['os']->id;
                        @endphp
                        <div class="permission-os-row">
                            <div class="permission-os-title"><span class="os-code">OS{{ $row['os']->kod_objek }}</span><span>{{ $row['os']->butiran_perbelanjaan }}</span></div>
                            @include('abm.permissions.setting', ['field'=>'os', 'setting'=>$row, 'oldValues'=>$useOld ? data_get($draft, 'settings.'.$osId, []) : []])
                        </div>
                    @empty
                        <p class="notice">Tiada OS yang layak dalam rujukan Aktiviti Kewangan ini.</p>
                    @endforelse
                </div>
                <div class="permission-save">
                    <h2>Simpan Tetapan</h2>
                    <label for="permission-reason-{{ $activity->id }}">Alasan perubahan <span class="required">*</span></label>
                    <textarea id="permission-reason-{{ $activity->id }}" name="reason" rows="2" maxlength="1000" required>{{ $reason }}</textarea>
                    @if($isConflict)
                        <p class="notice error">Draf ini tidak boleh disimpan kerana tetapan semasa telah berubah. Muat semula tetapan untuk menyemak semula.</p>
                    @else
                        <div class="form-actions"><button class="button primary" type="submit" title="Simpan Tetapan"><x-abm-action-label icon="save">Simpan Tetapan</x-abm-action-label></button></div>
                    @endif
                </div>
            </form>
        </details>
    @endforeach
    @if($target['kind'] === 'ptj' && $places->isNotEmpty())
        <section class="permission-workplaces" id="permission-workplaces">
            <details class="scope-details"><summary>Tetapan Tempat Bertugas <span class="small">{{ $places->count() }} tempat bertugas</span></summary>
                <p class="small">Tetapan PTJ digunakan jika tiada sekatan khusus.</p>
                <div class="permission-local-search">
                    <label for="permission-place-search">Cari Tempat Bertugas</label>
                    <x-abm-reference-search id="permission-place-search" :value="''" placeholder="Nama sektor atau sekolah" :clearable="true"/>
                    <p class="small" data-permission-place-count role="status">{{ $places->count() }} tempat bertugas</p>
                </div>
                <div class="data-table permission-hierarchy-table"><table><colgroup><col class="permission-col-name"><col class="permission-col-state"><col class="permission-col-action"></colgroup><thead><tr><th scope="col">Tempat Bertugas</th><th scope="col">Tetapan</th><th scope="col" class="abm-action-heading">Tindakan</th></tr></thead><tbody>
                    @foreach($places as $place)
                        <tr data-permission-place><td data-label="Tempat Bertugas"><span data-permission-match>{{ $place->nama }}</span></td><td data-label="Tetapan">{{ ($placeCounts[$place->id] ?? 0) ? $placeCounts[$place->id].' tetapan khusus' : 'Ikut Tetapan PTJ' }}</td>
                            <td class="abm-action-cell" data-label="Tindakan"><x-abm-reference-row-action :href="route('permissions.edit', ['tempat', $place->id])" :label="'Urus akses '.$place->nama" tip="Tetapan Tempat Bertugas"/></td></tr>
                    @endforeach
                    <tr data-permission-place-empty hidden><td colspan="3">Tiada Tempat Bertugas ditemui.</td></tr>
                </tbody></table></div>
            </details>
        </section>
    @endif
</div>
@endsection
