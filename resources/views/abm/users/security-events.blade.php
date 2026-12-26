@extends('abm.layout')
@section('title', 'Peristiwa Keselamatan')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Pentadbiran</p><h1>Peristiwa Keselamatan</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('users.index') }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
<form class="search-form security-events-filter" method="get" action="{{ route('security-events.index') }}" data-live-filter="security-results">
    <label for="security-events-filter">Paparan</label>
    <div class="inline-controls">
        <select id="security-events-filter" name="paparan">
            <option value="semua" @selected($filter==='semua')>Semua Peristiwa</option>
            <option value="perhatian" @selected($filter==='perhatian')>Perlu Perhatian</option>
        </select>
        <button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button>
        <a class="button subtle filter-reset" href="{{ route('security-events.index') }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
    </div>
</form>
<div id="security-results" data-live-filter-results><p class="small" data-live-filter-count>{{ $events->total() }} peristiwa</p>
<div class="data-table"><table><thead><tr>
    <th>Tarikh / Masa</th><th>Peristiwa</th><th>Pelaku</th><th>Sasaran</th><th>Konteks</th><th style="text-align:right">Bilangan</th><th>Status</th>
</tr></thead><tbody>
@forelse($events as $event)
<tr>
    <td data-label="Tarikh / Masa">{{ \Illuminate\Support\Carbon::parse($event->last_seen_at)->timezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i:s') }}</td>
    <td data-label="Peristiwa">{{ $labels[$event->event_type] ?? 'Peristiwa Keselamatan' }}</td>
    <td data-label="Pelaku">{{ $event->actor_name ?? ($event->actor_id ? '#'.$event->actor_id : '—') }}</td>
    <td data-label="Sasaran">{{ $event->target_name ?? ($event->target_id ? '#'.$event->target_id : '—') }}</td>
    <td data-label="Konteks">{{ \App\Services\PeristiwaKeselamatan::konteks($event->route_name, $event->audit_id) }}</td>
    <td data-label="Bilangan" style="text-align:right">{{ number_format($event->occurrences) }}</td>
    <td data-label="Status">@if($event->alert_required_at)<span class="status-pill security-attention">Perlu Perhatian</span>@else<span class="status-pill">Direkodkan</span>@endif</td>
</tr>
@empty<tr><td class="table-empty" colspan="7">Tiada peristiwa keselamatan.</td></tr>@endforelse
</tbody></table></div>
<div class="pagination"><span>Halaman {{ $events->currentPage() }} daripada {{ $events->lastPage() }}</span><div>@if($events->previousPageUrl())<a href="{{ $events->previousPageUrl() }}">Sebelumnya</a>@endif @if($events->nextPageUrl())<a href="{{ $events->nextPageUrl() }}">Seterusnya</a>@endif</div></div>
</div>
@endsection
