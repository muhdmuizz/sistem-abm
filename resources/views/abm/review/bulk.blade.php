@extends('abm.layout')
@section('title', 'Muktamadkan Bidaan Pukal')
@section('content')
<div class="page-heading"><h1>{{ $confirm ? 'Keputusan Pemuktamadan' : 'Sahkan Pemuktamadan Bidaan' }}</h1><a class="button subtle return-action" href="{{ route('reviews.index') }}" title="Kembali ke Semakan Bidaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Semakan Bidaan</x-abm-action-label></a></div>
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
        <form class="bid-submit-form" method="post" action="{{ route('reviews.bulk') }}">
            @csrf
            @foreach($eligible as $result)
                <input type="hidden" name="pilihan[]" value="{{ $result['selection'] }}">
            @endforeach
            <label><input type="checkbox" name="sahkan" value="1" required> Sahkan semua Bidaan yang layak</label>
            <button class="button positive-action" type="submit"><x-abm-action-label icon="shield-check">Muktamadkan</x-abm-action-label></button>
        </form>
    @endif
</section>
@endsection
