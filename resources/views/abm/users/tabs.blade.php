<nav class="report-tabs" aria-label="Pengguna & Peranan">
    <a class="button {{ $activeUsers==='list'?'primary':'subtle' }}" href="{{ route('users.index') }}" @if($activeUsers==='list') aria-current="page" @endif><x-abm-action-label icon="users">Senarai Pengguna</x-abm-action-label></a>
    <a class="button {{ $activeUsers==='requests'?'primary':'subtle' }}" href="{{ route('users.registrations.index') }}" @if($activeUsers==='requests') aria-current="page" @endif><x-abm-action-label icon="file-plus">Permohonan Pendaftaran</x-abm-action-label></a>
</nav>
