@props(['href', 'label', 'tip' => 'Pinda', 'icon' => 'pencil'])
<span {{ $attributes->class(['reference-action']) }}>
    <a class="button icon-button" href="{{ $href }}" aria-label="{{ $label }}"><x-abm-icon :name="$icon"/></a>
    <span class="reference-action-tip" aria-hidden="true">{{ $tip }}</span>
</span>
