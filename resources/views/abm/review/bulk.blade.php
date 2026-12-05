@extends('abm.layout')
@section('title', 'Muktamadkan Bidaan Pukal')
@section('content')
<div class="page-heading"><h1>Muktamadkan Bidaan Pukal</h1><a class="button" href="{{ route('reviews.index') }}">Kembali ke Semakan Bidaan</a></div>
@php
    $eligible = collect($results)->whereNull('issue');
@endphp
<section class="bid-readiness">
    <p>{{ $eligible->count() }} {{ $confirm ? 'dimuktamadkan' : 'layak' }} · {{ count($results) - $eligible->count() }} tidak layak</p>
    <ul class="bid-readiness-list">
        @foreach($results as $result)
            <li>{{ $result['issue'] ?? ('Bidaan #'.$result['id']) }}</li>
        @endforeach
    </ul>
    @if(!$confirm && $eligible->isNotEmpty())
        <form method="post" action="{{ route('reviews.bulk') }}">
            @csrf
            @foreach($eligible as $result)
                <input type="hidden" name="pilihan[]" value="{{ $result['selection'] }}">
            @endforeach
            <label><input type="checkbox" name="sahkan" value="1" required> Sahkan semua Bidaan yang layak</label>
            <button class="button primary" type="submit">Muktamadkan Bidaan</button>
        </form>
    @endif
</section>
@endsection
