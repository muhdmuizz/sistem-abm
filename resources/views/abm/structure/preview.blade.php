@extends('abm.layout')
@section('title','Semak Impak Struktur Rujukan')
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1>Semak Impak Struktur Rujukan</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('structure.form',[$kind,$id]) }}" title="Kembali ke Pindaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Pindaan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<section class="form-section"><h2>Perubahan Berkuat Kuasa</h2><dl class="proposal-facts"><div><dt>Sebelum</dt><dd>@foreach($beforeDisplay as $label=>$value)<div>{{ $label }}: {{ $value ?? '—' }}</div>@endforeach</dd></div><div><dt>Selepas</dt><dd>@foreach($afterDisplay as $label=>$value)<div>{{ $label }}: {{ $value ?? '—' }}</div>@endforeach</dd></div><div class="proposal-wide"><dt>Alasan pindaan dan rujukan kelulusan</dt><dd>{{ $reason }}</dd></div></dl></section>
<section class="form-section"><h2>Kesan kepada Kitaran</h2><dl class="proposal-facts"><div><dt>Kitaran Aktif</dt><dd>{{ implode(', ',$impact['scope']['active']) ?: 'Tiada' }}</dd></div><div><dt>Kitaran Akan Datang</dt><dd>{{ implode(', ',$impact['scope']['future']) ?: 'Kitaran baharu selepas penerbitan' }}</dd></div><div><dt>Kitaran Tidak Aktif Dikekalkan</dt><dd>{{ implode(', ',$impact['scope']['closed']) ?: 'Tiada' }} · {{ $impact['closed'] }} bidaan</dd></div><div><dt>Bidaan terkesan</dt><dd>{{ count($impact['rows']) }}</dd></div></dl><p class="notice">Versi penghantaran asal dan kebenaran pengguna tidak diubah secara automatik. Kitaran berikutan tahun aktif termasuk dalam Kitaran Akan Datang walaupun pernah dibuka.</p>
@foreach($impact['warnings'] as $warning)<p class="notice">{{ $warning }}</p>@endforeach
@if($impact['blocked'])<div class="notice danger" role="alert"><strong>Penerbitan disekat</strong><ul>@foreach($impact['blocked'] as $block)<li>{{ $block }}</li>@endforeach</ul></div>@endif
@if($impact['rows'])<div class="data-table proposal-list os-rate-table" role="region" aria-label="Senarai bidaan terkesan" tabindex="0"><table><thead><tr><th scope="col">Kitaran</th><th scope="col">PTJ</th><th scope="col">Bidaan</th><th scope="col">Status</th><th scope="col" class="numeric">OS12000 Sebelum (RM)</th><th scope="col" class="numeric">OS12000 Selepas (RM)</th></tr></thead><tbody>@foreach($impact['rows'] as $row)<tr><td data-label="Kitaran">{{ $row['cycle'] }}</td><td data-label="PTJ">{{ $row['ptj'] }}</td><td data-label="Bidaan">#{{ $row['bid'] }}</td><td data-label="Status">{{ \App\Services\RuangBidaPeruntukan::STATUS[$row['status']] }}</td><td data-label="OS12000 Sebelum" class="numeric">@if($row['before']!==null)<x-abm-money :amount="$row['before']"/>@else — @endif</td><td data-label="OS12000 Selepas" class="numeric">@if($row['after']!==null)<x-abm-money :amount="$row['after']"/>@else — @endif</td></tr>@endforeach</tbody></table></div>@endif
<form class="form-actions" method="post" action="{{ route('structure.publish',[$kind,$id]) }}">@csrf<input type="hidden" name="confirmation" value="{{ $confirmation }}">@unless($impact['blocked'])<label class="check-label"><input type="checkbox" name="disahkan" value="1" required> Saya mengesahkan impak ini.</label>@endunless<a class="button return-action cancel-action" href="{{ route('structure.form',[$kind,$id]) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a>@unless($impact['blocked'])<button class="button caution" type="submit"><x-abm-action-label icon="upload">Sahkan dan Terbitkan</x-abm-action-label></button>@endunless</form></section>
@endsection
