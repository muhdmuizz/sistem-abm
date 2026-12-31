@php($estimate=$card['estimate'])
<div class="bid-card-heading"><div><p class="os-reference">OS{{ $card['os']->kod_objek }}</p><h3>{{ $card['os']->label() }}</h3></div><span class="status-pill {{ $estimate?->diaktifkan ? 'positive' : '' }}">{{ $estimate?->diaktifkan ? 'Diaktifkan' : 'Belum Aktif' }}</span></div>
@if($estimate?->diaktifkan)<p class="small">{{ app(\App\Services\KatalogDefinisiAnggaran::class)->untuk($card['os'],$bid) !== null ? 'Sediakan butiran melalui jadual draf.' : 'Penyediaan butiran OS ini belum dibuka.' }}</p><div class="bid-card-actions"><a class="button primary" href="{{ route('estimates.show',[$bid->id,$estimate->id]) }}"><x-abm-action-label icon="folder-open" :compact="true">Buka</x-abm-action-label><span class="sr-only"> OS{{ $card['os']->kod_objek }} {{ $card['os']->label() }}</span></a>
@if(($card['deactivation'] ?? false) && ($card['activation']['admin'] || ($card['activation']['central'] && $card['activation']['open'])))
    @php($fotostat = app(\App\Services\PautanFotostat::class))
    @if($fotostat->rental($card['os']))
        <a class="button caution" href="{{ route('fotostat.deactivate-form', $bid->id) }}" title="Nyahaktifkan OS"><x-abm-action-label icon="power-off" :compact="true">Nyahaktifkan OS</x-abm-action-label></a>
    @elseif(! $fotostat->meter($card['os']))
        <a class="button caution" href="{{ route('bids.os-deactivate-form', [$bid->id, $card['os']->id]) }}" title="Nyahaktifkan OS"><x-abm-action-label icon="power-off" :compact="true">Nyahaktifkan OS</x-abm-action-label></a>
    @endif
@endif
</div>
@elseif($card['activation']['allowed'])
@if(app(\App\Services\PautanFotostat::class)->rental($card['os']))
    <p class="small">OS24000 Sewaan Mesin Fotostat dan Riso dan OS29000 Bacaan Meter akan diaktifkan bersama. Draf sedia ada dikekalkan.</p>
@endif
<div class="bid-card-actions">
    @include('abm.bids.os-activate-action', [
        'osId' => $card['os']->id, 'activation' => $card['activation'],
        'actionIcon' => $estimate ? 'archive-restore' : 'power', 'actionCompact' => true,
        'actionText' => $estimate ? 'Aktifkan Semula OS' : 'Aktifkan OS',
        'accessibleSuffix' => 'OS'.$card['os']->kod_objek.' '.$card['os']->label(),
    ])
</div>
@else<p class="small">{{ $card['activation']['explanation'] }}</p>@endif
