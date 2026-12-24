@extends('abm.layout')
@section('title','OS'.$os->kod_objek.' — '.(($mystepFamily ?? false) ? 'MySTEP' : $os->butiran_perbelanjaan))
@section('cycle-context','Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
@php($origin = app(\App\Services\KonteksNavigasiProgram::class)->asal(request(), $bid))
<link rel="stylesheet" href="{{ asset('anggaran-grid.css').'?v=156' }}">
<script src="{{ asset('abm-money.js') }}" defer></script>
<script src="{{ asset('anggaran-grid.js').'?v=158' }}" defer></script>
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p><h1>OS{{ $os->kod_objek }} — {{ ($mystepFamily ?? false) ? 'MySTEP' : $os->label() }}</h1><p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <a class="button subtle return-action" href="{{ $program ? route('programs.edit',[$bid->id,$program->id] + $origin) : (($mystepFamily ?? false) ? route('mystep.show',$bid->id) : route('estimates.show',[$bid->id,$estimate->id])) }}"><x-abm-action-label icon="arrow-left" :compact="true">{{ $program ? 'Kembali ke Program/ Aktiviti' : 'Kembali ke Anggaran' }}</x-abm-action-label></a>
</x-abm-page-header>
@if($standaloneUmum ?? false)
<section class="grid-toolbar" aria-label="Paparan Anggaran Umum">
    <h2>Butiran Bebas</h2>
    <a class="button" href="{{ route('estimates.editor', [$bid->id, $estimate->id]) }}"><x-abm-action-label icon="file">Butiran Program/ Aktiviti</x-abm-action-label></a>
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
@if($photocopier ?? false)
<p class="notice">Butiran sewaan ini dipautkan kepada Bacaan Meter. Butiran bersama dikemas kini melalui sewaan; nilai kewangan meter diisi berasingan.</p>
@if($editable)<div class="grid-toolbar"><a class="button" href="{{ route('fotostat.links',$bid->id) }}"><x-abm-action-label icon="link">Pautan Bacaan Meter</x-abm-action-label></a><a class="button caution" href="{{ route('fotostat.deactivate-form',$bid->id) }}"><x-abm-action-label icon="power-off">Nyahaktifkan Pasangan</x-abm-action-label></a></div>@endif
@endif
@if(($dependentMeter ?? false) && !($pairActive ?? true))<p class="notice">Aktifkan pasangan melalui OS24000 Sewaan Mesin Fotostat dan Riso sebelum menyediakan Bacaan Meter.</p>@endif
<form data-anggaran-grid data-track-unsaved method="post" action="{{ ($mystepFamily ?? false) ? route('mystep.save',$bid->id) : route('estimates.editor-save',[$bid->id,$estimate->id] + ($program ? ['program'=>$program->id] + $origin : (($standaloneUmum ?? false) ? ['bebas'=>1] : []))) }}"
 data-mystep-family="{{ ($mystepFamily ?? false) ? 'yes' : 'no' }}" data-program-choices="{{ json_encode($programChoices ?? []) }}" data-program-id="{{ $program?->id }}" data-headcount-driven="{{ in_array($os->kod_objek,['14000','21000'],true) ? 'yes' : 'no' }}" data-records="{{ json_encode($records) }}" data-places="{{ json_encode($places) }}" data-references="{{ json_encode($references) }}"
 data-columns="{{ json_encode($columns) }}" data-reference-selector="{{ $referenceSelector }}" data-reference-child-selector="{{ $referenceChildSelector }}"
 data-editable="{{ $editable ? 'yes' : 'no' }}" data-bid-revision="{{ $bid->semakan }}" data-estimate-revision="{{ $estimate->semakan }}">
@csrf
<div class="notice error" role="alert" tabindex="-1" data-grid-error hidden></div>
<div class="notice error" role="alert" data-grid-paste-error hidden></div>
@if($editable)
@if($program && in_array($os->kod_objek,['14000','21000'],true))<p class="notice">Bilangan baris ditentukan oleh Seksyen D Program/ Aktiviti. Ubah bilangan di Program/ Aktiviti.</p>@else<div class="grid-toolbar">@unless($dependentMeter ?? false)<label>Tambah baris<input type="number" min="1" step="1" value="5" data-grid-add-count></label><button type="button" class="button info-action" data-grid-add title="Tambah Baris"><x-abm-action-label icon="plus" :compact="true">Tambah Baris</x-abm-action-label></button><button type="button" class="button info-action" data-grid-copy data-copy-action title="Salin Baris Dipilih" aria-label="Salin Baris Dipilih — Jadual Butiran Anggaran"><x-abm-action-label icon="copy-row" :compact="true">Salin Baris Dipilih</x-abm-action-label></button>@endunless<button type="button" class="button caution" data-grid-remove><x-abm-action-label icon="trash">Padam Baris Dipilih</x-abm-action-label></button><button type="button" class="button positive-action" data-grid-undo hidden><x-abm-action-label icon="x">Batal Padam</x-abm-action-label></button>
@if($canPropose ?? false)
    <a class="button grid-proposal-action" href="{{ route('estimates.item-proposals', [$bid->id, $estimate->id]) }}"><x-abm-action-label icon="file-plus">Cadangan Item Baharu</x-abm-action-label></a>
@endif
</div>@endif
@endif
<div class="anggaran-grid-scroll" tabindex="0" role="region" aria-label="Jadual Butiran Anggaran boleh ditatal mendatar">
@php($visibleColumns = array_filter($columns, fn ($column) => empty($column["hidden"])))
<table class="anggaran-grid" style="min-width:{{ 160+array_sum(array_column($visibleColumns,'width')) }}px"><caption class="sr-only">Butiran Anggaran dengan identiti baris tersimpan</caption><colgroup><col style="width:60px"><col style="width:100px">@foreach($visibleColumns as $column)<col style="width:{{ $column['width'] }}px">@endforeach</colgroup><thead><tr><th scope="col"><input type="checkbox" data-select-all="[data-row-select]" aria-label="Pilih semua rekod pada jadual ini" disabled></th><th>Rujukan</th>@foreach($visibleColumns as $column)<th @class(['grid-numeric'=>($column['numeric'] ?? false) || $column['type']==='decimal'])>{{ $column['label'] }}</th>@endforeach</tr></thead><tbody data-grid-body></tbody></table>
</div>
<p class="empty-state" data-grid-empty>Tiada Butiran Anggaran. Tambah baris untuk mula menyediakan draf.</p>
@if($os->kod_objek === '15000' && $os->butiran_perbelanjaan === 'Bayaran Perubatan')
    @php($contractRecords = collect($records)->filter(fn ($row) => ($row['kategori1'] ?? null) === \App\Services\DefinisiPerubatan::KIDNEY && (!empty($row['tarikh_mula']) || !empty($row['tarikh_tamat']))))
    @if($contractRecords->isNotEmpty())
        <details class="notice grid-contract-reference" data-medical-contract-reference>
            <summary>Butiran Kontrak (Rujukan)</summary>
            <p class="small">Tarikh tersimpan tidak menentukan Bilangan Bulan atau jumlah anggaran.</p>
            <ul>
                @foreach($contractRecords as $row)
                    <li>
                        <strong>Butiran #{{ $row['butiran_id'] }}</strong>:
                        Tarikh Mula {{ $row['tarikh_mula'] ? implode('/', array_reverse(explode('-', $row['tarikh_mula']))) : '—' }};
                        Tarikh Tamat {{ $row['tarikh_tamat'] ? implode('/', array_reverse(explode('-', $row['tarikh_tamat']))) : '—' }}
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
@endif
<noscript><p class="notice error">Aktifkan JavaScript untuk menggunakan jadual Butiran Anggaran.</p></noscript>
@if($editable)
@if($needsReason)<x-abm-override-reason id="editor-reason" />@endif
<div class="grid-save"><button type="submit" class="button primary" title="Simpan Draf"><x-abm-action-label icon="save" :compact="true">Simpan Draf</x-abm-action-label></button><span role="status" class="small" data-grid-status>Tiada perubahan belum disimpan.</span></div>
@endif
</form>
<div class="pagination"><span>Halaman {{ $sources->currentPage() }} daripada {{ $sources->lastPage() }} · {{ $sources->total() }} rekod dalam skop anda</span><div>@if($sources->previousPageUrl())<a href="{{ $sources->previousPageUrl() }}">Sebelumnya</a>@endif @if($sources->nextPageUrl())<a href="{{ $sources->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
@include('abm.estimates.catatan', ['grouped' => false])
@endsection
