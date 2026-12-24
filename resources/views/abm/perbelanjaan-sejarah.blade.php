@extends('abm.layout')
@section('title', 'Perbelanjaan Terdahulu')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p>
        <h1>Perbelanjaan Terdahulu</h1>
        <p class="intro">Urus sumber perbelanjaan sebenar pada peringkat PTJ bagi Analisis Bidaan.</p>
    </x-slot:heading>
</x-abm-page-header>
@if($errors->any())
    <div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<section class="home-panel" aria-labelledby="import-heading">
    <h2 id="import-heading">Import Data</h2>
    <p class="small">Muat naik fail XLSX tahun kewangan. Hanya Bulan 12 digunakan; Belanja Bersih ialah perbelanjaan terkumpul. Pratonton tidak mengubah Anggaran atau Bidaan.</p>
    <form method="post" action="{{ route('historical.store') }}" enctype="multipart/form-data" class="history-import-form">
        @csrf
        <label for="history-year">Tahun Kewangan <span aria-hidden="true">*</span></label>
        <input id="history-year" name="tahun" type="number" min="1900" max="{{ now('Asia/Kuala_Lumpur')->year }}" value="{{ old('tahun') }}" required>
        <label for="history-file">Fail Excel (.xlsx) <span aria-hidden="true">*</span></label>
        <input id="history-file" name="fail" type="file" accept=".xlsx" required aria-describedby="history-filename-note">
        <p class="small" id="history-filename-note">Gunakan helaian tahun yang berkenaan. Had pelayan semasa: {{ ini_get('upload_max_filesize') }}.</p>
        <label for="history-sheet">Nama Helaian (jika diperlukan)</label>
        <input id="history-sheet" name="helaian" maxlength="100" value="{{ old('helaian') }}" placeholder="Contoh: 2025">
        <label for="history-source">Catatan Sumber <span aria-hidden="true">*</span></label>
        <textarea id="history-source" name="catatan_sumber" maxlength="1000" required rows="3" placeholder="Nyatakan sumber dan tarikh akhir tahun.">{{ old('catatan_sumber') }}</textarea>
        <div class="form-actions"><button class="button primary" type="submit"><x-abm-action-label icon="upload">Pratonton Import</x-abm-action-label></button></div>
    </form>
</section>
<section aria-labelledby="history-list">
    <div class="abm-section-heading"><h2 id="history-list">Sejarah Import</h2></div>
    <div class="data-table history-table"><table>
        <thead><tr><th>Tahun</th><th>Fail / Helaian</th><th>Status</th><th class="numeric">Bil. Rekod</th><th class="numeric">Belanja Bersih (RM)</th><th class="abm-action-heading">Tindakan</th></tr></thead>
        <tbody>
        @forelse($imports as $item)
            <tr><td data-label="Tahun">{{ $item->tahun }}</td><td data-label="Fail / Helaian">{{ $item->nama_fail }}<br><span class="small">{{ $item->helaian }}</span></td>
            <td data-label="Status">{{ match($item->status) {'disahkan'=>'Disahkan','diganti'=>'Diganti',default=>$item->bil_ralat ? 'Draf (Ralat)' : 'Draf'} }}</td>
            <td class="numeric" data-label="Bil. Rekod">{{ number_format($item->bil_baris) }}</td><td class="numeric" data-label="Belanja Bersih (RM)">{{ number_format($item->jumlah_belanja, 2) }}</td>
            <td class="abm-action-cell" data-label="Tindakan"><a class="button info-action" href="{{ route('historical.show', $item->id) }}" title="Lihat"><x-abm-action-label icon="eye" :compact="true">Lihat</x-abm-action-label></a></td></tr>
        @empty <tr><td class="table-empty" colspan="6">Tiada sumber perbelanjaan terdahulu.</td></tr> @endforelse
        </tbody>
    </table></div>
    {{ $imports->links() }}
</section>
@endsection
