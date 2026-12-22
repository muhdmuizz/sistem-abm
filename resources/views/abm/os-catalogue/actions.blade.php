<td class="reference-action-cell" data-label="Tindakan">
    <div class="os-row-actions">
        @if($os->adaKadarTerurus() || \App\Services\RujukanKadarUmum::supports($os) || \App\Services\RujukanKadarBerkongsi::family($os) !== null)
            <x-abm-reference-row-action class="os-rate-action" icon="eye" tip="Kadar Rujukan"
                :href="route('os-rates.index', ['os' => $os->id, 'senarai' => $context])"
                :label="'Kadar Rujukan '.$os->butiran_perbelanjaan"/>
        @elseif(app(\App\Services\SumberRujukanOs::class)->sourcesFor($os) !== [])
            <x-abm-reference-row-action class="os-rate-action" icon="eye" tip="Lihat Rujukan"
                :href="route('os-catalogue.source', ['os' => $os->id, 'senarai' => $context])"
                :label="'Lihat Rujukan '.$os->butiran_perbelanjaan"/>
        @endif
        @if(\App\Services\RujukanPilihanOs::groupsFor($os) !== [])
            <x-abm-reference-row-action :href="route('os-options.index', $os)" :label="'Urus Pilihan '.$os->butiran_perbelanjaan" tip="Urus Pilihan" />
        @endif
        @unless($os->sedangDigunakan())
            <x-abm-reference-row-action class="os-edit-action" :href="route('os-catalogue.edit', [$os] + $context)"
                :label="'Pinda '.$os->butiran_perbelanjaan"/>
            <span class="reference-action os-other-actions">
                <button class="button subtle icon-button" type="button" popovertarget="os-actions-{{ $os->id }}"
                    aria-controls="os-actions-{{ $os->id }}" aria-label="Tindakan lain {{ $os->butiran_perbelanjaan }}"><x-abm-icon name="ellipsis"/></button>
                <span class="reference-action-tip" aria-hidden="true">Tindakan lain</span>
            </span>
            <div class="os-action-popover" id="os-actions-{{ $os->id }}" popover role="group" aria-label="Tindakan lain {{ $os->butiran_perbelanjaan }}">
                <a class="button subtle danger" href="{{ route('os-catalogue.delete-form', [$os] + $context) }}"
                    aria-label="Padam {{ $os->butiran_perbelanjaan }}" autofocus><x-abm-icon name="trash"/>Padam</a>
            </div>
        @endunless
        @if($os->sedangDigunakan() && !$os->adaKadarTerurus() && app(\App\Services\SumberRujukanOs::class)->sourcesFor($os) === [])
            <span class="small os-actions-unavailable">Sedang digunakan</span>
        @endif
    </div>
</td>
