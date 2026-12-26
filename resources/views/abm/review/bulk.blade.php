@extends('abm.layout')
@section('title', 'Muktamadkan Bidaan Pukal')
@section('page-variant', 'form')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Semakan</p>
        <h1>{{ $confirm ? 'Keputusan Pemuktamadan' : 'Sahkan Pemuktamadan Bidaan' }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('reviews.index') }}" title="Kembali ke Semakan Bidaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Semakan Bidaan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@php
    $eligible = collect($results)->whereNull('issue');
@endphp
<section class="bid-readiness">
    <p>{{ $eligible->count() }} {{ $confirm ? 'dimuktamadkan' : 'layak' }} · {{ count($results) - $eligible->count() }} tidak layak</p>
    <ul class="bid-readiness-list">
        @foreach($results as $result)
            <li>
                @if($result['bid'])
                    <strong>{{ $result['bid']->ptj->nama }}</strong>
                    <span>{{ $result['bid']->aktivitiKewangan->nama }} · Kitaran {{ $result['bid']->kitaran->tahun }}</span>
                @endif
                <span>{{ $result['issue'] ?? ($confirm ? 'Dimuktamadkan' : 'Layak dimuktamadkan') }}</span>
            </li>
        @endforeach
    </ul>
    @if(!$confirm && $eligible->isNotEmpty())
        <form class="bid-submit-form review-bulk-confirm" data-review-validation method="post" action="{{ route('reviews.bulk') }}">
            @csrf
            @foreach($eligible as $result)
                <input type="hidden" name="pilihan[]" value="{{ $result['selection'] }}">
            @endforeach
            <div><label class="check-label"><input type="checkbox" name="sahkan" value="1" required data-review-required="Sahkan semua Bidaan yang layak." aria-describedby="review-bulk-confirm-error"> Sahkan semua Bidaan yang layak <span class="required" aria-hidden="true">*</span></label><p id="review-bulk-confirm-error" class="field-error" data-review-field-error hidden></p></div>
            <button class="button positive-action" type="submit"><x-abm-action-label icon="shield-check">Muktamadkan</x-abm-action-label></button>
        </form>
    @endif
</section>
@endsection
