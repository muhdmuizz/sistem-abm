@extends('abm.layout')
@section('title', 'Pinda Kadar OS21000')
@section('page-variant', 'form')
@section('content')
<x-abm-page-header class="proposal-heading">
    <x-slot:heading>
        <p class="eyebrow">RUJUKAN GLOBAL</p>
        <h1>Pinda Kadar OS21000</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('os-rates.index', ['kitaran' => $kitaran->id] + $osContext) }}" title="Kembali ke Kadar Rujukan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Kadar Rujukan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="form-section">
    @if($rate[0]==='C')<p class="notice">Gred sumber C belum dipadankan. Pindaan kadar tidak mewujudkan padanan atau kelayakan baharu.</p>@endif
    <h2>{{ \App\Services\LabelTuntutanOs21000::display($rate[1]) }}</h2>
    <dl class="proposal-facts">
        <div><dt>Lokasi</dt><dd>{{ $rate[2] }}</dd></div>
        <div><dt>Gred Sumber</dt><dd>{{ $rate[0] }}</dd></div>
        <div><dt>Kadar Semasa</dt><dd><x-abm-money :amount="$rate[3]"/></dd></div>
    </dl>
    <form class="proposal-fields" method="post" action="{{ route('os-rates.preview', [$kitaran] + $osContext) }}" data-track-unsaved>
        @csrf
        <input type="hidden" name="padanan" value="{{ $key }}">
        <div>
            <label for="revised-rate">Kadar Baharu (RM)</label>
            <input id="revised-rate" name="kadar" inputmode="decimal" maxlength="128" value="{{ old('kadar') }}" required
                @error('kadar') aria-invalid="true" aria-describedby="revised-rate-error" @enderror>
            @error('kadar')<p id="revised-rate-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="rate-reason">Alasan pindaan dan rujukan kelulusan</label>
            <textarea id="rate-reason" name="alasan" rows="3" maxlength="1000" required
                @error('alasan') aria-invalid="true" aria-describedby="rate-reason-error" @enderror>{{ old('alasan') }}</textarea>
            @error('alasan')<p id="rate-reason-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        @error('padanan')<p class="field-error">{{ $message }}</p>@enderror
        <div class="form-actions"><button class="button primary" type="submit" title="Semak Impak"><x-abm-action-label icon="impact" :compact="true">Semak Impak</x-abm-action-label></button></div>
    </form>
</section>
@endsection
