<dl class="bid-context-facts estimate-context-facts">
<div><dt>Kitaran ABM</dt><dd>{{ $bid->kitaran->tahun }}</dd></div><div><dt>PTJ</dt><dd>{{ $bid->ptj->nama }}</dd></div>
<div><dt>Aktiviti Kewangan</dt><dd>{{ $bid->aktivitiKewangan->nama }}</dd></div><div><dt>Status Bidaan</dt><dd>{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</dd></div>
</dl>
