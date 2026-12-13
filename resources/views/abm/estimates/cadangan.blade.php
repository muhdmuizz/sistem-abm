@extends('abm.layout')
@section('title', 'Cadangan Item Baharu')
@section('content')
<div class="page-heading">
    <h1>Cadangan Item Baharu</h1>
    <a class="button" href="{{ route('estimates.editor', [$bid->id, $estimate->id]) }}"><x-abm-icon name="arrow-left"/>Kembali ke Jadual</a>
</div>
<p class="intro">OS{{ $os->kod_objek }} · {{ $os->butiran_perbelanjaan }} · {{ $bid->ptj->nama }}</p>
<p class="notice" id="cadangan-use">Item yang menunggu semakan boleh digunakan oleh anda dalam Draf Anggaran. Gantikan atau keluarkan item yang ditolak sebelum penghantaran.</p>
@if($errors->any())
    <ul class="notice error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
<form class="panel" method="post" action="{{ route('estimates.item-proposals.store', [$bid->id, $estimate->id]) }}" aria-describedby="cadangan-use" data-track-unsaved data-proposal-examples>
    @csrf
    <div class="form-grid">
        <label>{{ $os->kod_objek === '26000' ? 'Subkategori Bukan Pukal' : 'Kategori' }}
            <select name="kategori" required><option value="">Pilih kategori</option>
                @foreach($examples as $category => $example)
                    <option value="{{ $category }}" data-example-names="{{ $example['names'] }}"
                        data-example-units="{{ $example['units'] }}" @selected(old('kategori') === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </label>
        <div>
            <label for="cadangan-nama">Nama Item</label>
            <input id="cadangan-nama" name="nama" maxlength="255" required value="{{ old('nama') }}" aria-describedby="cadangan-nama-example">
            <p class="small" id="cadangan-nama-example" hidden></p>
        </div>
        @if($os->kod_objek === '26000')
            <div>
                <label for="cadangan-unit">Unit</label>
                <input id="cadangan-unit" name="unit" maxlength="40" required value="{{ old('unit') }}" aria-describedby="cadangan-unit-example">
                <p class="small" id="cadangan-unit-example" hidden></p>
            </div>
        @endif
        <label>Kadar/ Harga Seunit Dicadangkan (RM)<input name="kadar" inputmode="decimal" maxlength="19" required value="{{ old('kadar') }}"></label>
    </div>
    <label>Justifikasi Cadangan Item Baharu<textarea name="justifikasi" maxlength="2000" rows="4" required>{{ old('justifikasi') }}</textarea></label>
    @if($needsReason)<label>Alasan Pintasan Superadmin<textarea name="reason" maxlength="1000" required>{{ old('reason') }}</textarea></label>@endif
    <div class="form-actions"><button class="button primary" type="submit">Hantar Cadangan</button></div>
</form>
@if($proposals->total())
    <section class="panel" aria-labelledby="cadangan-saya">
        <h2 id="cadangan-saya">Cadangan Saya</h2>
        @foreach($proposals as $item)
            <article>
                <h3>{{ $item->nama }}</h3>
                <p>{{ \App\Models\CadanganItemAnggaran::STATUS[$item->status] }} · {{ $item->kategori }}</p>
                @if($item->kadar_diluluskan !== null)<p>Kadar Diluluskan <x-abm-money :amount="$item->kadar_diluluskan" /></p>@endif
                @if(filled($item->catatan_keputusan))
                    <x-abm-authored-note label="Catatan Keputusan" :message="$item->catatan_keputusan"
                        :author="$item->penyemak?->name" :timestamp="$item->diputuskan_pada" />
                @endif
            </article>
        @endforeach
        {{ $proposals->links() }}
    </section>
@endif
@endsection
