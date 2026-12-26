@extends('abm.layout')
@section('title', 'Pratonton Perbelanjaan Terdahulu')
@section('page-variant', 'workspace')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p>
        <h1>Perbelanjaan Terdahulu {{ $record->tahun }}</h1>
        <p class="intro">{{ $record->nama_fail }} | {{ $record->helaian }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('historical.index') }}"><x-abm-action-label icon="arrow-left">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p role="status" class="notice success">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="home-panel" aria-labelledby="history-summary">
    <h2 id="history-summary">Ringkasan Sumber</h2>
    <dl class="history-facts">
        <dt>Status</dt><dd>{{ match($record->status) {'disahkan'=>'Disahkan','diganti'=>'Diganti',default=>'Draf'} }}</dd>
        <dt>Catatan Sumber</dt><dd>{{ $record->catatan_sumber }}</dd>
        <dt>Rekod Disember Sah</dt><dd>{{ number_format($record->bil_baris) }}</dd>
        <dt>Liputan sumber</dt><dd>{{ $scope->ptj }} PTJ | {{ $scope->program }} Aktiviti Kewangan</dd>
        <dt>Rekod Bulan 1–11 Tidak Diambil Kira</dt><dd>{{ number_format($record->bil_bukan_disember) }}</dd>
        <dt>Jumlah Belanja Bersih (RM)</dt><dd>{{ number_format($record->jumlah_belanja, 2) }}</dd>
        @if($previous)<dt>Versi asal</dt><dd><a href="{{ route('historical.show', $previous->id) }}">Import #{{ $previous->id }}</a> — RM {{ number_format($previous->jumlah_belanja, 2) }}</dd>@endif
        @if($record->disahkan_pada)<dt>Alasan Pengesahan</dt><dd>{{ $record->alasan_pengesahan }}</dd>@endif
    </dl>
    <p class="small">Liputan yang dipaparkan tidak membuktikan kelengkapan tahun. PTJ dan nilai yang tiada dalam sumber bukan sifar; Superadmin mesti menyemak kelengkapan sumber asal.</p>
</section>
@if($record->bil_ralat)
<section class="notice error" aria-labelledby="history-errors">
    <h2 id="history-errors">Ralat Import ({{ $record->bil_ralat }})</h2>
    <p>Betulkan sumber dan muat naik semula. Data ini tidak boleh disahkan atau digunakan dalam Analisis.</p>
    <ul>@foreach($importErrors as $error)<li>Baris {{ $error['baris'] ?: '—' }}: {{ $error['mesej'] }}</li>@endforeach</ul>
    @if($record->bil_ralat > count($importErrors))<p>100 ralat pertama dipaparkan.</p>@endif
</section>
@endif
<section aria-labelledby="history-details">
    <div class="abm-section-heading"><h2 id="history-details">Butiran Disember</h2></div>
    <div class="data-table history-table"><table>
        <thead><tr><th>Baris</th><th>Program</th><th>Kod PTJ</th><th>Aktiviti</th><th>Objek</th><th>Butiran Perbelanjaan</th><th class="numeric">Belanja Bersih (RM)</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr><td data-label="Baris">{{ $row->baris_sumber }}</td><td data-label="Program">{{ $row->program_asal }}</td><td data-label="Kod PTJ">{{ $row->kod_ptj_asal }}<br>{{ $row->nama_ptj_asal }}</td><td data-label="Aktiviti">{{ $row->kod_aktiviti_asal }}</td><td data-label="Objek">{{ $row->kod_objek }}</td><td data-label="Butiran Perbelanjaan">{{ $row->butiran_asal }}</td><td class="numeric" data-label="Belanja Bersih (RM)">{{ number_format($row->belanja_bersih, 2) }}</td></tr>
        @empty <tr><td class="table-empty" colspan="7">Tiada butiran yang sah.</td></tr> @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</section>
@if($record->status === 'draf' && !$record->bil_ralat && $record->bil_baris)
<section class="home-panel" aria-labelledby="history-verification">
    <h2 id="history-verification">Pengesahan Data Akhir Tahun</h2>
    @if($previous)<p class="notice">Pengesahan akan menggantikan versi terdahulu bagi tahun ini. Versi lama dikekalkan dan tidak dicampurkan ke jumlah baharu.</p>@endif
    <form method="post" action="{{ route('historical.verify', $record->id) }}" class="history-import-form" data-confirm="Sahkan sumber Disember yang lengkap untuk Analisis?">
        @csrf
        <label><input type="checkbox" name="lengkap" value="1" required> Saya telah menyemak sumber, liputan PTJ dan memastikan data akhir tahun lengkap.</label>
        <label for="history-reason">Alasan Pengesahan <span aria-hidden="true">*</span></label>
        <textarea id="history-reason" name="alasan" maxlength="1000" required rows="3">{{ old('alasan') }}</textarea>
        <div class="form-actions"><button class="button positive-action" type="submit"><x-abm-action-label icon="check">Sahkan</x-abm-action-label></button></div>
    </form>
</section>
@endif
@endsection
