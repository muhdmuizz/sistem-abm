@extends('abm.layout')
@section('title', 'Pinda Rujukan '.($familyTitle ?? 'OS29000 Umum'))
@section('page-variant', 'form')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">RUJUKAN GLOBAL</p><h1>Pinda Rujukan {{ $familyTitle ?? 'OS29000 Umum' }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('os-rates.index', ['kitaran' => $kitaran->id] + $osContext) }}" title="Kembali ke Kadar Rujukan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Kadar Rujukan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="form-section">
    <h2>{{ $rate['label'] }}</h2>
    <dl class="proposal-facts">
        <div><dt>Kategori</dt><dd>{{ $rate['category'] }}</dd></div>
        @if($rate['grade'])<div><dt>Kumpulan Gred</dt><dd>{{ $rate['grade'] }}</dd></div>@endif
        <div><dt>Kadar Semasa</dt><dd>
            @if($rate['amount'] === null)
                Diisi dalam bidaan
            @elseif($rate['unit'] === '%')
                {{ $rate['amount'] }}%
            @else
                <x-abm-money :amount="$rate['amount']"/> {{ $rate['unit'] }}
            @endif
        </dd></div>
    </dl>
    <form class="proposal-fields" method="post" action="{{ route('os-rates.preview', [$kitaran] + $osContext) }}" data-track-unsaved>
        @csrf
        <input type="hidden" name="padanan" value="{{ $key }}">
        @empty($rateOnly)
        <div>
            <label for="revised-label">Nama paparan perkhidmatan</label>
            <input id="revised-label" name="label" maxlength="255" value="{{ old('label', $rate['label']) }}" required>
            @if($rate['grade'])<p class="small">Nama paparan ini dikongsi oleh semua gred bagi perkhidmatan ini.</p>@endif
            @error('label')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        @endempty
        @if($rate['amount'] !== null)
            <div>
                <label for="revised-rate">Kadar Baharu ({{ $rate['unit']==='%' ? '%' : 'RM' }})</label>
                <input id="revised-rate" name="kadar" inputmode="decimal" maxlength="128" value="{{ old('kadar', $rate['amount']) }}" required>
                @error('kadar')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        @endif
        <div>
            <label for="rate-reason">Alasan pindaan dan rujukan kelulusan</label>
            <textarea id="rate-reason" name="alasan" rows="3" maxlength="1000" required>{{ old('alasan') }}</textarea>
            @error('alasan')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="form-actions"><button class="button primary" type="submit" title="Semak Impak"><x-abm-action-label icon="impact" :compact="true">Semak Impak</x-abm-action-label></button></div>
    </form>
</section>
@endsection
