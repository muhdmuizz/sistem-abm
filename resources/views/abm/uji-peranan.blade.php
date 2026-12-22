@extends('abm.layout')

@section('title', 'Uji sebagai Peranan')

@section('content')
    <div class="page-heading">
        <h1>Uji sebagai Peranan</h1>
        <a class="button subtle return-action" href="{{ route('home') }}">Kembali ke Utama</a>
    </div>

    <form class="workspace-context role-test-setup" method="post" action="{{ route('role-test.profiles') }}">
        @csrf
        <div>
            <label for="role-test-activity">Aktiviti Kewangan</label>
            <select id="role-test-activity" name="activity_id" required>
                <option value="">Pilih Aktiviti Kewangan</option>
                @foreach($activities as $activity)
                    <option value="{{ $activity->id }}">{{ $activity->nama }}</option>
                @endforeach
            </select>
            @error('activity_id')<p role="alert">{{ $message }}</p>@enderror
        </div>
        <button class="button primary role-test-submit" type="submit"><x-abm-icon name="plus"/>Sediakan Profil Ujian</button>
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
                        <button class="button primary" type="submit"><x-abm-icon name="chevron"/>Mula Ujian</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
@endsection
