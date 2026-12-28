@extends('abm.layout')
@section('title', 'Rumusan Gaji & Emolumen')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Anggaran</p>
        <h1>Rumusan Gaji &amp; Emolumen</h1>
        <p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Kitaran {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('bids.show', $bid->id) }}" title="Kembali ke Senarai Anggaran"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Senarai Anggaran</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="section" aria-labelledby="payroll-summary-heading">
    <div class="section-heading">
        <h2 id="payroll-summary-heading">{{ $preparing ? 'Anggaran Semasa' : 'Anggaran Penghantaran Semasa' }}</h2>
        <p class="small">Paparan rumusan sahaja. Penyedia Anggaran yang diberi akses menyediakan butiran Gaji &amp; Emolumen.</p>
    </div>
    <div class="review-financial-table" role="region" aria-label="Rumusan OS Gaji dan Emolumen" tabindex="0">
        <table>
            <caption class="sr-only">Rumusan Gaji dan Emolumen mengikut Objek Sebagai</caption>
            <thead><tr><th scope="col">OS</th><th scope="col">Butiran Perbelanjaan</th><th scope="col">Status</th><th scope="col" class="numeric">Amaun (RM)</th></tr></thead>
            <tbody>
            @foreach($rows as $row)
                <tr>
                    <th scope="row">OS{{ $row['code'] }}</th>
                    <td>{{ $row['label'] }}</td>
                    <td><span @class(['status-pill', 'positive' => $row['complete']])>{{ $row['complete'] ? 'Lengkap' : ($preparing ? 'Belum Lengkap' : 'Tidak Tersedia') }}</span></td>
                    <td class="numeric"><x-abm-money :amount="$row['amount']" /></td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><th scope="row" colspan="3">Jumlah Gaji &amp; Emolumen</th><td class="numeric"><x-abm-money :amount="$total" /></td></tr></tfoot>
        </table>
    </div>
</section>
@endsection
