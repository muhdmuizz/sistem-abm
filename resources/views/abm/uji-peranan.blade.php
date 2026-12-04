@extends('abm.layout')

@section('title', 'Uji sebagai Peranan')

@section('content')
    <h1>Uji sebagai Peranan</h1>
    @forelse($profiles as $profile)
        <form class="panel" method="post" action="{{ route('role-test.start') }}">
            @csrf
            <input type="hidden" name="profile_id" value="{{ $profile->id }}">
            <p><strong>{{ str($profile->penugasanPeranan->first()->peranan->value)->replace('_', ' ')->title() }}</strong> · {{ $profile->name }} · {{ $profile->ptj->nama }}{{ $profile->tempatBertugas ? ' · '.$profile->tempatBertugas->nama : '' }}</p>
            <p>{{ $profile->penugasanPeranan->pluck('aktivitiKewangan.nama')->filter()->unique()->join(', ') }}</p>
            <button class="button" type="submit">Mula Ujian</button>
        </form>
    @empty
        <p>Tiada profil ujian yang dikonfigurasikan.</p>
    @endforelse
@endsection
