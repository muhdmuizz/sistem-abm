<!doctype html>
<html lang="ms">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log Masuk · Sistem ABM</title>
    <link rel="stylesheet" href="{{ asset('abm.css').'?v=166' }}">
</head>
<body class="login-body">
<main class="login-panel" aria-labelledby="login-heading">
    <header class="login-identity">
        <img class="brand-logo" src="{{ asset('jata-negara.png') }}" alt="Jata Negara" width="44" height="40">
        <div>
            <p class="login-system-name">Sistem Anggaran Belanja Mengurus</p>
            <p class="login-organisation">Jabatan Pendidikan Negeri Terengganu</p>
        </div>
    </header>
    <section class="login-form">
        <h1 id="login-heading">Log masuk</h1>
        <p class="login-instruction">Gunakan akaun Google MyGovUC yang berdaftar dengan Sistem ABM.</p>
        @if(session('status'))
            <p class="notice success" role="status">{{ session('status') }}</p>
        @endif
        @if($errors->any())
            <p class="notice error" role="alert">{{ $errors->first() }}</p>
        @endif
        @if($configured)
            <a class="button full google-sign-in" href="{{ route('google.redirect') }}">Log masuk dengan Google</a>
        @else
            <p class="notice" id="google-unavailable">Log masuk Google belum disediakan. Sila hubungi pentadbir untuk mengaktifkan akses.</p>
            <button class="button full google-sign-in" type="button" disabled aria-describedby="google-unavailable">Log masuk dengan Google</button>
        @endif
        <p class="login-first-access"><strong>Kali pertama?</strong> Jika akaun MyGovUC anda belum didaftarkan, hubungi pentadbir Sistem ABM untuk mendapatkan akses.</p>
    </section>
    <footer class="login-footer"><x-abm-footer /></footer>
</main>
</body>
</html>
