{{-- ABM-LAYOUT-01: Navigation is distinct from page-content actions. --}}
<header {{ $attributes->class(['page-heading', 'abm-page-heading']) }}>
    @isset($navigation)
        <nav {{ $navigation->attributes->class(['abm-page-navigation']) }} aria-label="Navigasi halaman">{{ $navigation }}</nav>
    @endisset
    <div class="page-heading-copy">{{ $heading }}</div>
    {{ $slot }}
</header>
