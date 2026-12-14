@extends('abm.layout')
@section('title','OS'.$os->kod_objek.' — '.$os->butiran_perbelanjaan)
@section('cycle-context','Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
@php($origin = app(\App\Services\KonteksNavigasiProgram::class)->asal(request(), $bid))
<link rel="stylesheet" href="{{ asset('anggaran-grid.css') }}">
<script src="{{ asset('abm-money.js') }}" defer></script>
<script src="{{ asset('anggaran-grid.js') }}" defer></script>
<div class="page-heading"><div><p class="eyebrow">Anggaran</p><h1>OS{{ $os->kod_objek }} — {{ $os->butiran_perbelanjaan }}</h1><p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · {{ $bid->kitaran->tahun }}</p></div><a class="button" href="{{ $program ? route('programs.edit',[$bid->id,$program->id] + $origin) : route('estimates.show',[$bid->id,$estimate->id]) }}">{{ $program ? 'Kembali ke Program/ Aktiviti' : 'Kembali ke Anggaran' }}</a></div>
@if($standaloneUmum ?? false)
<section class="grid-toolbar" aria-label="Paparan Anggaran Umum">
    <h2>Butiran Bebas</h2>
    <a class="button" href="{{ route('estimates.editor', [$bid->id, $estimate->id]) }}">Butiran Program/ Aktiviti</a>
</section>
@endif
@if($program)<p class="notice">Program/ Aktiviti: {{ $program->nama ?? '—' }}</p>@endif
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
<section class="notice" aria-label="Ringkasan butiran tersimpan">
    <p><strong>{{ $completeness['status'] }}</strong> · Jumlah butiran lengkap dalam skop anda <x-abm-money :amount="$completeness['total']" /></p>
    @if($completeness['incomplete'] > 0)
        <p>{{ $completeness['incomplete'] }} butiran dalam skop anda memerlukan semakan.</p>
        @if($completeness['issues'])
            <ul>
                @foreach($completeness['issues'] as $id => $issue)
                    <li>Butiran #{{ $id }} · {{ $issue }}</li>
                @endforeach
            </ul>
        @endif
    @endif
</section>
@if(!$editable)<p class="notice">Paparan sahaja. Penyediaan tertakluk pada peranan, kebenaran OS, status Bidaan dan Fasa semasa.</p>@endif
@if(!$editable && ($canTrackProposals ?? false))
    <div class="grid-toolbar"><a class="button" href="{{ route('estimates.item-proposals.mine', [$bid->id, $estimate->id]) }}">Cadangan Saya</a></div>
@endif
@if($photocopier ?? false)
<p class="notice">Butiran sewaan ini dipautkan kepada Bacaan Meter. Butiran bersama dikemas kini melalui sewaan; nilai kewangan meter diisi berasingan.</p>
@if($editable)<div class="grid-toolbar"><a class="button" href="{{ route('fotostat.links',$bid->id) }}">Pautan Bacaan Meter</a><a class="button caution" href="{{ route('fotostat.deactivate-form',$bid->id) }}">Nyahaktifkan Pasangan</a></div>@endif
@endif
@if(($dependentMeter ?? false) && !($pairActive ?? true))<p class="notice">Aktifkan pasangan melalui OS24000 Sewaan Mesin Fotostat dan Riso sebelum menyediakan Bacaan Meter.</p>@endif
@if($editable && $program && in_array($os->butiran_perbelanjaan,\App\Services\DefinisiPerjalanan::LABELS,true))
@if($errors->any())<ul class="notice error" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
<form id="travel-bulk" class="grid-toolbar" method="post" action="{{ route('estimates.program-category',[$bid->id,$estimate->id,'program'=>$program->id]) }}" data-confirm="Gunakan kategori tuntutan bagi peserta dalam skop yang dipilih?">
@csrf
<input type="hidden" name="semakan_bidaan" value="{{ $bid->semakan }}">
<input type="hidden" name="semakan_anggaran" value="{{ $estimate->semakan }}">
<label>Kategori tuntutan<select name="kategori" required><option value="">Pilih kategori</option>
@foreach($references as $category=>$components)
@foreach(array_keys($components) as $component)
<option value="{{ $category.($component ? '|'.$component : '') }}">{{ $component ?: $category }}</option>
@endforeach
@endforeach
</select></label>
<label>Skop<select name="skop"><option value="semua">Semua peserta dalam program ({{ $travelPeopleCount }})</option><option value="dipilih">Peserta dipilih pada halaman ini</option></select></label>
<label>Tindakan<select name="tindakan"><option value="kosong">Isi kategori kosong sahaja</option><option value="tambah">Tambah kategori tuntutan bagi peserta</option><option value="ganti">Ganti kategori utama dan kosongkan input tuntutan lama</option></select></label>
@if($needsReason)<label>Alasan pintasan Superadmin<textarea name="reason" required maxlength="1000"></textarea></label>@endif
<button type="submit" class="button primary">Gunakan kategori</button>
</form>
@endif
<form data-anggaran-grid data-track-unsaved method="post" action="{{ route('estimates.editor-save',[$bid->id,$estimate->id] + ($program ? ['program'=>$program->id] + $origin : (($standaloneUmum ?? false) ? ['bebas'=>1] : []))) }}"
 data-program-choices="{{ json_encode($programChoices ?? []) }}" data-program-id="{{ $program?->id }}" data-travel-only="{{ $os->kod_objek === '21000' && in_array($os->butiran_perbelanjaan,\App\Services\DefinisiPerjalanan::LABELS,true) ? 'yes' : 'no' }}" data-headcount-driven="{{ in_array($os->kod_objek,['14000','21000'],true) ? 'yes' : 'no' }}" data-records="{{ json_encode($records) }}" data-places="{{ json_encode($places) }}" data-references="{{ json_encode($references) }}"
 data-columns="{{ json_encode($columns) }}" data-reference-selector="{{ $referenceSelector }}" data-reference-child-selector="{{ $referenceChildSelector }}"
 data-editable="{{ $editable ? 'yes' : 'no' }}" data-bid-revision="{{ $bid->semakan }}" data-estimate-revision="{{ $estimate->semakan }}">
@csrf
<div class="notice error" role="alert" tabindex="-1" data-grid-error hidden></div>
@if($editable)
@if($os->kod_objek === '21000' && in_array($os->butiran_perbelanjaan,\App\Services\DefinisiPerjalanan::LABELS,true) && !$program)
<div class="grid-toolbar"><a class="button" href="{{ route('programs.create',[$bid->id,'asal_anggaran'=>$estimate->id,'jenis'=>str_replace(['Perjalanan Sara Hidup (',')'],'',$os->butiran_perbelanjaan)]) }}"><x-abm-icon name="plus"/>Program/ Aktiviti</a></div>
@elseif($program && in_array($os->kod_objek,['14000','21000'],true))<p class="notice">Bilangan baris ditentukan oleh Seksyen D Program/ Aktiviti. Ubah bilangan di Program/ Aktiviti.</p>@else<div class="grid-toolbar">@unless($dependentMeter ?? false)<label>Tambah baris<input type="number" min="1" step="1" value="5" data-grid-add-count></label><button type="button" class="button" data-grid-add><x-abm-icon name="plus"/>Tambah Baris</button><button type="button" class="button" data-grid-copy>Salin Baris Dipilih</button>@endunless<button type="button" class="button danger" data-grid-remove>Padam Baris Dipilih</button><button type="button" class="button" data-grid-undo hidden>Batal Padam</button>
@if($canPropose ?? false)
    <a class="button" href="{{ route('estimates.item-proposals', [$bid->id, $estimate->id]) }}">Cadangan Item Baharu</a>
    <a class="button" href="{{ route('estimates.item-proposals.mine', [$bid->id, $estimate->id]) }}">Cadangan Saya</a>
@endif
</div>@endif
@endif
<div class="anggaran-grid-scroll" tabindex="0" role="region" aria-label="Jadual Butiran Anggaran boleh ditatal mendatar">
@php($visibleColumns = array_filter($columns, fn ($column) => empty($column["hidden"])))
<table class="anggaran-grid" style="min-width:{{ 160+array_sum(array_column($visibleColumns,'width')) }}px"><caption class="sr-only">Butiran Anggaran dengan identiti baris tersimpan</caption><colgroup><col style="width:60px"><col style="width:100px">@foreach($visibleColumns as $column)<col style="width:{{ $column['width'] }}px">@endforeach</colgroup><thead><tr><th scope="col"><input type="checkbox" data-select-all="[data-row-select]" aria-label="Pilih semua rekod pada jadual ini" disabled></th><th>Rujukan</th>@foreach($visibleColumns as $column)<th @class(['grid-numeric'=>($column['numeric'] ?? false) || $column['type']==='decimal'])>{{ $column['label'] }}</th>@endforeach</tr></thead><tbody data-grid-body></tbody></table>
</div>
<p class="empty-state" data-grid-empty>Tiada Butiran Anggaran. {{ $os->kod_objek === '21000' && in_array($os->butiran_perbelanjaan,\App\Services\DefinisiPerjalanan::LABELS,true) ? 'Sediakan melalui Program/ Aktiviti.' : 'Tambah baris untuk mula menyediakan draf.' }}</p>
<noscript><p class="notice error">Aktifkan JavaScript untuk menggunakan jadual Butiran Anggaran.</p></noscript>
@if($editable)
@if($needsReason)<label class="grid-reason">Alasan pintasan Superadmin (wajib)<textarea maxlength="1000" required name="reason"></textarea></label>@endif
<div class="grid-save"><button type="submit" class="button primary"><x-abm-icon name="save"/>Simpan Draf</button><span role="status" class="small" data-grid-status>Tiada perubahan belum disimpan.</span></div>
@endif
</form>
<div class="pagination"><span>Halaman {{ $sources->currentPage() }} daripada {{ $sources->lastPage() }} · {{ $sources->total() }} rekod dalam skop anda</span><div>@if($sources->previousPageUrl())<a href="{{ $sources->previousPageUrl() }}">Sebelumnya</a>@endif @if($sources->nextPageUrl())<a href="{{ $sources->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
@include('abm.estimates.catatan', ['grouped' => false])
@endsection
