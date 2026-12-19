@extends('abm.layout')
@section('title', 'Kadar Rujukan OS21000')
@section('content')
<div class="page-heading proposal-heading">
    <h1 id="os-rates-title">Kadar Rujukan OS21000</h1>
    <a class="button" href="{{ route('references', 'os') }}"><x-abm-icon name="arrow-left"/>Kembali ke OS</a>
</div>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
<form class="search-form review-filter-toolbar" method="get" action="{{ route('os-rates.index') }}" data-live-filter="os-rate-results" aria-label="Tapis kadar rujukan">
    <div>
        <label for="rates-cycle">Kitaran ABM</label>
        <select name="kitaran" id="rates-cycle">
            <option value="">Rujukan asal</option>
            @foreach($cycles as $entry)
                <option value="{{ $entry->id }}" @selected($cycle?->id === $entry->id)>{{ $entry->tahun }}</option>
            @endforeach
        </select>
    </div>
    @foreach(['kategori' => 'Tuntutan', 'lokasi' => 'Lokasi', 'gred' => 'Gred Sumber'] as $field => $label)
        <div>
            <label for="rates-{{ $field }}">{{ $label }}</label>
            <select name="{{ $field }}" id="rates-{{ $field }}">
                <option value="">Semua</option>
                @foreach($options[$field] as $value)
                    <option value="{{ $value }}" @selected(($filters[$field] ?? null) === $value)>{{ $field === 'kategori' ? \App\Services\LabelTuntutanOs21000::display($value) : $value }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
    <div class="form-actions">
        <button class="button" type="submit" data-live-filter-submit>Tapis</button>
        <a class="button" href="{{ route('os-rates.index') }}">Set Semula</a>
    </div>
</form>
<div id="os-rate-results" data-live-filter-results>
    @unless($cycle)<p class="small">Pilih Kitaran ABM untuk meminda kadar.</p>@endunless
    <p class="small" data-live-filter-count>{{ $records->total() }} kadar rujukan</p>
    <div class="data-table proposal-list" role="region" aria-labelledby="os-rates-title" tabindex="0">
        <table>
            <thead><tr><th scope="col">Tuntutan</th><th scope="col">Lokasi</th><th scope="col">Gred Sumber</th><th scope="col" class="numeric">Kadar</th>@if($cycle)<th scope="col">Tindakan</th>@endif</tr></thead>
            <tbody>
            @forelse($records as $row)
                @php([$grade, $category, $location, $amount] = $row)
                <tr>
                    <th scope="row" data-label="Tuntutan">{{ \App\Services\LabelTuntutanOs21000::display($category) }}</th>
                    <td data-label="Lokasi">{{ $location }}</td>
                    <td data-label="Gred Sumber">{{ $grade === '' ? '—' : $grade }}</td>
                    <td class="numeric" data-label="Kadar">@if($amount !== '')<x-abm-money :amount="$amount"/>@else<span class="small">Tiada kadar rujukan</span>@endif</td>
                    @if($cycle)
                        <td data-label="Tindakan">
                            @if(\App\Services\RujukanKadarPerjalanan::publishable($row))
                                <a class="button" href="{{ route('os-rates.edit', [$cycle, 'padanan' => \App\Services\RujukanKadarPerjalanan::key($row)]) }}"
                                    aria-label="Pinda kadar {{ \App\Services\LabelTuntutanOs21000::display($category) }}, {{ $location }}, gred {{ $grade }}">Pinda</a>
                            @elseif($grade === 'C')
                                <span class="small">Padanan gred belum ditetapkan</span>
                            @else
                                <span aria-hidden="true">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td class="table-empty" colspan="{{ $cycle ? 5 : 4 }}">Tiada kadar sepadan dengan penapis.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $records->links() }}
</div>
@endsection
