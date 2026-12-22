@extends('abm.layout')
@section('title', ($deactivating ?? false) ? 'Nyahaktifkan OS' : ($os ? 'Aktifkan OS' : 'Aktifkan Bidaan'))
@section('cycle-context', 'Kitaran ABM '.$cycle->tahun)
@section('content')
@if(! ($deactivating ?? false) && $os && app(\App\Services\PautanFotostat::class)->rental($os))<p class="notice">OS24000 Sewaan Mesin Fotostat dan Riso dan OS29000 Bacaan Meter akan diaktifkan bersama. Draf sedia ada dikekalkan.</p>@endif
<div class="page-heading"><div><p class="eyebrow">Bida Peruntukan</p><h1>{{ ($deactivating ?? false) ? 'Nyahaktifkan OS' : ($os ? 'Aktifkan OS' : 'Aktifkan Bidaan') }}</h1></div><a class="button subtle" href="{{ $backUrl }}">Kembali</a></div>
@include('abm.bids.feedback')
<section class="activation-panel">
<h2>{{ $activity->nama }}</h2>
<dl class="bid-context-facts"><div><dt>Kitaran ABM</dt><dd>{{ $cycle->tahun }}</dd></div><div><dt>PTJ</dt><dd>{{ $ptj->nama }}</dd></div>@if($os)<div><dt>OS</dt><dd>@if($payrollGroup ?? false) OS11000 · OS12000 · OS13000 — Gaji &amp; Emolumen @else OS{{ $os->kod_objek }} — {{ $os->butiran_perbelanjaan }} @endif</dd></div>@endif</dl>
<p class="activation-explanation">@if($deactivating ?? false) @if($payrollGroup ?? false) Ketiga-tiga OS Gaji &amp; Emolumen akan dinyahaktifkan bersama. @endif OS yang dinyahaktifkan dikecualikan daripada semakan penghantaran dan boleh diaktifkan semula. @elseif($payrollGroup ?? false) Ketiga-tiga OS akan diaktifkan bersama untuk membuka Gaji &amp; Emolumen. @else {{ $os ? 'OS akan ditambahkan pada Bidaan ini. Penyediaan butiran OS belum dibuka.' : 'Pengaktifan membolehkan Penyedia Anggaran mengaktifkan OS yang dibenarkan dalam Bidaan ini.' }} @endif</p>
<form method="post" action="{{ $postUrl }}" data-track-unsaved>@csrf
<input type="hidden" name="activation_context" value="{{ $context }}"><input type="hidden" name="semakan" value="{{ $bid?->semakan ?? 0 }}">
@if($activation['needs_reason'])
<x-abm-override-reason id="activation-reason" :restore="old('activation_context', $context) === $context">
    @if(! $activation['central'])<p>Kebenaran pusat tidak membenarkan tindakan ini.</p>@endif
    @if(! $activation['open'])<p>Tiada Fasa dibuka dalam tempoh bagi konteks ini.</p>@endif
</x-abm-override-reason>
@endif
<div class="form-actions"><button class="button {{ (($deactivating ?? false) || $activation['needs_reason']) ? 'caution' : 'positive-action' }}" type="submit">@if(! ($deactivating ?? false))<x-abm-icon name="plus"/>@endif{{ ($deactivating ?? false) ? 'Nyahaktifkan OS' : ($os ? 'Aktifkan OS' : 'Aktifkan Bidaan') }}</button><a class="button" href="{{ $backUrl }}">Batal</a></div>
</form>
</section>
@endsection
