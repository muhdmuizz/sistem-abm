@extends('abm.layout')
@section('title','Pautan Bacaan Meter')
@section('page-variant', 'workspace')
@section('content')
<link rel="stylesheet" href="{{ asset('anggaran-grid.css') }}"><script src="{{ asset('abm-money.js') }}" defer></script><script src="{{ asset('fotostat-review.js') }}" defer></script><link rel="stylesheet" href="{{ asset('fotostat-review.css') }}">
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">OS24000/ OS29000</p><h1>Pautan Bacaan Meter</h1><p class="intro">{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · {{ $bid->kitaran->tahun }}</p>
    </x-slot:heading>
    <x-slot:navigation class="form-actions abm-paired-navigation">
        <a class="button subtle return-action" href="{{ route('estimates.editor',[$bid->id,$rental->id]) }}" title="Kembali ke Sewaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Sewaan</x-abm-action-label></a>

        <a class="button primary" href="{{ route('estimates.editor',[$bid->id,$meter->id]) }}" title="Buka Bacaan Meter"><x-abm-action-label icon="folder-open" :compact="true">Buka Bacaan Meter</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<p class="notice">Pilih rekod sedia ada secara nyata. Bil. Salinan dan Kadar Sesalinan dikekalkan. Tempat Bertugas, Jenis Cetakan, Lokasi dan kedua-dua tempoh kontrak mengikut sewaan; Bilangan Bulan dikira daripada Kontrak Semasa.</p>
@if($rentals->isEmpty() || $meters->isEmpty())<div class="empty-state">Tiada pasangan rekod tersedia untuk dipautkan. Rekod meter yang sudah dipautkan tidak disenaraikan.</div>
@else
<form method="get" class="panel">
<label>Butiran Sewaan<select name="sewaan_id" required><option value="">Pilih Butiran Sewaan</option>@foreach($rentals as $row)<option value="{{ $row->id }}" @selected($r?->id===$row->id)>#{{ $row->id }} · {{ $row->tempatBertugas->nama }} · {{ $row->data_sumber->kategori1 ?? '—' }} · {{ $row->data_sumber->lokasi ?? '—' }}</option>@endforeach</select></label>
<label>Bacaan Meter Belum Dipautkan<select name="meter_id" required><option value="">Pilih Bacaan Meter</option>@foreach($meters as $row)<option value="{{ $row->id }}" @selected($m?->id===$row->id)>#{{ $row->id }} · {{ $row->tempatBertugas->nama }} · {{ $row->data_sumber->kategori1 ?? '—' }} · {{ $row->data_sumber->lokasi ?? '—' }}</option>@endforeach</select></label>
<button class="button" type="submit"><x-abm-action-label icon="review">Semak Pautan</x-abm-action-label></button></form>
@endif
@if($r && $m)
<section class="panel fotostat-review"><h2>Semak Perubahan Butiran Bersama</h2>
<div class="anggaran-grid-scroll" tabindex="0" role="region" aria-label="Semakan butiran bersama"><table class="anggaran-grid" style="min-width:760px"><thead><tr><th>Butiran</th><th>Meter Semasa</th><th>Mengikut Sewaan #{{ $r->id }}</th></tr></thead><tbody>
<tr><th>Tempat Bertugas</th><td>{{ $m->tempatBertugas->nama }}</td><td>{{ $r->tempatBertugas->nama }}</td></tr>
@foreach(\App\Services\PautanFotostat::SHARED as $field)<tr><th>{{ ['kategori1'=>'Jenis Cetakan','nama'=>'Nama Syarikat','lokasi'=>'Lokasi Mesin Fotostat','tarikh_mula'=>'Tarikh Mula Kontrak Semasa','tarikh_tamat'=>'Tarikh Tamat Kontrak Semasa','tarikh_mula_kontrak'=>'Tarikh Mula Kontrak Keseluruhan','tarikh_tamat_kontrak'=>'Tarikh Tamat Kontrak Keseluruhan'][$field] }}</th><td>{{ $m->data_sumber->$field ?? '—' }}</td><td>{{ $r->data_sumber->$field ?? '—' }}</td></tr>@endforeach
<tr><th>Bilangan Bulan</th><td class="grid-numeric">{{ $m->data_sumber->bil_bulan ?? '—' }}</td><td class="grid-numeric">{{ (new \App\Services\DefinisiBacaanMeter($bid->kitaran->tahun))->deriveMonths(clone $r->data_sumber)->bil_bulan ?? '—' }}</td></tr>
</tbody></table></div>
<h2>Nilai Meter Dikekalkan</h2><dl class="bid-context-facts"><div><dt>Bil. Salinan</dt><dd class="grid-numeric">{{ isset($m->data_sumber->bil_unit) ? number_format((int) $m->data_sumber->bil_unit, 0, '.', ',') : '—' }}</dd></div><div><dt>Kadar Sesalinan (RM)</dt><dd class="grid-numeric" data-review-money="{{ $m->data_sumber->kadar ?? '' }}">{{ $m->data_sumber->kadar ?? '—' }}</dd></div></dl>
@if($old)<p class="notice">Pautan semasa kepada meter #{{ $old->id }} akan diganti dan draf meter tersebut dipadam hanya jika salinan dan kadarnya masih kosong dan tiada bilangan bulan tersimpan yang berbeza daripada Kontrak Semasa. Rekod berisi tidak boleh diganti tanpa semakan.</p>@endif
<form method="post" action="{{ route('fotostat.attach',$bid->id) }}">@csrf
<input type="hidden" name="sewaan_id" value="{{ $r->id }}"><input type="hidden" name="meter_id" value="{{ $m->id }}"><input type="hidden" name="semakan_bidaan" value="{{ $bid->semakan }}"><input type="hidden" name="semakan_sewaan" value="{{ $r->semakan }}"><input type="hidden" name="semakan_meter" value="{{ $m->semakan }}">
@if($needsReason)<x-abm-override-reason id="fotostat-links-reason" />@endif
<label><input type="checkbox" name="sahkan" value="1" required> Saya mengesahkan perubahan butiran bersama dan penggantian pautan yang dipaparkan.</label><button class="button positive-action" type="submit"><x-abm-action-label icon="check">Sahkan Pautan</x-abm-action-label></button>
</form></section>@endif
@endsection
