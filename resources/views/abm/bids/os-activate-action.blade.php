@if($activation['needs_reason'])
    <a class="button positive-action" href="{{ route('bids.os-form', [$bid->id, $osId]) }}"><x-abm-action-label :icon="$actionIcon" :compact="$actionCompact">{{ $actionText }}</x-abm-action-label>@if($accessibleSuffix !== '')<span class="sr-only"> {{ $accessibleSuffix }}</span>@endif</a>
@else
    <form class="os-activation-form" method="post" action="{{ route('bids.os-activate', [$bid->id, $osId]) }}" data-os-activate>
        @csrf
        <input type="hidden" name="activation_context" value="os/{{ $bid->id }}/{{ $osId }}">
        <input type="hidden" name="semakan" value="{{ $bid->semakan }}">
        <button class="button positive-action" type="submit"><x-abm-action-label :icon="$actionIcon" :compact="$actionCompact">{{ $actionText }}</x-abm-action-label>@if($accessibleSuffix !== '')<span class="sr-only"> {{ $accessibleSuffix }}</span>@endif</button>
    </form>
@endif