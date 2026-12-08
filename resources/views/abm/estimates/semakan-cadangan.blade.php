@extends('abm.layout')
@section('title', 'Semakan Cadangan Item')
@section('content')
<div class="page-heading"><div><h1>Semakan Cadangan Item</h1></div></div>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())
    <ul class="notice error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
<form method="get" class="search-form" aria-label="Tapis cadangan item">
    <div class="form-grid"><div><label for="proposal-search">Cari item, kategori, OS atau PTJ</label><input id="proposal-search" type="search" name="q" value="{{ $search }}" maxlength="255"></div>
    <div><label for="proposal-status">Status</label><select id="proposal-status" name="status"><option value="">Semua status</option>@foreach(\App\Models\CadanganItemAnggaran::STATUS as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select></div></div>
    <div class="form-actions"><button class="button primary" type="submit">Tapis</button><a class="button" href="{{ route('item-proposals.index') }}">Set Semula</a></div>
</form>
<p class="small">{{ $proposals->total() }} cadangan</p>
@forelse($proposals as $item)
    <article class="panel">
        <h2>{{ $item->nama }}</h2>
        <p>{{ \App\Models\CadanganItemAnggaran::STATUS[$item->status] }} · OS{{ $item->kod_os }} · {{ $item->kategori }}</p>
        <dl>
            <dt>Pemohon</dt><dd>{{ $item->pemohon->name }} · {{ $item->ptj->nama }}</dd>
            <dt>Kadar Cadangan</dt><dd><x-abm-money :amount="$item->kadar_cadangan" /> / {{ $item->unit }}</dd>
        </dl>
        <x-abm-authored-note label="Justifikasi Cadangan" :message="$item->justifikasi"
            :author="$item->pemohon->name" :timestamp="$item->created_at" />
        @if($item->status === 'menunggu')
            <form method="post" action="{{ route('item-proposals.decide', $item->id) }}">
                @csrf
                <div class="form-grid">
                    <label>Kadar Diluluskan (RM)<input name="kadar" inputmode="decimal" maxlength="19" value="{{ $item->kadar_cadangan }}"></label>
                    <label>Catatan Keputusan<textarea name="catatan" maxlength="2000" required></textarea></label>
                </div>
                <button class="button positive-action" type="submit" name="status" value="diluluskan">Luluskan</button>
                <button class="button danger" type="submit" name="status" value="ditolak">Tolak</button>
            </form>
        @else
            @if($item->kadar_diluluskan !== null)<p>Kadar Diluluskan <x-abm-money :amount="$item->kadar_diluluskan" /></p>@endif
            @if(filled($item->catatan_keputusan))
                <x-abm-authored-note label="Catatan Keputusan" :message="$item->catatan_keputusan"
                    :author="$item->penyemak?->name" :timestamp="$item->diputuskan_pada" />
            @endif
        @endif
    </article>
@empty
    <p class="empty-state">{{ $search !== '' || $status !== '' ? 'Tiada cadangan sepadan. Cuba penapis lain atau set semula.' : 'Tiada cadangan item.' }}</p>
@endforelse
{{ $proposals->links() }}
@endsection
