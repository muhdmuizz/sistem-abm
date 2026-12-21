@props(['id', 'value' => '', 'placeholder'])
<span class="reference-search-control">
    <x-abm-icon name="search"/>
    <input id="{{ $id }}" type="search" name="q" value="{{ $value }}" placeholder="{{ $placeholder }}" maxlength="255">
</span>
