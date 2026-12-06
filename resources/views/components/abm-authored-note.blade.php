@props(['label', 'message', 'author' => null, 'role' => null, 'timestamp' => null, 'context' => null])

@php($localTime = $timestamp ? \Carbon\CarbonImmutable::parse($timestamp)->setTimezone('Asia/Kuala_Lumpur') : null)
<article {{ $attributes->class('abm-authored-note') }} aria-label="{{ $label }}">
    <header>
        <strong class="abm-authored-note-label">{{ $label }}</strong>
        @if($author || $role || $localTime || $context)
            <div class="abm-authored-note-meta">
                @if($author)<strong>{{ $author }}</strong>@endif
                @if($role)<span>{{ $role }}</span>@endif
                @if($localTime)<time datetime="{{ $localTime->toIso8601String() }}">{{ $localTime->format('d/m/Y · H:i') }}</time>@endif
                @if($context)<span>{{ $context }}</span>@endif
            </div>
        @endif
    </header>
    <p class="abm-authored-note-message">{{ $message }}</p>
</article>
