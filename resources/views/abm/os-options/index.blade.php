@extends('abm.layout')
@section('title', 'Pilihan Rujukan OS'.$os->kod_objek)
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Rujukan</p><h1 id="os-option-heading">Pilihan Rujukan OS{{ $os->kod_objek }}</h1>
        <p class="intro">{{ $os->label() }}</p>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button return-action" href="{{ route('references',['section'=>'os']) }}" title="Kembali ke OS"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke OS</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($canManage)<p class="notice">Nama paparan dan pilihan untuk penggunaan baharu boleh diurus. Rekod asal, kadar dan pengiraan tidak dipinda melalui halaman ini.</p>@endif
<form class="search-form review-filter-toolbar os-rate-filters" method="get" action="{{ route('os-options.index',$os) }}" data-live-filter="os-option-list-results">
<label for="group">Jenis Rujukan<select name="kumpulan" id="group" data-live-filter-context data-live-filter-context-query>@foreach($groups as $type)<option value="{{ $type }}" @selected($group===$type)>{{ app(\App\Services\RujukanPilihanOs::class)->groupInfo($type)[0] }}</option>@endforeach</select></label>
<label for="option-q">Carian<x-abm-reference-search id="option-q" :value="$query['q'] ?? ''" placeholder="Cari nama rujukan"/></label>
<label for="option-status">Status<select id="option-status" name="status"><option value="">Semua</option><option value="aktif" @selected(($query['status'] ?? '')==='aktif')>Aktif</option><option value="nyahaktif" @selected(($query['status'] ?? '')==='nyahaktif')>Tidak Aktif</option></select></label>
<button class="button" type="submit" data-live-filter-submit title="Tapis"><x-abm-action-label icon="filter" :compact="true">Tapis</x-abm-action-label></button><a class="button subtle filter-reset" href="{{ route('os-options.index',[$os,'kumpulan'=>$group]) }}" title="Set Semula"><x-abm-action-label icon="reset" :compact="true">Set Semula</x-abm-action-label></a>
</form>
<div id="os-option-list-results" data-live-filter-results>
<div class="bid-section-heading os-list-heading"><p class="small" data-live-filter-count>{{ number_format($records->total()) }} rekod rujukan</p>@if($canManage && app(\App\Services\RujukanPilihanOs::class)->groupInfo($group)[4])<a class="button primary" href="{{ route('os-options.create',[$os,$group]) }}" title="Tambah Rujukan"><x-abm-action-label icon="plus" :compact="true">Tambah Rujukan</x-abm-action-label></a>@endif</div>
<div class="data-table reference-list-table os-rate-table" role="region" aria-labelledby="os-option-heading" tabindex="0"><table><thead><tr><th scope="col">Nama Rujukan</th>@if($canManage)<th scope="col">Sumber</th>@endif<th scope="col">Status</th>@if($canManage)<th scope="col" class="reference-action-heading">Tindakan</th>@endif</tr></thead><tbody>
@forelse($records as $row)
@php($key = app(\App\Services\RujukanPilihanOs::class)->key($row->kanonik))
@php($action = $row->nyahaktif_pada ? 'aktifkan-semula' : 'nyahaktifkan')
@php([$label,$icon] = \App\Services\KitarHayatRujukanOrganisasi::TINDAKAN[$action])
@php($menuId = 'option-actions-'.$key)
<tr><td data-label="Nama Rujukan">{{ $row->nama }}@if($row->kanonik!==$row->nama)<br><span class="small">{{ $row->kanonik }}</span>@endif</td>@if($canManage)<td data-label="Sumber">{{ $row->sumber_asal ? 'Rujukan asal' : $row->rujukan_kelulusan }}</td>@endif<td data-label="Status"><span @class(['status-pill','positive'=>$row->nyahaktif_pada===null])>{{ $row->nyahaktif_pada?'Tidak aktif':'Aktif' }}</span></td>
@if($canManage)<td class="reference-action-cell" data-label="Tindakan"><div class="reference-lifecycle-actions">
<x-abm-reference-row-action :href="route('os-options.edit',[$os,$group,$key])" :label="'Pinda '.$row->nama"/>
<span class="reference-action"><button class="button subtle icon-button" type="button" popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}" aria-label="Tindakan lain {{ $row->nama }}"><x-abm-icon name="ellipsis"/></button><span class="reference-action-tip" aria-hidden="true">Tindakan lain</span></span>
<div class="os-action-popover" id="{{ $menuId }}" popover role="group" aria-label="Tindakan lain {{ $row->nama }}"><a class="button subtle" autofocus href="{{ route('os-options.confirm',[$os,$group,$key,$action]) }}"><x-abm-icon :name="$icon"/>{{ $label }}</a>@if(!$row->sumber_asal && $row->digunakan_pada===null)<a class="button subtle danger" href="{{ route('os-options.confirm',[$os,$group,$key,'padam']) }}" title="Padam"><x-abm-action-label icon="trash" :compact="true">Padam</x-abm-action-label></a>@endif</div>
</div></td>@endif</tr>
@empty<tr><td colspan="{{ $canManage ? 4 : 2 }}" class="table-empty">Tiada rujukan sepadan.</td></tr>@endforelse
</tbody></table></div><x-abm-compact-pager :paginator="$records"/>
</div>
@endsection
