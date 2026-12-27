@if($bid->ptj->kategori !== 'IPG' && \App\Services\PilihanOsProgram::supports($os))
    @unless($inline ?? false)<nav class="context-actions" aria-label="Program/ Aktiviti">@endunless
    <a class="button info-action" href="{{ route('programs.index', [$bid->id, 'asal_anggaran' => $estimate->id]) }}" title="Buka Program/ Aktiviti"><x-abm-action-label icon="calendar" :compact="true">Buka Program/ Aktiviti</x-abm-action-label></a>
    @unless($inline ?? false)</nav>@endunless
@endif
