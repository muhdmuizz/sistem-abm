<td class="reference-action-cell" data-label="Tindakan">
    <div class="os-row-actions">
        @if($os->adaKadarTerurus() || \App\Services\RujukanKadarUmum::supports($os) || \App\Services\RujukanKadarBerkongsi::family($os) !== null)
            <x-abm-reference-row-action class="os-rate-action" icon="eye" tip="Kadar Rujukan"
                :href="route('os-rates.index', ['os' => $os->id, 'senarai' => $context])"
                :label="'Kadar Rujukan '.$os->label()"/>
        @elseif(app(\App\Services\SumberRujukanOs::class)->sourcesFor($os) !== [])
            <x-abm-reference-row-action class="os-rate-action" icon="eye" tip="Lihat Rujukan"
                :href="route('os-catalogue.source', ['os' => $os->id, 'senarai' => $context])"
                :label="'Lihat Rujukan '.$os->label()"/>
        @endif
        @php($hasOptions=\App\Services\RujukanPilihanOs::groupsFor($os) !== [])
        @if($canManage)
        <x-abm-reference-row-action class="os-edit-action" :href="route('os-catalogue.edit', [$os] + $context)" :label="'Pinda '.$os->label()"/>
        @if($os->sedangDigunakan() && $hasOptions)
            <x-abm-reference-row-action icon="list" :href="route('os-options.index', $os)" :label="'Urus Pilihan '.$os->label()" tip="Urus Pilihan" />
        @endif
        @unless($os->sedangDigunakan())
            <span class="reference-action os-other-actions">
                <button class="button subtle icon-button" type="button" popovertarget="os-actions-{{ $os->id }}"
                    aria-controls="os-actions-{{ $os->id }}" aria-label="Tindakan lain {{ $os->label() }}"><x-abm-icon name="ellipsis"/></button>
                <span class="reference-action-tip" aria-hidden="true">Tindakan lain</span>
            </span>
            <div class="os-action-popover" id="os-actions-{{ $os->id }}" popover role="group" aria-label="Tindakan lain {{ $os->label() }}">
                @if($hasOptions)<a class="button subtle" href="{{ route('os-options.index',$os) }}"><x-abm-action-label icon="settings">Urus Pilihan</x-abm-action-label></a>@endif
                <a class="button subtle danger" href="{{ route('os-catalogue.delete-form', [$os] + $context) }}"
                    aria-label="Padam {{ $os->label() }}" autofocus><x-abm-action-label icon="trash" :compact="true">Padam</x-abm-action-label></a>
            </div>
        @endunless
        @elseif($hasOptions)
            <x-abm-reference-row-action icon="list" :href="route('os-options.index', $os)" :label="'Lihat Pilihan '.$os->label()" tip="Lihat Pilihan" />
        @endif
    </div>
</td>
