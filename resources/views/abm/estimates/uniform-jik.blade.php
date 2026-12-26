@extends('abm.layout')
@section('title', 'OS27000 · Pakaian Seragam')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p><h1>OS27000 · Pakaian Seragam</h1>
        <p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('bids.show', $bid->id) }}" title="Kembali ke Senarai Anggaran"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai Anggaran</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@include('abm.estimates.navigation')
<section class="section" aria-labelledby="uniform-heading">
    <div class="page-heading">
        <div><h2 id="uniform-heading">Pakaian Seragam dan Kasut</h2>
            <p class="intro">Bil. Perjawatan diambil daripada JIK Pejabat JPNT. Butiran ini tidak boleh dipinda di sini.</p></div>
        @if($canOpenJik)
            <a class="button primary" href="{{ route('gaji.permanent', ['bid' => $bid->id, 'tab' => 'jik']) }}" title="Buka JIK"><x-abm-action-label icon="folder-open" :compact="true">Buka JIK</x-abm-action-label></a>
        @elseif($canEditJik)
            <a class="button" href="{{ route('bids.show', $bid->id) }}"><x-abm-action-label icon="review">Semak pengaktifan Gaji &amp; Emolumen</x-abm-action-label></a>
        @endif
    </div>
    @if(!$preparing)
        <p class="notice">Rujuk Semakan Bidaan untuk butiran dalam versi penghantaran.</p>
    @elseif(!$canRead)
        <p class="notice">Butiran ini menggunakan skop seluruh JPNT. Rujuk Penyedia Anggaran yang diberi akses JPNT.</p>
    @elseif($uniform['issue'])
        <p class="notice">{{ $uniform['issue'] }}</p>
        @if(!$canOpenJik && !$canEditJik)<p>Rujuk Penyedia Anggaran yang diberi akses kepada JIK.</p>@endif
    @else
        <div class="review-financial-table" role="region" aria-label="Butiran Pakaian Seragam dan Kasut" tabindex="0">
            <table>
                <caption class="sr-only">Anggaran daripada JIK, Pejabat JPNT</caption>
                <thead><tr><th scope="col">Jawatan</th><th scope="col">Jenis Bekalan</th>
                    <th scope="col" class="numeric">Bil. Perjawatan</th><th scope="col" class="numeric">Bil. Pasang</th>
                    <th scope="col" class="numeric">Kadar</th><th scope="col" class="numeric">Anggaran Setahun</th></tr></thead>
                <tbody>@foreach($uniform['rows'] as $row)
                    <tr><th scope="row">{{ mb_convert_case($row['jawatan'], MB_CASE_TITLE, 'UTF-8') }}</th>
                        <td>{{ $row['kategori1'] }}</td><td class="numeric">{{ $row['bil_unit'] }}</td>
                        <td class="numeric">{{ $row['kekerapan'] }}</td><td class="numeric"><x-abm-money :amount="$row['kadar']" /></td>
                        <td class="numeric"><x-abm-money :amount="$row['amaun']" /></td></tr>
                @endforeach</tbody>
                <tfoot><tr><th scope="row" colspan="5">Jumlah</th><td class="numeric"><x-abm-money :amount="$uniform['total']" /></td></tr></tfoot>
            </table>
        </div>
    @endif
</section>
@endsection
