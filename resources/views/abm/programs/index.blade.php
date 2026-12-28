@extends('abm.layout')
@section('title', 'Program/ Aktiviti')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'index')
@section('content')
<link rel="stylesheet" href="{{ asset('programs.css').'?v=197' }}">
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Bida Peruntukan</p><h1>Program/ Aktiviti</h1><p class="intro">{{ $bid->aktivitiKewangan->nama }} · {{ $bid->ptj->nama }} · {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $origin ? route('estimates.editor', [$bid->id, $origin['asal_anggaran']]) : route('bids.show',$bid->id) }}" title="{{ $origin ? 'Kembali ke Anggaran' : 'Kembali ke Bidaan' }}"><x-abm-action-label icon="arrow-left" :compact="true">{{ $origin ? 'Kembali ke Anggaran' : 'Kembali ke Bidaan' }}</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@include('abm.bids.feedback')
<form class="programme-filters review-filter-toolbar" method="get" action="{{ route('programs.index', $bid->id) }}" aria-label="Tapis Program/ Aktiviti" data-live-filter="programme-results">
    @if($origin)<input type="hidden" name="asal_anggaran" value="{{ $origin['asal_anggaran'] }}">@endif
    @if($tab === 'takwim')
        <input type="hidden" name="paparan" value="takwim">
        <input type="hidden" name="bulan" value="{{ $calendarMonth->month }}">
        @if($calendarDay)<input type="hidden" name="hari" value="{{ $calendarDay->day }}">@endif
    @endif
    <label>PTJ
        <select name="ptj" data-live-filter-context>
            @foreach($ptjs as $ptj)<option value="{{ $ptj->id }}" @selected($ptj->id === $bid->ptj_id)>{{ $ptj->nama }}</option>@endforeach
        </select>
    </label>
    <label>Sektor
        <select name="sektor">
            <option value="">Semua sektor</option>
            @foreach($sectors as $sector)<option value="{{ $sector->id }}" @selected($sector->id === (int) ($filters['sektor'] ?? 0))>{{ $sector->nama }}</option>@endforeach
        </select>
    </label>
    <label>Jenis Program/ Aktiviti
        <select name="jenis">
            <option value="">Semua jenis</option>
            @foreach($types as $type)<option @selected($type === ($filters['jenis'] ?? null))>{{ $type }}</option>@endforeach
        </select>
    </label>
    <label>Kategori Program/ Aktiviti
        <select name="kategori">
            <option value="">Semua kategori</option>
            @foreach($categories as $category)<option @selected($category === ($filters['kategori'] ?? null))>{{ $category }}</option>@endforeach
        </select>
    </label>
    <div class="programme-filter-actions">
        <button class="button primary" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
        <a class="button subtle filter-reset" href="{{ route('programs.index', [$bid->id] + $origin + ($tab === 'takwim' ? (['paparan' => 'takwim', 'bulan' => $calendarMonth->month] + ($calendarDay ? ['hari' => $calendarDay->day] : [])) : [])) }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
    </div>
</form>
<div id="programme-results" data-live-filter-results>
<nav class="report-tabs programme-tabs" aria-label="Paparan Program/ Aktiviti">
    <a class="button {{ $tab === 'senarai' ? 'primary' : 'subtle' }}" href="{{ route('programs.index', [$bid->id] + $filters + $origin) }}" @if($tab === 'senarai') aria-current="page" @endif><x-abm-action-label icon="list">Senarai</x-abm-action-label></a>
    <a class="button {{ $tab === 'takwim' ? 'primary' : 'subtle' }}" href="{{ route('programs.index', [$bid->id] + $filters + $origin + (['paparan' => 'takwim'] + ($calendarMonth ? ['bulan' => $calendarMonth->month] : []))) }}" @if($tab === 'takwim') aria-current="page" @endif><x-abm-action-label icon="calendar">Takwim</x-abm-action-label></a>
</nav>
<div class="programme-results-heading">
    <p class="small" data-live-filter-count>{{ $tab === 'takwim' ? ($calendarDay ? $dayPrograms->count() : $scheduled->count()) : $programs->total() }} Program/ Aktiviti{{ $tab === 'takwim' ? ($calendarDay ? ' pada hari ini' : ' dalam bulan ini') : '' }}</p>
    @if($editable)<a class="button primary" href="{{ route('programs.create',[$bid->id] + $origin) }}"><x-abm-action-label icon="plus">Tambah Program/ Aktiviti</x-abm-action-label></a>@endif
</div>
@if(!$editable)<p class="notice">Paparan sahaja. Penyediaan memerlukan Penyedia Anggaran, Bidaan aktif dalam status penyediaan dan Fasa yang dibuka.</p>@endif
@if($tab === 'takwim')
    @include('abm.programs.calendar')
@elseif($programs->isEmpty())
@if($filters)
<section class="empty-state"><h2>Tiada Program/ Aktiviti sepadan dengan penapis.</h2><p>Ubah pilihan atau gunakan Set Semula.</p></section>
@else
<section class="empty-state"><h2>Tiada Program/ Aktiviti dalam skop anda.</h2><p>Program/ Aktiviti yang disimpan akan dipaparkan di sini.</p></section>
@endif
@else
<div class="data-table program-list"><table>
<caption class="sr-only">Senarai Program/ Aktiviti. Anggaran kos merangkumi butiran lengkap yang boleh diakses.</caption>
<thead><tr>
    <th scope="col">Program/ Aktiviti</th><th scope="col">Sektor</th><th scope="col">Tarikh</th>
    <th scope="col">OS Terlibat</th><th scope="col" class="grid-numeric">Anggaran Kos (RM)</th><th scope="col">Tindakan</th>
</tr></thead><tbody>
@foreach($programs as $entry)
@php($budget = $budgets[$entry->id])
@php($canEdit = $editable && $places->contains('id', $entry->tempat_bertugas_id))
<tr>
    <td data-label="Program/ Aktiviti"><div><strong>{{ $entry->nama ?? 'Draf tanpa nama' }}</strong><div class="small">{{ $entry->jenis ?? 'Jenis belum dipilih' }} · {{ $entry->kategori ?? 'Kategori belum dipilih' }}</div></div></td>
    <td data-label="Sektor">{{ $entry->tempatBertugas->nama }}</td>
    <td data-label="Tarikh"><span>{{ $entry->tarikh_mula?->format('d/m/Y') ?? 'Belum ditetapkan' }}@if($entry->tarikh_tamat) – {{ $entry->tarikh_tamat->format('d/m/Y') }}@endif</span></td>
    <td data-label="OS Terlibat">
        @if($budget['os']->isNotEmpty())
            <ul class="programme-os-pills" role="list">
                @foreach($budget['os'] as $os)
                    @php($label = match ($os->butiran_perbelanjaan) {
                        \App\Services\PilihanOsProgram::IKTISAS => 'Umum',
                        \App\Services\PilihanOsProgram::PAKEJ => 'Pakej',
                        default => $os->butiran_perbelanjaan,
                    })
                    @php($estimate = $estimates->get($os->id))
                    <li>
                        <a class="status-pill" title="{{ $os->label() }}" href="{{ $estimate?->diaktifkan
                            ? route('estimates.editor', [$bid->id, $estimate->id, 'program' => $entry->id])
                            : route('programs.edit', [$bid->id, $entry->id]).'#program-budget' }}">OS{{ $os->kod_objek }} · {{ $label }}</a>
                    </li>
                @endforeach
            </ul>
        @else — @endif
    </td>
    <td data-label="Anggaran Kos (RM)" class="grid-numeric"><span>@if($budget['total'] !== null)<x-abm-money :amount="$budget['total']" />@else — @endif</span></td>
    <td data-label="Tindakan"><div class="programme-row-actions">
        <a class="button icon-button" href="{{ route('programs.edit', [$bid->id, $entry->id] + $origin) }}" title="{{ $canEdit ? 'Pinda' : 'Lihat' }}" aria-label="{{ $canEdit ? 'Pinda' : 'Lihat' }} {{ $entry->nama ?? 'draf tanpa nama' }}"><x-abm-icon :name="$canEdit ? 'pencil' : 'chevron'"/></a>
        @if($canEdit)
            <a class="button icon-button subtle danger" href="{{ route('programs.delete-form', [$bid->id, $entry->id]) }}" title="Padam" aria-label="Padam {{ $entry->nama ?? 'draf tanpa nama' }}"><x-abm-icon name="trash"/></a>
        @endif
    </div></td>
</tr>
@endforeach
</tbody></table></div>
<div class="pagination"><span>Halaman {{ $programs->currentPage() }} daripada {{ $programs->lastPage() }}</span><div>@if($programs->previousPageUrl())<a href="{{ $programs->previousPageUrl() }}">Sebelumnya</a>@endif @if($programs->nextPageUrl())<a href="{{ $programs->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
@endif
</div>
@endsection
