@extends('abm.layout')
@section('title', 'Semakan Cadangan Item')
@section('content')
<div class="page-heading">
    <h1>{{ $item->nama }}</h1>
    <a class="button" href="{{ route('item-proposals.index', $filters) }}"><x-abm-icon name="arrow-left"/>Kembali ke Senarai</a>
</div>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
<div class="proposal-workspace">
    <section class="panel" aria-labelledby="proposal-facts">
        <h2 id="proposal-facts">Maklumat Cadangan</h2>
        <dl class="form-grid proposal-review-facts">
            <div><dt>Subkategori</dt><dd>{{ $item->kategori }}</dd></div>
            <div><dt>OS / PTJ</dt><dd>OS{{ $item->kod_os }} · {{ $item->ptj->nama }}</dd></div>
            <div><dt>Harga Seunit Dicadangkan (RM)</dt><dd><x-abm-money :amount="$item->kadar_cadangan" /> / {{ $item->unit }}</dd></div>
            <div><dt>Status</dt><dd><span @class(['status-pill', 'positive' => $item->status === 'diluluskan'])>{{ \App\Models\CadanganItemAnggaran::STATUS[$item->status] }}</span></dd></div>
        </dl>
        <x-abm-authored-note label="Justifikasi Cadangan" :message="$item->justifikasi"
            :author="$item->pemohon->name" :timestamp="$item->created_at" />
    </section>
    @if($item->status === 'menunggu')
        <form class="panel" method="post" action="{{ route('item-proposals.decide', [$item->id] + $filters) }}" data-track-unsaved aria-labelledby="proposal-decision">
            @csrf
            <h2 id="proposal-decision">Keputusan</h2>
            @error('status')<p class="notice error" role="alert">{{ $message }}</p>@enderror
            <div class="proposal-fields">
                <div>
                    <label for="proposal-approved-rate">Kadar Diluluskan (RM)</label>
                    <input id="proposal-approved-rate" name="kadar" inputmode="decimal" maxlength="19" value="{{ old('kadar', $item->kadar_cadangan) }}"
                        @error('kadar') aria-invalid="true" aria-describedby="proposal-rate-error" @enderror>
                    @error('kadar')<p id="proposal-rate-error" class="notice error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="proposal-decision-note">Catatan Keputusan</label>
                    <textarea id="proposal-decision-note" name="catatan" maxlength="2000" rows="4" required
                        @error('catatan') aria-invalid="true" aria-describedby="proposal-note-error" @enderror>{{ old('catatan') }}</textarea>
                    @error('catatan')<p id="proposal-note-error" class="notice error" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="form-actions">
                <button class="button positive-action" type="submit" name="status" value="diluluskan">Luluskan</button>
                <button class="button danger" type="submit" name="status" value="ditolak">Tolak</button>
            </div>
        </form>
    @else
        <section class="panel" aria-labelledby="proposal-decision">
            <h2 id="proposal-decision">Keputusan</h2>
            @if($item->kadar_diluluskan !== null)<p>Kadar Diluluskan <x-abm-money :amount="$item->kadar_diluluskan" /></p>@endif
            @if(filled($item->catatan_keputusan))
                <x-abm-authored-note label="Catatan Keputusan" :message="$item->catatan_keputusan"
                    :author="$item->penyemak?->name" :timestamp="$item->diputuskan_pada" />
            @endif
        </section>
    @endif
</div>
@endsection
