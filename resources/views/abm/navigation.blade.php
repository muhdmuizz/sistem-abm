<nav aria-label="Navigasi utama" tabindex="0">
    <div class="nav-section" role="group" aria-label="Ruang Kerja">
    <p class="nav-group" aria-hidden="true">Ruang Kerja</p>
    <a aria-label="Utama" href="{{ route('home') }}" @class(['nav-link', 'selected' => request()->routeIs('home')]) @if(request()->routeIs('home')) aria-current="page" @endif><x-abm-icon name="home"/><span class="nav-label">Utama</span></a>
    @if(app(\App\Services\RuangBidaPeruntukan::class)->canUse(auth()->user()))
    <a aria-label="Bida Peruntukan" href="{{ route('bids.index') }}" @class(['nav-link', 'selected' => request()->routeIs('bids.*','estimates.*','programs.*','gaji.preview')]) @if(request()->routeIs('bids.*','estimates.*','programs.*','gaji.preview')) aria-current="page" @endif><x-abm-icon name="wallet"/><span class="nav-label">Bida Peruntukan</span></a>
    @endif
    @if(app(\App\Services\RuangBidaPeruntukan::class)->admin(auth()->user()) || auth()->user()->penugasanPeranan()->whereIn('peranan', auth()->user()->ptj?->kategori === 'JPNT' ? ['penyelia_bidaan', 'ketua_bidaan'] : ['penyelia_bidaan'])->exists())
        <a aria-label="Semakan Bidaan" href="{{ route('reviews.index') }}" @class(['nav-link', 'selected' => request()->routeIs('reviews.*')]) @if(request()->routeIs('reviews.*')) aria-current="page" @endif><x-abm-icon name="review"/><span class="nav-label">Semakan Bidaan</span></a>
    @endif
    </div>
    @if (auth()->user()->penugasanPeranan()->where('peranan', 'superadmin')->exists())
    <div class="nav-section" role="group" aria-label="Pentadbiran">
    <p class="nav-group" aria-hidden="true">Pentadbiran</p>
    <a aria-label="Kitaran ABM" href="{{ route('cycles.index') }}" @class(['nav-link', 'selected' => request()->routeIs('cycles.*','phases.*')]) @if(request()->routeIs('cycles.*','phases.*')) aria-current="page" @endif><x-abm-icon name="calendar"/><span class="nav-label">Kitaran ABM</span></a>
    <a aria-label="Pengguna & Peranan" href="{{ route('users.index') }}" @class(['nav-link', 'selected' => request()->routeIs('users.*')]) @if(request()->routeIs('users.*')) aria-current="page" @endif><x-abm-icon name="users"/><span class="nav-label">Pengguna & Peranan</span></a>
    <a aria-label="Pengurusan Aktiviti Kewangan" href="{{ route('permissions.index') }}" @class(['nav-link', 'permission-navigation', 'selected' => request()->routeIs('permissions.*')]) @if(request()->routeIs('permissions.*')) aria-current="page" @endif><x-abm-icon name="settings"/><span class="nav-label">Pengurusan Aktiviti Kewangan</span></a>
    <a aria-label="Cadangan Item Baharu" href="{{ route('item-proposals.index') }}" @class(['nav-link', 'selected' => request()->routeIs('item-proposals.*')]) @if(request()->routeIs('item-proposals.*')) aria-current="page" @endif><x-abm-icon name="file-plus"/><span class="nav-label">Cadangan Item Baharu</span></a>
    </div>
    <div class="nav-section" role="group" aria-label="Rujukan">
    <p class="nav-group" aria-hidden="true">Rujukan</p>
    @foreach (['ptj' => 'PTJ', 'aktiviti' => 'Aktiviti Kewangan', 'tempat-bertugas' => 'Tempat Bertugas', 'os' => 'OS'] as $key => $label)
        @php($activeReference = request()->route('section') === $key || ($key==='aktiviti' && request()->routeIs('structure.index')) || ($key===request()->route('kind') && request()->routeIs('structure.*')) || ($key==='aktiviti' && request()->route('kind')==='pemetaan' && request()->routeIs('structure.*')) || ($key === 'os' && request()->routeIs('os-rates.*', 'os-catalogue.*', 'personnel.*', 'os-options.*')))
        <a aria-label="{{ $label }}" href="{{ route('references', $key) }}" @class(['nav-link', 'selected' => $activeReference]) @if($activeReference) aria-current="page" @endif><x-abm-icon :name="['ptj' => 'building', 'aktiviti' => 'list', 'tempat-bertugas' => 'map-pin', 'os' => 'book'][$key]"/><span class="nav-label">{{ $label }}</span></a>
    @endforeach
    <a aria-label="Objektif RPM" href="{{ route('rpm.index') }}" @class(['nav-link', 'selected' => request()->routeIs('rpm.*')]) @if(request()->routeIs('rpm.*')) aria-current="page" @endif><x-abm-icon name="target"/><span class="nav-label">Objektif RPM</span></a>
    </div>
    @if(app(\App\Services\UjiPeranan::class)->available(auth()->user()))
        <div class="nav-section" role="group" aria-label="Alat Ujian">
        <p class="nav-group" aria-hidden="true">Alat Ujian</p>
        <a aria-label="Uji sebagai Peranan" href="{{ route('role-test.index') }}" @class(['nav-link', 'selected' => request()->routeIs('role-test.*')]) @if(request()->routeIs('role-test.*')) aria-current="page" @endif><x-abm-icon name="user-check"/><span class="nav-label">Uji sebagai Peranan</span></a>
        </div>
    @endif
    @endif
</nav>
