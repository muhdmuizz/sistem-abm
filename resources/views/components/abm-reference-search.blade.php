@props(['id', 'value' => '', 'placeholder', 'name' => 'q', 'maxlength' => 255, 'clearable' => false])
<span @class(['reference-search-control', 'reference-search-clearable' => $clearable])>
    <x-abm-icon name="search"/>
    <input id="{{ $id }}" type="search" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder }}" maxlength="{{ $maxlength }}" @if($clearable) data-review-query @endif>
    @if($clearable)<button class="button icon-button review-search-clear" type="button" data-review-clear aria-label="Kosongkan carian" title="Kosongkan carian" hidden><x-abm-icon name="x"/></button>@endif
</span>
