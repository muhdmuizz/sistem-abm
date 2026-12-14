@extends('abm.layout')
@section('title', 'Cadangan Item Baharu')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
@include('abm.estimates.cadangan-context', ['title' => 'Cadangan Item Baharu', 'tracking' => false])

@if(session('status'))<p class="notice success proposal-compose" role="status">{{ session('status') }}</p>@endif
<p class="notice proposal-compose" id="cadangan-use">Item yang menunggu semakan boleh digunakan oleh anda dalam Draf Anggaran. Gantikan atau keluarkan item yang ditolak atau ditarik balik sebelum penghantaran.</p>
@if($errors->any())
    <ul class="notice error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif

<form class="proposal-compose" method="post" action="{{ route('estimates.item-proposals.store', [$bid->id, $estimate->id]) }}" aria-describedby="cadangan-use" novalidate data-track-unsaved data-proposal-examples>
    @csrf
    <section class="form-section" aria-labelledby="proposal-item">
        <h2 id="proposal-item">Maklumat Item</h2>
        <div class="proposal-fields">
            <div class="proposal-category">
                <label for="cadangan-kategori">{{ $os->kod_objek === '26000' ? 'Subkategori Bukan Pukal' : 'Kategori' }}</label>
                <select id="cadangan-kategori" name="kategori" required @error('kategori') aria-invalid="true" aria-describedby="cadangan-kategori-error" @enderror>
                    <option value="">{{ $os->kod_objek === '26000' ? 'Pilih subkategori' : 'Pilih kategori' }}</option>
                    @foreach($examples as $category => $example)
                        <option value="{{ $category }}" data-example-names="{{ $example }}" @selected(old('kategori') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
                @error('kategori')<p class="field-error" id="cadangan-kategori-error">{{ $message }}</p>@enderror
            </div>
            <div class="proposal-item-price">
                <div>
                    <label for="cadangan-nama">Nama Item</label>
                    <input id="cadangan-nama" name="nama" maxlength="255" required value="{{ old('nama') }}"
                        aria-describedby="cadangan-nama-example{{ $errors->has('nama') ? ' cadangan-nama-error' : '' }}" @error('nama') aria-invalid="true" @enderror>
                    <p class="proposal-hint small" id="cadangan-nama-example" hidden></p>
                    @error('nama')<p class="field-error" id="cadangan-nama-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="cadangan-kadar">Kadar/ Harga Seunit Dicadangkan (RM)</label>
                    <input id="cadangan-kadar" name="kadar" inputmode="decimal" maxlength="19" required value="{{ old('kadar') }}"
                        @error('kadar') aria-invalid="true" aria-describedby="cadangan-kadar-error" @enderror>
                    @error('kadar')<p class="field-error" id="cadangan-kadar-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label for="cadangan-justifikasi">Justifikasi Cadangan Item Baharu</label>
                <textarea id="cadangan-justifikasi" name="justifikasi" maxlength="2000" rows="4" required
                    @error('justifikasi') aria-invalid="true" aria-describedby="cadangan-justifikasi-error" @enderror>{{ old('justifikasi') }}</textarea>
                @error('justifikasi')<p class="field-error" id="cadangan-justifikasi-error">{{ $message }}</p>@enderror
            </div>
        </div>
    </section>
    @if($needsReason)
        <section class="form-section proposal-override" aria-labelledby="proposal-override">
            <h2 id="proposal-override">Pintasan Superadmin</h2>
            <label for="cadangan-reason">Alasan Pintasan Superadmin</label>
            <textarea id="cadangan-reason" name="reason" maxlength="1000" rows="3" required
                @error('reason') aria-invalid="true" aria-describedby="cadangan-reason-error" @enderror>{{ old('reason') }}</textarea>
            @error('reason')<p class="field-error" id="cadangan-reason-error">{{ $message }}</p>@enderror
        </section>
    @endif
    <div class="form-actions"><button class="button primary" type="submit">Hantar Cadangan</button></div>
</form>
@endsection
