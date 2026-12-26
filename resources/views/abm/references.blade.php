@extends('abm.layout')
@section('title', $title)
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p>
        <h1>{{ $title }}</h1>
        <p class="intro">{{ $canManage ? 'Semak dan urus rujukan sistem.' : 'Rujukan sistem' }}</p>
    </x-slot:heading>
    @if($section==='aktiviti')<a class="button" href="{{ route('structure.index') }}"><x-abm-action-label icon="link">{{ $canManage ? 'Urus Pemetaan Aktiviti–OS' : 'Lihat Pemetaan Aktiviti–OS' }}</x-abm-action-label></a>@endif
</x-abm-page-header>
@if($canManage && $section === 'os')<p class="notice">Status rujukan tidak memberikan kebenaran akses OS. POL dan AMal dikecualikan daripada pelaksanaan.</p>@endif
@if($section === 'os')
    <form class="search-form review-filter-toolbar os-reference-filters" method="get" action="{{ route('references', 'os') }}" data-live-filter="reference-results">
        <label for="reference-search">Cari OS
            <x-abm-reference-search id="reference-search" :value="$search" placeholder="Kod atau butiran OS"/>
        </label>
        @if($canManage) <label for="os-reference-status">Status Rujukan
            <select id="os-reference-status" name="status">
                <option value="">Semua</option>
                <option value="tersedia" @selected(($filters['status'] ?? '') === 'tersedia')>Rujukan tersedia</option>
                <option value="dikecualikan" @selected(($filters['status'] ?? '') === 'dikecualikan')>Dikecualikan</option>
            </select>
        </label>
        @endif
        <label for="os-reference-sort">Susun
            <select id="os-reference-sort" name="susun">
                <option value="">Kod Objek menaik</option>
                <option value="kod-turun" @selected(isset($filters['susun']))>Kod Objek menurun</option>
            </select>
        </label>
        <button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
        <a class="button subtle filter-reset" href="{{ route('references', 'os') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
    </form>
@else
    <form class="search-form review-filter-toolbar os-reference-filters" method="get" action="{{ route('references', $section) }}" data-live-filter="reference-results">
        <label for="reference-search">Cari {{ $title }}
            <x-abm-reference-search id="reference-search" :value="$search" :placeholder="$section === 'ptj' ? 'Nama atau kod PTJ' : ($section === 'aktiviti' ? 'Nama / singkatan' : 'Nama tempat')"/>
        </label>
        @foreach($filterOptions as $field => [$label, , $values])
            <label for="reference-filter-{{ $field }}">{{ $label }}
                <select id="reference-filter-{{ $field }}" name="{{ $field }}">
                    <option value="">Semua</option>
                    @foreach($values as $value => $text)
                        <option value="{{ $value }}" @selected(($filters[$field] ?? '') === (string) $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
        <a class="button subtle filter-reset" href="{{ route('references', $section) }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
    </form>
@endif
<div id="reference-results" data-live-filter-results>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($section === 'os')
    <div class="bid-section-heading os-list-heading">
        <p class="small" data-live-filter-count>{{ number_format($records->total()) }} rekod rujukan</p>
        @if($canManage)<a class="button primary" href="{{ route('os-catalogue.create', $filters + ['page' => $records->currentPage()]) }}" title="Tambah OS"><x-abm-action-label icon="plus" :compact="true">Tambah OS</x-abm-action-label></a>@endif
    </div>
@else
    <div class="bid-section-heading os-list-heading">
        <p class="small" data-live-filter-count>{{ number_format($records->total()) }} rekod rujukan</p>
        @if($canManage)<a class="button primary" href="{{ route('organisational-references.create', ['section' => $section] + $filters + ['page' => $records->currentPage()]) }}"><x-abm-icon name="plus"/>Tambah {{ $title }}</a>@endif
    </div>
@endif
<div @class(['data-table', 'os-reference-table' => $section === 'os', 'reference-list-table' => $section !== 'os'])><table><caption class="sr-only">Senarai {{ $title }}</caption><thead><tr>@foreach($headers as $header)<th scope="col" @class(['os-mapping-count' => $section === 'os' && $loop->index === 2, 'reference-number' => $section === 'aktiviti' && $loop->index === 2])>{{ $header }}</th>@endforeach
@unless($section === 'os')<th scope="col">Status Rujukan</th>@endunless
@if($canManage || $section === 'os')<th class="reference-action-heading" scope="col">Tindakan</th>@endif
</tr></thead><tbody>
@forelse($rows as $row)
    <tr>
        @foreach($row as $cell)<td @class(['os-mapping-count' => $section === 'os' && $loop->index === 2, 'reference-number' => $section === 'aktiviti' && $loop->index === 2]) data-label="{{ $headers[$loop->index] }}">{{ $cell }}</td>@endforeach
        @if($section === 'os')
            @include('abm.os-catalogue.actions', ['os' => $records[$loop->index], 'context' => $filters + ['page' => $records->currentPage()]])
        @else
            @php($reference = $records[$loop->index])
            <td data-label="Status Rujukan">
                <span @class(['status-pill', 'positive' => $reference->nyahaktif_pada === null])>{{ $reference->nyahaktif_pada === null ? 'Aktif' : 'Tidak aktif' }}</span>
            </td>
            @if($canManage) @include('abm.reference-lifecycle-actions', [
                'action' => $lifecycleActions[$reference->id],
                'context' => $filters + ['page' => $records->currentPage()],
            ]) @endif
        @endif
    </tr>
@empty<tr><td class="table-empty" colspan="{{ count($headers) + ($section === 'os' ? 1 : (1 + (int) $canManage)) }}">{{ $search !== '' || $filters ? 'Tiada rekod sepadan. Cuba carian atau penapis lain.' : 'Tiada rekod rujukan tersedia.' }}</td></tr>@endforelse
</tbody></table></div>
<x-abm-compact-pager :paginator="$records" :live="$section === 'os'"/>
</div>
@endsection
