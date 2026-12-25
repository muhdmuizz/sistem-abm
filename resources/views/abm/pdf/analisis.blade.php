@extends('abm.pdf.layout')
@section('report-title','Analisis Bidaan')
@section('report-context')
<div>Kitaran ABM {{ $cycle->tahun }} | {{ $phase?->label() ?? 'Semua Fasa' }} | {{ isset($filters['os']) ? 'OS'.$filters['os'] : 'Semua OS' }}</div>
<table class="report-scope"><tr><td class="report-scope-field"><strong>Aktiviti Kewangan:</strong> {{ isset($filters['aktiviti_kewangan_id']) ? $activities->firstWhere('id',(int)$filters['aktiviti_kewangan_id'])?->nama : 'Semua Aktiviti Kewangan' }}</td><td class="report-scope-field"><strong>PTJ:</strong> {{ isset($filters['ptj_id']) ? $ptjs->firstWhere('id',(int)$filters['ptj_id'])?->nama : 'Semua PTJ' }}</td></tr></table>
<div>Paparan Amaun: {{ $perspective==='muktamad'?'Jumlah Muktamad':'Anggaran Semasa' }} · Tahun Perbandingan: {{ $compare??'—' }}</div>
@endsection
@section('report-body')
@php
    $money=fn($v)=>\App\Services\AnalisisBidaan::money($v);
    $difference=fn($v)=>\App\Services\AnalisisBidaan::differenceMoney($v);
    $pct=fn($v)=>\App\Services\AnalisisBidaan::percentage($v);
    $neg=fn($v)=>$v!==null&&$v->isNegative()?' negative':'';
    $columns=count($years)+4;
@endphp
<table class="cards"><tr><td style="width:49%"><div class="card">Anggaran Semasa<b>{{ $report['current']===null?'—':'RM '.$money($report['current']) }}</b></div></td><td style="width:2%"></td><td style="width:49%"><div class="card final">Jumlah Muktamad<b>{{ $report['final']===null?'—':'RM '.$money($report['final']) }}</b></div></td></tr></table>
<h2>Perbandingan Mengikut Objek Sebagai</h2>
@if($report['incomplete']||array_sum($report['unavailable']))<p class="notice">@if($report['incomplete'])Sebahagian Anggaran belum lengkap. @endif @if(array_sum($report['unavailable']))Sebahagian snapshot tidak dapat disahkan.@endif</p>@endif
@if($report['rows'])
<table class="financial-grid{{ empty($expanded)?' summary-only':'' }}">
    <thead><tr><th style="width:23%">Objek Sebagai</th>
        @foreach($years as $year)<th class="numeric {{ $year===$compare?'reference':'' }}">{{ 'Belanja '.$year }}@if($year===$compare)<br>Perbandingan @endif</th>@endforeach
        <th class="numeric">{{ $perspective==='muktamad'?'Jumlah Muktamad':'Anggaran Semasa' }}</th><th class="numeric">Beza (RM)</th><th class="numeric">Beza (%)</th>
    </tr></thead>
    <tbody>
    @foreach($report['rows'] as $row)
        <tr class="{{ in_array($row['code'],$expanded,true)?'os-open':'' }}"><th>OS{{ $row['code'] }} · {{ \App\Services\AnalisisBidaan::objectLabel($row['code']) }}</th>
            @foreach($years as $year)<td class="numeric {{ $year===$compare?'reference':'' }}{{ $neg($row['history'][$year]) }}">{{ $money($row['history'][$year]) }}</td>@endforeach
            <td class="numeric{{ $neg($row['selected']) }}">{{ $money($row['selected']) }}@if($perspective==='semasa'&&$row['partial']) *@endif</td>
            <td class="numeric{{ $neg($row['difference']) }}">{{ $difference($row['difference']) }}</td>
            <td class="numeric{{ $neg($row['percent']) }}">{{ $pct($row['percent']) }}</td>
        </tr>
        @if(in_array($row['code'],$expanded,true))
            <tr class="detail-heading"><th colspan="{{ $columns }}">Butiran Perbelanjaan OS{{ $row['code'] }}</th></tr>
            @forelse($row['detailRows'] as $detail)
                <tr class="detail"><th>{{ $detail['label'] }}</th>@foreach($years as $year)<td class="numeric {{ $year===$compare?'reference':'' }}{{ $neg($detail['history'][$year]) }}">{{ $money($detail['history'][$year]) }}</td>@endforeach
                    <td class="numeric{{ $neg($detail['selected']) }}">{{ $money($detail['selected']) }}</td>
                    <td class="numeric{{ $neg($detail['difference']) }}">{{ $difference($detail['difference']) }}</td>
                    <td class="numeric{{ $neg($detail['percent']) }}">{{ $pct($detail['percent']) }}</td></tr>
            @empty<tr><td colspan="{{ $columns }}">Tiada butiran sah.</td></tr>@endforelse
        @endif
    @endforeach
    <tr class="total"><th>Jumlah Keseluruhan</th>
        @foreach($years as $year)<td class="numeric {{ $year===$compare?'reference':'' }}{{ $neg($report['total']['history'][$year]) }}">{{ $money($report['total']['history'][$year]) }}</td>@endforeach
        <td class="numeric{{ $neg($report['total']['selected']) }}">{{ $money($report['total']['selected']) }}@if($perspective==='semasa'&&$report['incomplete']) *@endif</td>
        <td class="numeric{{ $neg($report['total']['difference']) }}">{{ $difference($report['total']['difference']) }}</td>
        <td class="numeric{{ $neg($report['total']['percent']) }}">{{ $pct($report['total']['percent']) }}</td>
    </tr>
    </tbody>
</table>
@else<p>Tiada OS dalam skop ini.</p>@endif
<div class="legend">— Tiada nilai atau tidak berkenaan. Beza (%) tidak dapat dikira jika belanja asas sifar atau tiada.<br>* Anggaran belum lengkap.</div>
@endsection