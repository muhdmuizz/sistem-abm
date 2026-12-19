@props(['active' => true, 'label' => null, 'expanded' => false])
@if($active)
    <details class="abm-override" @if($expanded) open @endif>
        <summary>Pintasan Superadmin{{ $label ? " · ".$label : "" }}</summary>
        <div class="abm-override-body">{{ $slot }}</div>
    </details>
@else
    {{ $slot }}
@endif
