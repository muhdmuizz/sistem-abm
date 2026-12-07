<!doctype html>
<html lang="ms">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Utama') · Sistem ABM</title>
    <link rel="stylesheet" href="{{ asset('abm.css') }}">
    <script src="{{ asset('abm.js') }}" defer></script>
</head>
<body class="app-body" data-deadline="{{ min(session('abm_last_activity') + 1800, session('abm_authenticated_at') + 28800) }}">
<script>try{if(localStorage.getItem('abm.sidebar.collapsed')==='yes')document.body.classList.add('sidebar-collapsed')}catch(e){}</script>
<a class="skip-link" href="#content">Langkau ke kandungan</a>
<aside class="sidebar">
    <a class="sidebar-brand" aria-label="Sistem ABM — Utama" href="{{ route('home') }}"><img class="brand-logo" src="{{ asset('jata-negara.png') }}" alt="" width="44" height="40"><span class="nav-label">Sistem ABM<small>JPNT</small></span></a>
    @include('abm.navigation')
    <div class="sidebar-controls"><button id="sidebar-toggle" class="sidebar-toggle" type="button" aria-expanded="true" aria-label="Runtuhkan navigasi" title="Runtuhkan navigasi"><x-abm-icon name="sidebar-chevron"/></button></div>
</aside>
@php($roleTestProfile = request()->attributes->get(\App\Services\UjiPeranan::PROFILE))
<div class="workspace">
    <header class="app-header">
        <button class="button mobile-menu" id="mobile-open" type="button">Menu</button>
        <span class="system-name">Sistem ABM</span><span class="cycle">@yield('cycle-context', 'Kitaran belum ditetapkan')</span>
        <div class="account">
            <span>{{ auth()->user()->name }}</span>
            @if(!$roleTestProfile && !request()->routeIs('role-test.index') && app(\App\Services\UjiPeranan::class)->available(auth()->user()))
                <a class="button subtle role-test-link" href="{{ route('role-test.index') }}">Uji sebagai Peranan</a>
            @endif
            <form method="post" action="{{ route('logout') }}">@csrf<button class="button subtle" type="submit">Log keluar</button></form>
        </div>
    </header>
    <main id="content" tabindex="-1">
        @if($errors->has('role_test'))
            <p role="alert">{{ $errors->first('role_test') }}</p>
        @endif
        @if($roleTestProfile)
            <aside class="role-test-strip" aria-label="Sesi ujian peranan">
                <div>
                    <strong>Ujian peranan · {{ str($roleTestProfile->penugasanPeranan->first()->peranan->value)->replace('_', ' ')->title() }}</strong>
                    <p class="small">{{ $roleTestProfile->ptj->nama }}@if($roleTestProfile->tempatBertugas) · {{ $roleTestProfile->tempatBertugas->nama }}@endif</p>
                </div>
                <form method="post" action="{{ route('role-test.stop') }}">
                    @csrf
                    <button class="button" type="submit">Kembali ke Superadmin</button>
                </form>
            </aside>
        @endif
        @yield('content')
    </main>
    <footer class="workspace-footer"><x-abm-footer /></footer>
</div>
<dialog id="mobile-navigation" aria-label="Navigasi"><div class="dialog-heading"><strong>Sistem ABM</strong><button class="button" id="mobile-close" type="button">Tutup</button></div>@include('abm.navigation')</dialog>
<dialog id="action-confirmation" aria-labelledby="action-confirmation-title" aria-describedby="action-confirmation-message">
    <h2 id="action-confirmation-title">Pengesahan tindakan</h2>
    <p id="action-confirmation-message"></p>
    <div class="confirmation-actions">
        <button class="button" type="button" data-confirm-cancel autofocus>Batal</button>
        <button class="button primary" type="button" data-confirm-accept>Teruskan</button>
    </div>
</dialog>
<dialog id="session-warning" class="session-warning" aria-labelledby="session-title" aria-describedby="session-description session-limit">
    <h2 id="session-title">Sesi Hampir Tamat</h2>
    <p id="session-description">Simpan kerja anda sebelum sesi tamat.</p>
    <p id="session-limit" class="small">Teruskan sesi jika anda masih bekerja. Had lapan jam tidak dilanjutkan.</p>
    <form method="post" action="{{ route('session.continue') }}">
        @csrf
        <button class="button primary" type="submit">Teruskan Sesi</button>
    </form>
</dialog>
</body>
</html>
