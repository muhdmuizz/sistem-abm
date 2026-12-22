@php($estimate=$card['estimate'])
<div class="bid-card-heading"><div><p class="os-reference">OS{{ $card['os']->kod_objek }}</p><h3>{{ $card['os']->butiran_perbelanjaan }}</h3></div><span class="status-pill {{ $estimate?->diaktifkan ? 'positive' : '' }}">{{ $estimate?->diaktifkan ? 'Diaktifkan' : 'Belum Aktif' }}</span></div>
@if($estimate?->diaktifkan)<p class="small">{{ app(\App\Services\KatalogDefinisiAnggaran::class)->untuk($card['os'],$bid) !== null ? 'Sediakan butiran melalui jadual draf.' : 'Penyediaan butiran OS ini belum dibuka.' }}</p><div class="bid-card-actions"><a class="button" href="{{ route('estimates.show',[$bid->id,$estimate->id]) }}"><x-abm-icon name="chevron"/>Buka<span class="sr-only"> OS{{ $card['os']->kod_objek }} {{ $card['os']->butiran_perbelanjaan }}</span></a>
@if(($card['deactivation'] ?? false) && ($card['activation']['admin'] || ($card['activation']['central'] && $card['activation']['open'])))
    @php($fotostat = app(\App\Services\PautanFotostat::class))
    @if($fotostat->rental($card['os']))
        <x-abm-override :active="$card['activation']['needs_reason']" label="Nyahaktifkan OS"><a class="button caution" href="{{ route('fotostat.deactivate-form', $bid->id) }}">Nyahaktifkan OS</a></x-abm-override>
    @elseif(! $fotostat->meter($card['os']))
        <x-abm-override :active="$card['activation']['needs_reason']" label="Nyahaktifkan OS"><a class="button caution" href="{{ route('bids.os-deactivate-form', [$bid->id, $card['os']->id]) }}">Nyahaktifkan OS</a></x-abm-override>
    @endif
@endif
</div>
@elseif($card['activation']['allowed'])
<div class="bid-card-actions"><x-abm-override :active="$card['activation']['needs_reason']" label="Aktifkan OS"><a @class(['button', 'primary' => ! $card['activation']['needs_reason']]) href="{{ route('bids.os-form',[$bid->id,$card['os']->id]) }}"><x-abm-icon name="plus"/>{{ $estimate ? 'Aktifkan Semula OS' : 'Aktifkan OS' }}<span class="sr-only"> OS{{ $card['os']->kod_objek }} {{ $card['os']->butiran_perbelanjaan }}</span></a></x-abm-override></div>
@else<p class="small">{{ $card['activation']['explanation'] }}</p>@endif
