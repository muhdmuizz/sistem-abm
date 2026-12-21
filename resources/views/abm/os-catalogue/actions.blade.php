<td class="reference-action-cell" data-label="Tindakan">
    <div class="os-row-actions">
        @if($os->adaKadarTerurus())
            <a class="button os-rate-action" href="{{ route('os-rates.index', ['os' => $os->id, 'senarai' => $context]) }}"
                aria-label="Kadar Rujukan {{ $os->butiran_perbelanjaan }}">Kadar Rujukan</a>
        @elseif(app(\App\Services\SumberRujukanOs::class)->sourcesFor($os) !== [])
            <a class="button os-rate-action" href="{{ route('os-catalogue.source', ['os' => $os->id, 'senarai' => $context]) }}"
                aria-label="Lihat Rujukan {{ $os->butiran_perbelanjaan }}">Lihat Rujukan</a>
        @endif
        @unless($os->sedangDigunakan())
            <a class="button os-edit-action" href="{{ route('os-catalogue.edit', [$os] + $context) }}"
                aria-label="Pinda {{ $os->butiran_perbelanjaan }}">Pinda</a>
            <button class="button os-other-actions" type="button" popovertarget="os-actions-{{ $os->id }}"
                aria-controls="os-actions-{{ $os->id }}" aria-label="Tindakan lain {{ $os->butiran_perbelanjaan }}">Tindakan lain</button>
            <div class="os-action-popover" id="os-actions-{{ $os->id }}" popover role="group" aria-label="Tindakan lain {{ $os->butiran_perbelanjaan }}">
                <a class="button danger" href="{{ route('os-catalogue.delete-form', [$os] + $context) }}"
                    aria-label="Padam {{ $os->butiran_perbelanjaan }}" autofocus><x-abm-icon name="trash"/>Padam</a>
            </div>
        @endunless
        @if($os->sedangDigunakan() && !$os->adaKadarTerurus() && app(\App\Services\SumberRujukanOs::class)->sourcesFor($os) === [])
            <span class="small os-actions-unavailable">Sedang digunakan</span>
        @endif
    </div>
</td>
