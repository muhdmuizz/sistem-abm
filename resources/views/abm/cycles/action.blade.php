@extends('abm.layout')
@php($labels=['buka'=>'Buka','tutup'=>'Tutup','buka-semula'=>'Buka Semula','lanjutkan'=>'Lanjutkan'])
@section('title', $labels[$action].' Fasa')
@section('cycle-context', 'Kitaran ABM '.$cycle->tahun)
@section('page-variant', 'form')
@section('content')
@php($context=$cycle->id.'/'.$phase->id.'/'.$action)
@php($useOld=old('action_context')===$context)
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Kitaran {{ $cycle->tahun }}</p><h1>{{ $labels[$action] }} {{ $phase->label() }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('cycles.index',['tahun'=>$cycle->tahun]) }}" title="Kembali"><x-abm-action-label icon="arrow-left" :compact="true">Kembali</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
<section class="form-section"><h2>Maklumat Fasa</h2><div class="phase-facts phase-action-facts"><div><span class="small">Status Semasa</span><p>{{ $phase->dibuka ? 'Dibuka' : 'Ditutup' }}</p></div><div><span class="small">Tempoh</span><p class="phase-date-range">{{ $phase->tarikh_mula->format('d/m/Y') }} — {{ $phase->tarikh_tamat->format('d/m/Y') }}</p></div><div><span class="small">Skop Pembukaan</span>@include('abm.cycles.scope-summary')</div></div><p class="notice">Tindakan terpakai pada skop Fasa ini. Status Bidaan tidak berubah secara automatik.</p>
@if(!empty($catchUp['steps']))
<section class="form-section" aria-labelledby="catchup-heading"><h2 id="catchup-heading">Semak Impak Penyelarasan Rujukan Global</h2>
<div class="data-table proposal-list" role="region" aria-label="Ringkasan penyelarasan kadar" tabindex="0"><table>
<thead><tr><th scope="col">Rujukan</th><th scope="col" class="numeric">Butiran</th><th scope="col" class="numeric">Sebelum (RM)</th><th scope="col" class="numeric">Selepas (RM)</th><th scope="col" class="numeric">Beza (RM)</th></tr></thead><tbody>
@foreach($catchUp['steps'] as $step)<tr><th scope="row" data-label="Rujukan">{{ $step['label'] }}</th><td class="numeric" data-label="Butiran">{{ $step['count'] }}</td><td class="numeric" data-label="Sebelum (RM)"><x-abm-money :amount="$step['old']"/></td><td class="numeric" data-label="Selepas (RM)"><x-abm-money :amount="$step['new']"/></td><td class="numeric" data-label="Beza (RM)"><x-abm-money :amount="$step['delta']"/></td></tr>@endforeach
</tbody><tfoot><tr><th scope="row" colspan="4">Jumlah Beza</th><td class="numeric" data-label="Beza (RM)"><x-abm-money :amount="$catchUp['totals']['delta']"/></td></tr></tfoot></table></div></section>
@endif
<form method="post" action="{{ route('phases.execute',[$cycle->id,$phase->id,$action]) }}" data-track-unsaved data-confirm="{{ $labels[$action] }} {{ $phase->label() }} bagi Kitaran {{ $cycle->tahun }}?">@csrf
@if(!empty($catchUp['fingerprint']))<input type="hidden" name="rujukan_fingerprint" value="{{ $catchUp['fingerprint'] }}">@endif
<input type="hidden" name="action_context" value="{{ $context }}"><input type="hidden" name="semakan" value="{{ $useOld && is_scalar(old('semakan')) ? old('semakan') : $phase->semakan }}">
@if($action==='lanjutkan')<div class="action-field"><label for="extend-end">Tarikh Tamat Baharu <span class="required">*</span></label><input id="extend-end" name="tarikh_tamat" type="date" min="{{ $phase->tarikh_tamat->addDay()->toDateString() }}" value="{{ $useOld && is_scalar(old('tarikh_tamat')) ? old('tarikh_tamat') : '' }}" required></div>@endif
<div class="action-field"><label for="action-reason">Alasan tindakan <span class="required">*</span></label><textarea id="action-reason" name="reason" rows="3" maxlength="1000" required>{{ $useOld && is_scalar(old('reason')) ? old('reason') : '' }}</textarea></div>
<div class="form-actions"><button class="button {{ $action==='tutup' ? 'caution' : ($action==='lanjutkan' ? 'primary' : 'positive-action') }}" type="submit"><x-abm-icon :name="$action==='lanjutkan' ? 'calendar' : ($action==='tutup' ? 'lock' : 'unlock')"/>{{ $labels[$action] }} Fasa</button><a class="button return-action cancel-action" href="{{ route('cycles.index',['tahun'=>$cycle->tahun]) }}" title="Batal"><x-abm-action-label icon="x" :compact="true">Batal</x-abm-action-label></a></div>
</form></section>
@endsection
