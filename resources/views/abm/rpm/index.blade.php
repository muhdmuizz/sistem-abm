@extends('abm.layout')
@section('title','Rujukan RPM')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1 id="rpm-heading">Objektif RPM</h1>
        <p class="intro">Teras Strategik, Strategi dan Prakarsa.</p>
    </x-slot:heading>
</x-abm-page-header>
<form class="search-form review-filter-toolbar os-rate-filters" method="get" action="{{ route('rpm.index') }}" data-live-filter="rpm-list-results">
<label for="rpm-level">Jenis<select id="rpm-level" data-live-filter-context data-live-filter-context-query name="jenis">@foreach(\App\Services\UrusRujukanRpm::LEVELS as $type=>$info)<option value="{{ $type }}" @selected($type===$level)>{{ $info[1] }}</option>@endforeach</select></label>
<label for="rpm-search">Carian<x-abm-reference-search id="rpm-search" :value="$query['q']??''" placeholder="Cari tajuk RPM"/></label>
<label for="rpm-status">Status<select id="rpm-status" name="status"><option value="">Semua</option><option value="aktif" @selected(($query['status']??'')==='aktif')>Aktif</option><option value="nyahaktif" @selected(($query['status']??'')==='nyahaktif')>Tidak Aktif</option></select></label><button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('rpm.index',['jenis'=>$level]) }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a></form>
<div id="rpm-list-results" data-live-filter-results>
<div class="bid-section-heading os-list-heading"><p class="small" data-live-filter-count>{{ $records->total() }} rekod</p>@if($canManage)<a class="button primary" href="{{ route('rpm.create',$level) }}" title="Tambah Rujukan"><x-abm-action-label icon="plus" :compact="true">Tambah Rujukan</x-abm-action-label></a>@endif</div>
<div class="data-table reference-list-table os-rate-table" role="region" aria-labelledby="rpm-heading" tabindex="0"><table><thead><tr><th scope="col">Nombor</th>@if($fk)<th scope="col">Induk</th>@endif<th scope="col">{{ $title }}</th><th scope="col">Status</th>@if($canManage)<th scope="col" class="reference-action-heading">Tindakan</th>@endif</tr></thead><tbody>
@forelse($records as $row)
@php($action=$row->nyahaktif_pada?'aktifkan-semula':'nyahaktifkan')@php([$label,$icon]=\App\Services\KitarHayatRujukanOrganisasi::TINDAKAN[$action])@php($menuId='rpm-action-'.$row->id)
<tr><td data-label="Nombor">{{ $row->nombor }}</td>@if($fk)<td data-label="Induk">{{ $parents[$row->{$fk}]->nama_paparan ?? $parents[$row->{$fk}]->tajuk ?? '—' }}</td>@endif<td data-label="{{ $title }}">{{ $row->nama_paparan ?? $row->tajuk }}</td><td data-label="Status"><span @class(['status-pill','positive'=>$row->nyahaktif_pada===null])>{{ $row->nyahaktif_pada?'Tidak aktif':'Aktif' }}</span></td>@if($canManage)<td class="reference-action-cell" data-label="Tindakan"><div class="reference-lifecycle-actions"><x-abm-reference-row-action :href="route('rpm.edit',[$level,$row->id])" :label="'Pinda '.$row->tajuk"/>
<span class="reference-action"><button class="button subtle icon-button" type="button" popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}" aria-label="Tindakan lain {{ $row->tajuk }}"><x-abm-icon name="ellipsis"/></button><span class="reference-action-tip" aria-hidden="true">Tindakan lain</span></span><div class="os-action-popover" id="{{ $menuId }}" popover role="group" aria-label="Tindakan lain {{ $row->tajuk }}"><a class="button subtle" autofocus href="{{ route('rpm.confirm',[$level,$row->id,$action]) }}"><x-abm-icon :name="$icon"/>{{ $label }}</a>@if(app(\App\Services\UrusRujukanRpm::class)->canDelete($level,$row))<a class="button subtle danger" href="{{ route('rpm.confirm',[$level,$row->id,'padam']) }}" title="Padam"><x-abm-action-label icon="trash" :compact="true">Padam</x-abm-action-label></a>@endif</div></div></td>@endif</tr>
@empty<tr><td colspan="{{ ($fk ? 4 : 3) + (int) $canManage }}" class="table-empty">Tiada rujukan sepadan.</td></tr>@endforelse
</tbody></table></div><x-abm-compact-pager :paginator="$records"/>
</div>
@endsection
