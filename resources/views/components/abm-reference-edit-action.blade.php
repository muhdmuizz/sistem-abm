@props(['href', 'label', 'tip' => 'Pinda'])
<span class="reference-action">
    <a class="button icon-button" href="{{ $href }}" aria-label="{{ $label }}"><x-abm-icon name="pencil"/></a>
    <span class="reference-action-tip" aria-hidden="true">{{ $tip }}</span>
</span>
