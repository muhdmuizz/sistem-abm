@extends('abm.layout')
@section('title','Pemetaan Aktiviti–OS')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1 id="structure-heading">Pemetaan Aktiviti–OS</h1>
        <p class="intro">Kod Aktiviti berkuat kuasa bagi Kitaran aktif dan akan datang.</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('references','aktiviti') }}" title="Kembali ke Aktiviti Kewangan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Aktiviti Kewangan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($canManage)<p class="notice">Kod pengiraan kanonik dan kebenaran pengguna tidak diubah secara automatik. Penggantian kod perakaunan memerlukan semakan impak serta rujukan kelulusan.</p>@endif
<form class="search-form review-filter-toolbar os-reference-filters" method="get" action="{{ route('structure.index') }}" data-live-filter="structure-list-results"><label for="mapping-activity">Aktiviti Kewangan<select id="mapping-activity" name="aktiviti"><option value="">Semua</option>@foreach($activities as $activity)<option value="{{ $activity->id }}" @selected((string)($filters['aktiviti']??'')===(string)$activity->id)>{{ $activity->nama }}</option>@endforeach</select></label><label for="mapping-search">Carian<x-abm-reference-search id="mapping-search" :value="$filters['q']??''" placeholder="Kod Aktiviti atau OS"/></label><button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('structure.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a></form>
<div id="structure-list-results" data-live-filter-results>
<p class="small" data-live-filter-count>{{ number_format($records->total()) }} rekod pemetaan</p>
<div class="data-table reference-list-table os-rate-table" role="region" aria-labelledby="structure-heading" tabindex="0"><table><thead><tr><th scope="col">Aktiviti Kewangan</th><th scope="col">Kod Aktiviti Asal</th><th scope="col">Kod Berkuat Kuasa (Akan Datang)</th><th scope="col">OS</th>@if($canManage)<th scope="col" class="reference-action-heading">Tindakan</th>@endif</tr></thead><tbody>
@forelse($records as $row)<tr><td data-label="Aktiviti Kewangan">{{ $row->aktivitiKewangan->nama }}</td><td data-label="Kod Aktiviti Asal">{{ $row->kodAktiviti?->kod_aktiviti ?? '—' }}</td><td data-label="Kod Berkuat Kuasa">{{ app(\App\Services\RujukanStrukturBerkitaran::class)->mapping($row)['kod_aktiviti'] ?? '—' }}</td><td data-label="OS">{{ $row->rujukanOs->kod_objek }} — {{ $row->rujukanOs->label() }}</td>@if($canManage)<td class="reference-action-cell" data-label="Tindakan">@if($row->kodAktiviti && !$row->rujukanOs->dikecualikan)<x-abm-reference-row-action :href="route('structure.form',['pemetaan',$row->id])" :label="'Pinda pemetaan '.$row->rujukanOs->label()"/>@else<span class="small">Rujukan sahaja</span>@endif</td>@endif</tr>@empty<tr><td colspan="{{ 4 + (int) $canManage }}" class="table-empty">Tiada pemetaan sepadan.</td></tr>@endforelse
</tbody></table></div><x-abm-compact-pager :paginator="$records"/>
</div>
@endsection
