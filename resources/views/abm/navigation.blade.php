<nav aria-label="Navigasi utama" tabindex="0">
    <div class="nav-section" role="group" aria-label="Ruang Kerja">
    <p class="nav-group" aria-hidden="true">Ruang Kerja</p>
    <a aria-label="Utama" href="{{ route('home') }}" @class(['nav-link', 'selected' => request()->routeIs('home')]) @if(request()->routeIs('home')) aria-current="page" @endif><x-abm-icon name="home"/><span class="nav-label">Utama</span></a>
    @if(app(\App\Services\RuangBidaPeruntukan::class)->canUse(auth()->user()))
    <a aria-label="Bida Peruntukan" href="{{ route('bids.index') }}" @class(['nav-link', 'selected' => request()->routeIs('bids.*','estimates.*','programs.*','gaji.preview','mystep.*')]) @if(request()->routeIs('bids.*','estimates.*','programs.*','gaji.preview','mystep.*')) aria-current="page" @endif><x-abm-icon name="wallet"/><span class="nav-label">Bida Peruntukan</span></a>
    @endif
    @if(app(\App\Services\RuangBidaPeruntukan::class)->admin(auth()->user()) || auth()->user()->penugasanPeranan()->whereIn('peranan', auth()->user()->ptj?->kategori === 'JPNT' ? ['penyelia_bidaan', 'ketua_bidaan'] : ['penyelia_bidaan'])->exists())
        <a aria-label="Semakan Bidaan" href="{{ route('reviews.index') }}" @class(['nav-link', 'selected' => request()->routeIs('reviews.*')]) @if(request()->routeIs('reviews.*')) aria-current="page" @endif><x-abm-icon name="review"/><span class="nav-label">Semakan Bidaan</span></a>
    @endif
    @if(app(\App\Services\AksesModulLaporan::class)->canUse(auth()->user(), 'analisis'))
        <a aria-label="Analisis Bidaan" href="{{ route('analysis.index') }}" @class(['nav-link', 'selected' => request()->routeIs('analysis.*')]) @if(request()->routeIs('analysis.*')) aria-current="page" @endif><x-abm-icon name="analysis-table"/><span class="nav-label">Analisis Bidaan</span></a>
    @endif
    @if(app(\App\Services\AksesModulLaporan::class)->canUse(auth()->user(), 'laporan'))
        <a aria-label="Jana Laporan" href="{{ route('reports.index') }}" @class(['nav-link', 'selected' => request()->routeIs('exports.*','reports.*')]) @if(request()->routeIs('exports.*','reports.*')) aria-current="page" @endif><x-abm-icon name="report-file"/><span class="nav-label">Jana Laporan</span></a>
    @endif
    @if(app(\App\Services\UrusPermohonanPendaftaran::class)->activities(auth()->user())->isNotEmpty())
        <a aria-label="Permohonan Pendaftaran" href="{{ route('registration.index') }}" @class(['nav-link','selected'=>request()->routeIs('registration.*')]) @if(request()->routeIs('registration.*')) aria-current="page" @endif><x-abm-icon name="file-plus"/><span class="nav-label">Permohonan Pendaftaran</span></a>
    @endif
    </div>
    @if (auth()->user()->penugasanPeranan()->where('peranan', 'superadmin')->exists())
    <div class="nav-section" role="group" aria-label="Pentadbiran">
    <p class="nav-group" aria-hidden="true">Pentadbiran</p>
    @foreach(config('abm-navigation.pentadbiran') as $key => $item)
        @php($activeAdmin = request()->routeIs(...$item['active']))
        <a aria-label="{{ $item['label'] }}" href="{{ route($item['route']) }}" @class(['nav-link', 'permission-navigation' => $key === 'permissions', 'selected' => $activeAdmin]) @if($activeAdmin) aria-current="page" @endif><x-abm-icon :name="$item['icon']"/><span class="nav-label">{{ $item['label'] }}</span></a>
    @endforeach
    </div>
    @endif
    @php($referenceLinks = app(\App\Services\SkopRujukan::class)->links(auth()->user()))
    @if($referenceLinks !== [])
    <div class="nav-section" role="group" aria-label="Rujukan">
    <p class="nav-group" aria-hidden="true">Rujukan</p>
    @foreach ($referenceLinks as $key => $item)
        @php($activeReference = $key === 'rpm' ? request()->routeIs('rpm.*') : ((request()->route('section') === $key || ($key === 'perbelanjaan-sejarah' && request()->routeIs('historical.*'))) || ($key==='aktiviti' && request()->routeIs('structure.index')) || ($key===request()->route('kind') && request()->routeIs('structure.*')) || ($key==='aktiviti' && request()->route('kind')==='pemetaan' && request()->routeIs('structure.*')) || ($key === 'os' && request()->routeIs('os-rates.*', 'os-catalogue.*', 'personnel.*', 'os-options.*'))))
        <a aria-label="{{ $item['label'] }}" href="{{ route($item['route'], $item['parameters'] ?? []) }}" @class(['nav-link', 'selected' => $activeReference]) @if($activeReference) aria-current="page" @endif><x-abm-icon :name="$item['icon']"/><span class="nav-label">{{ $item['label'] }}</span></a>
    @endforeach
    </div>
    @endif
    @if(app(\App\Services\RuangBidaPeruntukan::class)->admin(auth()->user()) && app(\App\Services\UjiPeranan::class)->available(auth()->user()))
        <div class="nav-section" role="group" aria-label="Alat Ujian">
        <p class="nav-group" aria-hidden="true">Alat Ujian</p>
        <a aria-label="Uji sebagai Peranan" href="{{ route('role-test.index') }}" @class(['nav-link', 'selected' => request()->routeIs('role-test.*')]) @if(request()->routeIs('role-test.*')) aria-current="page" @endif><x-abm-icon name="user-check"/><span class="nav-label">Uji sebagai Peranan</span></a>
        </div>
    @endif
</nav>
