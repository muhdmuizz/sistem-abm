{{-- ABM-LAYOUT-01: Shared title and page-level action region. The page owns content and permissions. --}}
<header {{ $attributes->class(['page-heading', 'abm-page-heading']) }}>
    <div class="page-heading-copy">{{ $heading }}</div>
    {{ $slot }}
</header>
