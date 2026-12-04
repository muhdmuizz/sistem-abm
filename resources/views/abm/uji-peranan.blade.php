@extends('abm.layout')

@section('title', 'Uji sebagai Peranan')

@section('content')
    <div class="page-heading">
        <h1>Uji sebagai Peranan</h1>
        <a class="button" href="{{ route('home') }}">Kembali ke Utama</a>
    </div>

    <form class="empty-state" method="post" action="{{ route('role-test.profiles') }}">
        @csrf
        <label for="role-test-activity">Aktiviti Kewangan</label>
        <div class="inline-controls">
            <select id="role-test-activity" name="activity_id" required>
                <option value="">Pilih Aktiviti Kewangan</option>
                @foreach($activities as $activity)
                    <option value="{{ $activity->id }}">{{ $activity->nama }}</option>
                @endforeach
            </select>
            <button class="button primary" type="submit">Sediakan Profil Ujian</button>
        </div>
        @error('activity_id')<p role="alert">{{ $message }}</p>@enderror
    </form>
    @if($profiles->isNotEmpty())
        <div class="bid-catalogue role-test-grid">
            @foreach($profiles as $profile)
                @php($activities = $profile->penugasanPeranan->pluck('aktivitiKewangan.nama')->filter()->unique())
                <article class="bid-card role-test-card">
                    <div>
                        <h2>{{ str($profile->penugasanPeranan->first()->peranan->value)->replace('_', ' ')->title() }}</h2>
                        <p class="small">{{ $profile->ptj->nama }}@if($profile->tempatBertugas) · {{ $profile->tempatBertugas->nama }}@endif</p>
                        @if($activities->isNotEmpty())
                            <p class="small">{{ $activities->join(', ') }}</p>
                        @endif
                    </div>
                    <form method="post" action="{{ route('role-test.start') }}">
                        @csrf
                        <input type="hidden" name="profile_id" value="{{ $profile->id }}">
                        <button class="button primary" type="submit">Mula Ujian</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
@endsection
