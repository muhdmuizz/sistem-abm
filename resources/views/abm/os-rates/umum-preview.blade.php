@extends('abm.layout')
@section('title', 'Semak Impak Rujukan '.($familyTitle ?? 'OS29000 Umum'))
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">RUJUKAN GLOBAL</p><h1>Semak Impak Rujukan {{ $familyTitle ?? 'OS29000 Umum' }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('os-rates.edit', [$kitaran, 'padanan' => $input['padanan']] + $osContext) }}" title="Kembali ke Pindaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Pindaan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="form-section">
    <h2>{{ $result['rate']['label'] }}</h2>
    @if(array_key_exists('mapped',$result['rate']) && !$result['rate']['mapped'])<p class="notice">Rujukan belum mempunyai padanan pengiraan. Pindaan ini tidak mewujudkan kelayakan baharu; tiada bidaan diubah tanpa padanan yang diluluskan.</p>@endif
    <dl class="proposal-facts">
        @empty($rateOnly)<div><dt>Nama paparan selepas pindaan</dt><dd>{{ $result['label'] }}</dd></div>@endempty
        @if($result['rate']['grade'])<div><dt>Kumpulan Gred</dt><dd>{{ $result['rate']['grade'] }}</dd></div>@endif
        @if($result['amount'] !== null)
            <div><dt>Kadar Semasa</dt><dd>@if(($result['rate']['unit'] ?? '')==='%'){{ $result['rate']['amount'] }}% @else<x-abm-money :amount="$result['rate']['amount']"/>@endif</dd></div>
            <div><dt>Kadar Baharu</dt><dd>@if(($result['rate']['unit'] ?? '')==='%'){{ $result['amount'] }}% @else<x-abm-money :amount="$result['amount']"/>@endif</dd></div>
        @endif
        <div class="proposal-wide"><dt>Alasan pindaan dan rujukan kelulusan</dt><dd>{{ $input['alasan'] }}</dd></div>
    </dl>
</section>
<section class="form-section" aria-labelledby="rate-impact-title">
    <h2 id="rate-impact-title">Butiran Anggaran Terkesan</h2>
    @include('abm.os-rates.global-impact')
    <p class="small">{{ count($result['changes']) }} butiran dalam {{ count($result['bids']) }} bidaan berubah. Anggaran semasa dikira semula; versi penghantaran asal tidak diubah.</p>
    @if($result['changes'])
        <div class="data-table proposal-list" role="region" aria-labelledby="rate-impact-title" tabindex="0">
            <table>
                <thead><tr><th scope="col">Kitaran</th><th scope="col">Butiran</th><th scope="col">PTJ</th><th scope="col">Status Bidaan</th><th scope="col" class="numeric">Sebelum</th><th scope="col" class="numeric">Selepas</th></tr></thead>
                <tbody>@foreach($result['changes'] as $row)
                    <tr>
                        <td data-label="Kitaran">{{ $row['tahun'] }}</td>
                        <th scope="row" data-label="Butiran">{{ $row['label'] ?? '#'.$row['id'] }}</th>
                        <td data-label="PTJ">{{ $row['ptj'] }}</td>
                        <td data-label="Status Bidaan">{{ \App\Services\RuangBidaPeruntukan::STATUS[$row['status']] }}@unless($row['active'])<div class="small">Tidak aktif</div>@endunless</td>
                        <td class="numeric" data-label="Sebelum"><x-abm-money :amount="$row['old']"/></td>
                        <td class="numeric" data-label="Selepas"><x-abm-money :amount="$row['new']"/></td>
                    </tr>
                @endforeach</tbody>
            </table>
        </div>
    @endif
    <form class="form-actions" method="post" action="{{ route('os-rates.publish', [$kitaran] + $osContext) }}">
        @csrf
        <input type="hidden" name="confirmation" value="{{ $confirmation }}">
        <button class="button positive-action" type="submit"><x-abm-action-label icon="upload">Sahkan dan Terbitkan Rujukan</x-abm-action-label></button>
        <a class="button return-action cancel-action" href="{{ route('os-rates.index', ['kitaran' => $kitaran->id] + $osContext) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>
    </form>
</section>
@endsection
