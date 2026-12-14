@extends('abm.layout')
@section('title', 'Semakan Cadangan Item')
@section('content')
<div class="page-heading"><h1 id="proposal-review-title">Semakan Cadangan Item</h1></div>
<form method="get" class="search-form proposal-review-filters" aria-label="Tapis cadangan item" data-live-filter="proposal-results">
    <div>
        <label for="proposal-search">Cari item, kategori, OS atau PTJ</label>
        <input id="proposal-search" type="search" name="q" value="{{ $search }}" maxlength="255">
    </div>
    <div>
        <label for="proposal-status">Status</label>
        <select id="proposal-status" name="status">
            <option value="">Semua status</option>
            @foreach(\App\Models\CadanganItemAnggaran::STATUS as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-actions">
        <button class="button primary" type="submit" data-live-filter-submit>Tapis</button>
        <a class="button" href="{{ route('item-proposals.index') }}">Set Semula</a>
    </div>
</form>
<div id="proposal-results" data-live-filter-results>
@if($proposals->isEmpty())
    <p class="empty-state">{{ $search !== '' || $status !== '' ? 'Tiada cadangan sepadan. Cuba penapis lain atau set semula.' : 'Tiada cadangan item.' }}</p>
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
                        <td data-label="Subkategori">{{ $item->kategori }}</td>
                        <th scope="row" data-label="Nama Item">{{ $item->nama }}</th>
                        <td class="numeric" data-label="Harga Seunit"><span><x-abm-money :amount="$item->kadar_cadangan" /></span></td>
                        <td data-label="PTJ Pencadang"><div><strong>{{ $item->ptj->nama }}</strong><div class="small">{{ $item->pemohon->name }}</div></div></td>
                        <td data-label="Tarikh Cadangan"><time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->timezone('Asia/Kuala_Lumpur')->format('d/m/Y') }}</time></td>
                        <td data-label="Status"><x-abm-proposal-status :status="$item->status" /></td>
                        <td data-label="Tindakan"><a class="button" aria-label="{{ $action }} {{ $item->nama }}" href="{{ route('item-proposals.show', [$item->id, 'q'=>$search, 'status'=>$status, 'page'=>$proposals->currentPage()]) }}">{{ $action }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $proposals->links() }}
@endif
</div>
@endsection
