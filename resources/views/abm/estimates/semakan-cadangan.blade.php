@extends('abm.layout')
@section('title', 'Semakan Cadangan Item')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Pentadbiran</p>
        <h1 id="proposal-review-title">Semakan Cadangan Item</h1>
        <p class="intro">Semak cadangan item yang dihantar.</p>
    </x-slot:heading>
</x-abm-page-header>
<form method="get" action="{{ route('item-proposals.index') }}" class="search-form proposal-review-filters" aria-label="Tapis cadangan item" data-live-filter="proposal-results">
    @foreach(['os' => 'OS', 'kategori' => 'Kategori', 'subkategori' => 'Subkategori', 'ptj' => 'PTJ Pencadang', 'status' => 'Status'] as $name => $label)
        <div>
            <label for="proposal-filter-{{ $name }}">{{ $label }}</label>
            <select id="proposal-filter-{{ $name }}" name="{{ $name }}">
                <option value="">Semua</option>
                @foreach($options[$name] as $value => $option)
                    <option value="{{ $value }}" @selected(($filters[$name] ?? '') === (string) $value)>{{ $option }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
    <div class="form-actions">
        <button class="button primary" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
        <a class="button subtle filter-reset" href="{{ route('item-proposals.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
    </div>
</form>
<div id="proposal-results" data-live-filter-results>
@if($proposals->isEmpty())
    <p class="empty-state">{{ $filters ? 'Tiada cadangan sepadan. Cuba penapis lain atau set semula.' : 'Tiada cadangan item.' }}</p>
@else
    <p class="small" data-live-filter-count>{{ $proposals->total() }} cadangan</p>
    <div class="data-table proposal-list" role="region" aria-labelledby="proposal-review-title" tabindex="0">
        <table>
            <thead>
                <tr>
                    <th scope="col" class="numeric">Bil.</th>
                    <th scope="col">OS</th>
                    <th scope="col">Subkategori</th>
                    <th scope="col">Nama Item</th>
                    <th scope="col" class="numeric">Harga Seunit</th>
                    <th scope="col">PTJ Pencadang</th>
                    <th scope="col">Tarikh Cadangan</th>
                    <th scope="col">Status</th>
                    <th scope="col">Tindakan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($proposals as $item)
                    @php($action = $item->status === 'menunggu' ? 'Semak' : 'Lihat')
                    <tr>
                        <td class="numeric" data-label="Bil.">{{ $proposals->firstItem() + $loop->index }}</td>
                        <td class="proposal-os-code" data-label="OS">OS{{ $item->kod_os }}</td>
                        <td data-label="Subkategori"><div>{{ $item->subkategoriCadangan() ?? '—' }}<div class="small">Kategori: {{ $item->kategoriCadangan() }}</div></div></td>
                        <th scope="row" data-label="Nama Item">{{ $item->nama }}</th>
                        <td class="numeric" data-label="Harga Seunit"><span><x-abm-money :amount="$item->kadar_cadangan" /></span></td>
                        <td data-label="PTJ Pencadang"><div><strong>{{ $item->ptj->nama }}</strong><div class="small">{{ $item->pemohon->name }}</div></div></td>
                        <td data-label="Tarikh Cadangan"><time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->timezone('Asia/Kuala_Lumpur')->format('d/m/Y') }}</time></td>
                        <td data-label="Status"><x-abm-proposal-status :status="$item->status" /></td>
                        <td data-label="Tindakan"><a class="button" aria-label="{{ $action }} {{ $item->nama }}" href="{{ route('item-proposals.show', [$item->id, 'page' => $proposals->currentPage()] + $filters) }}"><x-abm-action-label :icon="$action === 'Lihat' ? 'eye' : 'review'" :compact="true">{{ $action }}</x-abm-action-label></a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $proposals->links() }}
@endif
</div>
@endsection
