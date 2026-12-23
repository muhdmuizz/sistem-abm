@props(['icon', 'compact' => false])
<x-abm-icon :name="$icon"/><span class="action-label" @if($compact) data-compact @endif>{{ $slot }}</span>
