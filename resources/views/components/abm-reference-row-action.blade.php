@props(['href', 'label', 'tip' => 'Pinda', 'icon' => 'pencil', 'variant' => null, 'actionId' => null, 'description' => null, 'current' => false])
<span {{ $attributes->class(['reference-action']) }}>
    <a @class(['button', 'icon-button', $variant ?? ($icon === 'pencil' ? 'info-action' : '')]) href="{{ $href }}" aria-label="{{ $label }}" @if($actionId) id="{{ $actionId }}" @endif @if($description) aria-describedby="{{ $description }}" @endif @if($current) aria-current="true" @endif><x-abm-icon :name="$icon"/></a>
    <span class="reference-action-tip" aria-hidden="true">{{ $tip }}</span>
</span>
