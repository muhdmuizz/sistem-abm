<!doctype html>
<html lang="ms">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Utama') · Sistem ABM</title>
    <link rel="stylesheet" href="{{ asset('abm.css').'?v=184' }}">
    <script src="{{ asset('abm.js').'?v=169' }}" defer></script>
</head>
<body class="app-body" data-deadline="{{ min(session('abm_last_activity') + 1800, session('abm_authenticated_at') + 28800) }}" data-session-status-url="{{ route('session.status') }}" data-session-login-url="{{ route('login') }}">
<script>try{if(localStorage.getItem('abm.sidebar.collapsed')==='yes')document.body.classList.add('sidebar-collapsed')}catch(e){}</script>
<a class="skip-link" href="#content">Langkau ke kandungan</a>
<aside class="sidebar">
    <a class="sidebar-brand" aria-label="Sistem ABM — Utama" href="{{ route('home') }}"><img class="brand-logo" src="{{ asset('jata-negara.png') }}" alt="" width="44" height="40"><span class="nav-label">Sistem ABM<small>JPNT</small></span></a>
    @include('abm.navigation')
    <div class="sidebar-controls"><button id="sidebar-toggle" class="sidebar-toggle" type="button" aria-expanded="true" aria-label="Runtuhkan navigasi" title="Runtuhkan navigasi"><x-abm-icon name="sidebar-chevron"/></button></div>
</aside>
@php
    $roleTestProfile = request()->attributes->get(\App\Services\UjiPeranan::PROFILE);
    $activeCycleLabel = app(\App\Services\PembukaanFasa::class)->labelKitaranAktif();
    $accountName = auth()->user()->name;
    $accountInitials = str($accountName)->squish()->explode(' ')->filter()->take(2)
        ->map(fn ($word) => str($word)->substr(0, 1)->upper()->toString())->implode('') ?: '?';
@endphp
<div class="workspace">
    <header class="app-header">
        <button class="button mobile-menu" id="mobile-open" type="button" title="Menu"><x-abm-action-label icon="menu" :compact="true">Menu</x-abm-action-label></button>
        <span class="mobile-header-identity">
            <span class="system-name">Sistem ABM</span>
            <span class="mobile-cycle">{{ $activeCycleLabel }}</span>
        </span>
        <span class="cycle">@hasSection('cycle-context')@yield('cycle-context')@else{{ $activeCycleLabel }}@endif</span>
        <div class="account">
            <span class="account-name" title="{{ $accountName }}">{{ $accountName }}</span>
            <span class="account-avatar" role="img" aria-label="{{ $accountName }}" title="{{ $accountName }}">{{ $accountInitials }}</span>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="button subtle" type="submit" title="Log keluar"><x-abm-action-label icon="logout" :compact="true">Log keluar</x-abm-action-label></button></form>
        </div>
    </header>
    <main id="content" class="abm-page-layout" data-page-layout="@yield('page-variant', 'workspace')" data-page-spacing="@yield('page-spacing', 'default')" tabindex="-1">
        @if($errors->has('rujukan'))
            <p class="notice error" role="alert">{{ $errors->first('rujukan') }}</p>
        @endif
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
                    <button class="button return-action" type="submit" title="Kembali ke Superadmin"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Superadmin</x-abm-action-label></button>
                </form>
            </aside>
        @endif
        @yield('content')
    </main>
    <footer class="workspace-footer"><x-abm-footer /></footer>
</div>
<dialog id="mobile-navigation" aria-label="Navigasi"><div class="dialog-heading"><div class="mobile-navigation-identity"><strong>Sistem ABM</strong><span>{{ auth()->user()->name }}</span></div><button class="button" id="mobile-close" type="button" title="Tutup"><x-abm-action-label icon="x" :compact="true">Tutup</x-abm-action-label></button></div>@include('abm.navigation')</dialog>
<dialog id="action-confirmation" aria-labelledby="action-confirmation-title" aria-describedby="action-confirmation-message">
    <h2 id="action-confirmation-title">Pengesahan tindakan</h2>
    <p id="action-confirmation-message"></p>
    <div class="confirmation-actions">
        <button class="button return-action cancel-action" type="button" data-confirm-cancel autofocus><x-abm-action-label icon="x">Batal</x-abm-action-label></button>
        <button class="button primary" type="button" data-confirm-accept><x-abm-icon name="arrow-right" data-confirm-icon="continue"/><x-abm-icon name="trash" data-confirm-icon="delete" hidden/><span class="action-label">Teruskan</span></button>
    </div>
</dialog>
<dialog id="session-warning" class="session-warning" aria-labelledby="session-title" aria-describedby="session-description session-limit">
    <h2 id="session-title">Sesi Hampir Tamat</h2>
    <p id="session-description">Simpan kerja anda sebelum sesi tamat.</p>
    <p id="session-limit" class="small">Teruskan sesi jika anda masih bekerja. Had lapan jam tidak dilanjutkan.</p>
    <form method="post" action="{{ route('session.continue') }}">
        @csrf
        <button class="button primary" type="submit"><x-abm-action-label icon="clock">Teruskan Sesi</x-abm-action-label></button>
    </form>
</dialog>
</body>
</html>
