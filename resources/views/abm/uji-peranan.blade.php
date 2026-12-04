@extends('abm.layout')

@section('title', 'Uji sebagai Peranan')

@section('content')
    <div class="page-heading">
        <h1>Uji sebagai Peranan</h1>
        <a class="button" href="{{ route('home') }}">Kembali ke Utama</a>
    </div>

    @if($profiles->isEmpty())
        <section class="empty-state" aria-labelledby="role-test-empty">
            <h2 id="role-test-empty">Tiada profil ujian tersedia</h2>
            <p>Daftar profil dalam Pengguna &amp; Peranan, kemudian masukkan e-melnya dalam tetapan ujian sandbox.</p>
            <a class="button" href="{{ route('users.index') }}">Buka Pengguna &amp; Peranan</a>
        </section>
    @else
        <div class="bid-catalogue role-test-grid">
            @foreach($profiles as $profile)
                @php($activities = $profile->penugasanPeranan->pluck('aktivitiKewangan.nama')->filter()->unique())
                <article class="bid-card role-test-card">
                    <div>
                        <h2>{{ str($profile->penugasanPeranan->first()->peranan->value)->replace('_', ' ')->title() }}</h2>
                        <p>{{ $profile->name }}</p>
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
