@php
    $actor = auth()->user();
    $workspace = app(\App\Services\RuangBidaPeruntukan::class);
    $admin = $workspace->admin($actor);
    $reports = app(\App\Services\AksesModulLaporan::class);
    $link = function ($label, $destination, $icon, $active, $parameters = [], $permission = false) {
        return ['label' => $label, 'route' => $destination, 'icon' => $icon, 'active' => $active,
            'current' => $active ? (request()->routeIs($destination) ? 'page' : 'location') : null,
            'parameters' => $parameters, 'permission' => $permission];
    };
    $work = [];
    $analysis = [];
    $administration = [];
    $references = [];
    $testTools = [];

    if ($workspace->canUse($actor)) {
        $work[] = $link('Bida Peruntukan', 'bids.index', 'wallet', request()->routeIs('bids.*', 'estimates.*', 'programs.*', 'gaji.*', 'mystep.*'));
    }
    if ($admin || $actor->penugasanPeranan()->whereIn('peranan', $actor->ptj?->kategori === 'JPNT' ? ['penyelia_bidaan', 'ketua_bidaan'] : ['penyelia_bidaan'])->exists()) {
        $work[] = $link('Semakan Bidaan', 'reviews.index', 'review', request()->routeIs('reviews.*'));
    }
    if (app(\App\Services\UrusPermohonanPendaftaran::class)->activities($actor)->isNotEmpty()) {
        $work[] = $link('Permohonan Pendaftaran', 'registration.index', 'user-plus', request()->routeIs('registration.*'));
    }
    if ($reports->canUse($actor, 'analisis')) {
        $analysis[] = $link('Analisis Bidaan', 'analysis.index', 'analysis-table', request()->routeIs('analysis.*'));
    }
    if ($reports->canUse($actor, 'laporan')) {
        $analysis[] = $link('Jana Laporan', 'reports.index', 'report-file', request()->routeIs('exports.*', 'reports.*'));
    }
    if ($actor->penugasanPeranan()->where('peranan', 'superadmin')->exists()) {
        foreach (config('abm-navigation.pentadbiran') as $key => $item) {
            $administration[] = $link($item['label'], $item['route'], $item['icon'], request()->routeIs(...$item['active']), [], $key === 'permissions');
        }
    }
    foreach (app(\App\Services\SkopRujukan::class)->links($actor) as $key => $item) {
        $activeReference = $key === 'rpm' ? request()->routeIs('rpm.*') : ((request()->route('section') === $key || ($key === 'perbelanjaan-sejarah' && request()->routeIs('historical.*'))) || ($key === 'aktiviti' && request()->routeIs('structure.index')) || ($key === request()->route('kind') && request()->routeIs('structure.*')) || ($key === 'aktiviti' && request()->route('kind') === 'pemetaan' && request()->routeIs('structure.*')) || ($key === 'os' && request()->routeIs('os-rates.*', 'os-catalogue.*', 'personnel.*', 'os-options.*')));
        $references[] = $link($item['label'], $item['route'], $item['icon'], $activeReference, $item['parameters'] ?? []);
    }
    if ($admin && app(\App\Services\UjiPeranan::class)->available($actor)) {
        $testTools[] = $link('Uji sebagai Peranan', 'role-test.index', 'user-check', request()->routeIs('role-test.*'));
    }
    $groups = [
        'work' => ['label' => 'Ruang Kerja', 'icon' => 'briefcase', 'links' => $work],
        'analysis' => ['label' => 'Analisis & Laporan', 'icon' => 'chart-line', 'links' => $analysis],
        'administration' => ['label' => 'Pentadbiran', 'icon' => 'landmark', 'links' => $administration],
        'references' => ['label' => 'Rujukan', 'icon' => 'book-open', 'links' => $references],
        'test-tools' => ['label' => 'Alat Ujian', 'icon' => 'flask', 'links' => $testTools],
    ];
@endphp
<nav aria-label="Navigasi utama" tabindex="0">
    <a aria-label="Utama" href="{{ route('home') }}" @class(['nav-link', 'nav-home', 'selected' => request()->routeIs('home')]) @if(request()->routeIs('home')) aria-current="page" @endif><x-abm-icon name="home"/><span class="nav-label">Utama</span></a>
    @foreach($groups as $key => $group)
        @continue($group['links'] === [])
        @php($activeGroup = collect($group['links'])->contains('active', true))
        <details class="nav-section nav-disclosure" data-nav-group="{{ $key }}" aria-label="{{ $group['label'] }}" @if($activeGroup) data-active-group="true" @endif open>
            <summary class="nav-group-heading">
                <x-abm-icon :name="$group['icon']"/>
                <span class="nav-group-label">{{ $group['label'] }}</span>
                <x-abm-icon name="chevron" class="nav-group-chevron"/>
            </summary>
            <div class="nav-children" role="group" aria-label="{{ $group['label'] }}">
                @foreach($group['links'] as $item)
                    <a aria-label="{{ $item['label'] }}" href="{{ route($item['route'], $item['parameters']) }}" @class(['nav-link', 'permission-navigation' => $item['permission'], 'selected' => $item['active']]) @if($item['current']) aria-current="{{ $item['current'] }}" @endif><x-abm-icon :name="$item['icon']"/><span class="nav-label">{{ $item['label'] }}</span></a>
                @endforeach
            </div>
        </details>
    @endforeach
</nav>