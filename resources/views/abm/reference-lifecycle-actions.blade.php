@php
    $menuId = 'organisation-actions-'.$section.'-'.$reference->id;
    $routeFields = ['section' => $section, 'record' => $reference->id];
    [$actionLabel, $actionIcon] = \App\Services\KitarHayatRujukanOrganisasi::TINDAKAN[$action];
@endphp
<td class="reference-action-cell" data-label="Tindakan">
    <div class="reference-lifecycle-actions">
        <x-abm-reference-row-action :href="route('organisational-references.edit', $routeFields + $context)"
            :label="'Pinda '.$reference->nama"/>
        <span class="reference-action">
            <button class="button subtle icon-button" type="button" popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}"
                aria-label="Tindakan lain {{ $reference->nama }}"><x-abm-icon name="ellipsis"/></button>
            <span class="reference-action-tip" aria-hidden="true">Tindakan lain</span>
        </span>
        <div class="os-action-popover" id="{{ $menuId }}" popover role="group" aria-label="Tindakan lain {{ $reference->nama }}">
            <a @class(['button', 'subtle', 'danger' => $action === 'padam', 'caution' => $action === 'nyahaktifkan', 'positive-action' => $action === 'aktifkan-semula']) autofocus
                href="{{ route('organisational-references.lifecycle-confirm', $routeFields + ['action' => $action] + $context) }}">
                <x-abm-icon :name="$actionIcon"/>{{ $actionLabel }}
            </a>
            @if(in_array($section,['ptj','tempat-bertugas'],true) && app(\App\Services\UrusRujukanOrganisasi::class)->editable($reference) === ['nama'])<a class="button subtle" href="{{ route('structure.form',[$section,$reference->id]) }}" title="Pinda Struktur"><x-abm-action-label icon="pencil" :compact="true">Pinda Struktur</x-abm-action-label></a>@endif
        </div>
    </div>
</td>
