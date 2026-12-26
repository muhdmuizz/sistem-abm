@extends('abm.layout')
@php($actionLabel = ($deactivating ?? false) ? ($os ? 'Nyahaktifkan OS' : 'Nyahaktifkan Bidaan') : ($os ? 'Aktifkan OS' : 'Aktifkan Bidaan'))
@section('title', $actionLabel)
@section('cycle-context', 'Kitaran ABM '.$cycle->tahun)
@section('page-variant', 'form')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Bida Peruntukan</p><h1>{{ $actionLabel }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ $backUrl }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if(! ($deactivating ?? false) && $os && app(\App\Services\PautanFotostat::class)->rental($os))<p class="notice">OS24000 Sewaan Mesin Fotostat dan Riso dan OS29000 Bacaan Meter akan diaktifkan bersama. Draf sedia ada dikekalkan.</p>@endif
@include('abm.bids.feedback')
<section class="activation-panel">
<h2>{{ $activity->nama }}</h2>
<dl class="bid-context-facts"><div><dt>Kitaran ABM</dt><dd>{{ $cycle->tahun }}</dd></div><div><dt>PTJ</dt><dd>{{ $ptj->nama }}</dd></div>@if($os)<div><dt>OS</dt><dd>@if($payrollGroup ?? false) OS11000 · OS12000 · OS13000 — Gaji &amp; Emolumen @else OS{{ $os->kod_objek }} — {{ $os->label() }} @endif</dd></div>@endif</dl>
<p class="activation-explanation">@if(($deactivating ?? false) && ! $os) Bidaan akan dinyahaktifkan tanpa memadam rekod. Semua Anggaran (OS) mestilah tidak aktif. @elseif($deactivating ?? false) @if($payrollGroup ?? false) Ketiga-tiga OS Gaji &amp; Emolumen akan dinyahaktifkan bersama. @endif OS yang dinyahaktifkan dikecualikan daripada semakan penghantaran dan boleh diaktifkan semula. @elseif($payrollGroup ?? false) Ketiga-tiga OS akan diaktifkan bersama untuk membuka Gaji &amp; Emolumen. @else {{ $os ? 'OS akan ditambahkan pada Bidaan ini. Penyediaan butiran OS belum dibuka.' : 'Pengaktifan membolehkan Penyedia Anggaran mengaktifkan OS yang dibenarkan dalam Bidaan ini.' }} @endif</p>
<form method="post" action="{{ $postUrl }}" data-track-unsaved>@csrf
<input type="hidden" name="activation_context" value="{{ $context }}"><input type="hidden" name="semakan" value="{{ $bid?->semakan ?? 0 }}">
@if($activation['needs_reason'])
<x-abm-override-reason id="activation-reason" :restore="old('activation_context', $context) === $context">
    @if($activation['role_override'] ?? false)<p>Peranan penyedia yang berkenaan tidak ditugaskan bagi konteks ini.</p>@endif
    @if(! $activation['central'])<p>Kebenaran pusat tidak membenarkan tindakan ini.</p>@endif
    @if(! $activation['open'])<p>Tiada Fasa dibuka dalam tempoh bagi konteks ini.</p>@endif
</x-abm-override-reason>
@endif
<div class="form-actions"><button class="button {{ ($deactivating ?? false) ? 'caution' : 'positive-action' }}" type="submit"><x-abm-action-label :icon="($deactivating ?? false) ? 'power-off' : 'power'">{{ $actionLabel }}</x-abm-action-label></button><a class="button return-action cancel-action" href="{{ $backUrl }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div>
</form>
</section>
@endsection
