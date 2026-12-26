@extends('abm.layout')

@section('title', 'Uji sebagai Peranan')

@section('page-variant', 'workspace')
@section('content')
    <x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Alat Ujian</p>
        <h1>Uji sebagai Peranan</h1>
        <p class="intro">Uji akses dan paparan sistem mengikut peranan.</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('home') }}" title="Kembali ke Utama"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Utama</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>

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
        <button class="button primary role-test-submit" type="submit"><x-abm-action-label icon="user-check">Sediakan Profil Ujian</x-abm-action-label></button>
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
                        <button class="button primary" type="submit"><x-abm-action-label icon="play">Mula Ujian</x-abm-action-label></button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
@endsection
