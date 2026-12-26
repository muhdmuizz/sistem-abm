@extends('abm.layout')
@section('title', 'Semak Impak Kadar OS21000')
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">RUJUKAN GLOBAL</p>
        <h1>Semak Impak Kadar OS21000</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('os-rates.edit', [$kitaran, 'padanan' => $input['padanan']] + $osContext) }}" title="Kembali ke Pindaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Pindaan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="form-section">
    @if($result['rate'][0]==='C')<p class="notice">Gred sumber C belum dipadankan. Pindaan ini tidak mewujudkan kelayakan baharu.</p>@endif
    <h2>{{ \App\Services\LabelTuntutanOs21000::display($result['rate'][1]) }}</h2>
    <dl class="proposal-facts">
        <div><dt>Lokasi</dt><dd>{{ $result['rate'][2] }}</dd></div>
        <div><dt>Gred Sumber</dt><dd>{{ $result['rate'][0] }}</dd></div>
        <div><dt>Kadar Semasa</dt><dd><x-abm-money :amount="$result['rate'][3]"/></dd></div>
        <div><dt>Kadar Baharu</dt><dd><x-abm-money :amount="$result['amount']"/></dd></div>
        <div class="proposal-wide"><dt>Alasan pindaan dan rujukan kelulusan</dt><dd>{{ $input['alasan'] }}</dd></div>
    </dl>
</section>
<section class="form-section" aria-labelledby="rate-impact-title">
    <h2 id="rate-impact-title">Butiran Anggaran Terkesan</h2>
    @include('abm.os-rates.global-impact')
    <p class="small">{{ count($result['changes']) }} butiran terkesan dalam Kitaran yang terlibat. Nilai semasa bidaan akan dikemas kini; versi penghantaran asal kekal.</p>
    @if($result['changes'])
        <div class="data-table proposal-list" role="region" aria-labelledby="rate-impact-title" tabindex="0">
            <table>
                <thead><tr><th scope="col">Kitaran</th><th scope="col">Butiran</th><th scope="col">PTJ</th><th scope="col">Anggaran</th><th scope="col">Status Bidaan</th><th scope="col" class="numeric">Sebelum</th><th scope="col" class="numeric">Selepas</th></tr></thead>
                <tbody>
                @foreach($result['changes'] as $row)
                    <tr>
                        <td data-label="Kitaran">{{ $row['tahun'] }}</td>
                        <th scope="row" data-label="Butiran">#{{ $row['id'] }}</th>
                        <td data-label="PTJ">{{ $row['ptj'] }}</td>
                        <td data-label="Anggaran">{{ $row['os'] }}@unless($row['active'])<div class="small">Tidak aktif</div>@endunless</td>
                        <td data-label="Status Bidaan">{{ \App\Services\RuangBidaPeruntukan::STATUS[$row['status']->value] }}</td>
                        <td class="numeric" data-label="Sebelum"><x-abm-money :amount="$row['old']"/></td>
                        <td class="numeric" data-label="Selepas"><x-abm-money :amount="$row['new']"/></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <form class="form-actions" method="post" action="{{ route('os-rates.publish', [$kitaran] + $osContext) }}">
        @csrf
        <input type="hidden" name="confirmation" value="{{ $confirmation }}">
        <button class="button positive-action" type="submit"><x-abm-action-label icon="upload">Sahkan dan Terbitkan Kadar</x-abm-action-label></button>
        <a class="button return-action cancel-action" href="{{ route('os-rates.index', ['kitaran' => $kitaran->id] + $osContext) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
    </form>
</section>
@endsection
