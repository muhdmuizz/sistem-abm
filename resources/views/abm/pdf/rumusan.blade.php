@extends('abm.pdf.layout')
@section('report-title','Rumusan OS')
@section('report-context')
<div>Kitaran ABM {{ $cycle->tahun }} | Paparan Amaun: {{ $perspective==='muktamad'?'Jumlah Muktamad':'Anggaran Semasa' }}</div>
<table class="report-scope"><tr><td class="report-scope-field"><strong>Aktiviti Kewangan:</strong> {{ $bid->aktivitiKewangan->nama }}</td><td class="report-scope-field"><strong>PTJ:</strong> {{ $bid->ptj->nama }}</td></tr></table>
@if($place)<div class="report-scope-field"><strong>Tempat Bertugas:</strong> {{ $place }}</div>@endif
@endsection
@section('report-body')
@php
    $money=fn($v)=>$v===null?'—':\App\Services\AnalisisBidaan::money(\Brick\Math\BigDecimal::of((string)$v));
    $negative=fn($v)=>$v!==null&&\Brick\Math\BigDecimal::of((string)$v)->isNegative()?' negative':'';
@endphp
@foreach($sections as $section)
    @php
        $s=$section['summary'];
        $rowCount=$section['kind']==='payroll'?count($s):($section['kind']==='overtime'?1:count($s['rows']??[]));
        $keep=$rowCount<=8;
    @endphp
    <div class="{{ $keep?'summary-keep':'summary-flow' }}">
    @if($keep)<h2>{{ $section['title'] }}</h2>@endif
    @if(($s['incomplete']??0)>0)<p class="notice">{{ $s['incomplete'] }} butiran belum lengkap tidak dimasukkan dalam jumlah.</p>@endif
    @if($section['kind']==='payroll')
        @php
            $codes=$section['codes'];
            $sums=array_fill_keys($codes,null);$counts=[null,null,null];$grand=null;
        @endphp
        <table class="financial-grid"><thead>@if(!$keep)<tr><th class="section-title" colspan="{{ count($codes)+5 }}">{{ $section['title'] }}</th></tr>@endif <tr><th style="width:24%">Tempat Bertugas</th><th class="numeric">Bil. Perjawatan</th><th class="numeric">Bil. Pengisian</th><th class="numeric">Bil. Kekosongan</th>@foreach($codes as $code)<th class="numeric">OS{{ $code }} (RM)</th>@endforeach<th class="numeric">Jumlah (RM)</th></tr></thead>
        <tbody>@forelse($s as $row)
            @php $sub=null; $rowComplete=$codes!==[]; @endphp
            <tr><th>{{ $row['place'] }}</th>
                @foreach($row['counts'] as $i=>$count)<td class="numeric">{{ $count===null?'—':number_format($count) }}</td>@php $counts[$i]=$count===null?$counts[$i]:($counts[$i]??0)+$count; @endphp@endforeach
                @foreach($codes as $code)
                    @php
                        $value=$row['amounts']['os'.$code]??null;
                        if($value!==null){$sub=($sub??\Brick\Math\BigDecimal::zero())->plus($value);$sums[$code]=($sums[$code]??\Brick\Math\BigDecimal::zero())->plus($value);}else $rowComplete=false;
                    @endphp
                    <td class="numeric{{ $negative($value) }}">{{ $money($value) }}</td>
                @endforeach
                <td class="numeric{{ $negative($sub) }}">{{ $money($rowComplete?$sub:null) }}</td>
            </tr>
        @empty<tr><td colspan="{{ count($codes)+5 }}">Tiada hasil sah.</td></tr>@endforelse
        @if($s)
            <tr class="total"><th>Jumlah</th>@foreach($counts as $count)<td class="numeric">{{ $count===null?'—':number_format($count) }}</td>@endforeach
            @foreach($codes as $code)<td class="numeric{{ $negative($sums[$code]) }}">{{ $money($sums[$code]) }}</td>@php $grand=$sums[$code]===null?$grand:($grand??\Brick\Math\BigDecimal::zero())->plus($sums[$code]); @endphp@endforeach
            <td class="numeric{{ $negative($grand) }}">{{ $money(in_array(null,$sums,true)?null:$grand) }}</td></tr>
        @endif</tbody></table>
    @elseif($section['kind']==='overtime')
        @if($s['officers']===0)<p>Tiada butiran lengkap untuk dirumuskan.</p>
        @else<table class="financial-grid"><thead><tr><th>Objek Sebagai</th><th class="numeric">Bil. Pegawai</th><th class="numeric">Bil. Jam</th><th class="numeric">Jumlah Anggaran (RM)</th></tr></thead>
        <tbody><tr class="total"><th>Bayaran Lebih Masa</th><td class="numeric">{{ $s['officers']===null?'—':number_format($s['officers']) }}</td><td class="numeric">{{ $s['hours']??'—' }}</td><td class="numeric{{ $negative($s['total']) }}">{{ $money($s['total']) }}</td></tr></tbody></table>@endif
    @elseif($section['kind']==='mystep')
        @if(!$s['rows'])<p>Tiada butiran lengkap untuk dirumuskan.</p>
        @else<table class="financial-grid"><thead>@if(!$keep)<tr><th class="section-title" colspan="4">{{ $section['title'] }}</th></tr>@endif <tr><th style="width:32%">Kategori MySTEP</th><th>Taraf Akademik</th><th class="numeric">Orang-Bulan</th><th class="numeric">Subtotal (RM)</th></tr></thead>
        <tbody>@foreach($s['rows'] as $row)<tr><td>{{ $row['category'] }}</td><th>{{ $row['qualification'] }}</th><td class="numeric">{{ $row['person_months'] }}</td><td class="numeric{{ $negative($row['amount']) }}">{{ $money($row['amount']) }}</td></tr>@endforeach
        <tr class="total"><th colspan="2">Jumlah Anggaran (RM)</th><td class="numeric">{{ $s['person_months'] }}</td><td class="numeric{{ $negative($s['total']) }}">{{ $money($s['total']) }}</td></tr></tbody></table>@endif
    @elseif($section['kind']==='uniform')
        @if(!$s['rows'])<p>{{ $s['issue']??'Tiada hasil sah.' }}</p>
        @else<table class="financial-grid"><thead>@if(!$keep)<tr><th class="section-title" colspan="6">{{ $section['title'] }}</th></tr>@endif <tr><th>Jawatan</th><th>Jenis Bekalan</th><th class="numeric">Bil. Perjawatan</th><th class="numeric">Bil. Pasang</th><th class="numeric">Kadar</th><th class="numeric">Anggaran Setahun</th></tr></thead>
        <tbody>@foreach($s['rows'] as $row)<tr><th>{{ mb_convert_case($row['jawatan'],MB_CASE_TITLE,'UTF-8') }}</th><td>{{ $row['kategori1'] }}</td><td class="numeric">{{ $row['bil_unit'] }}</td><td class="numeric">{{ $row['kekerapan'] }}</td><td class="numeric">{{ $money($row['kadar']) }}</td><td class="numeric{{ $negative($row['amaun']) }}">{{ $money($row['amaun']) }}</td></tr>@endforeach<tr class="total"><th colspan="5">Jumlah</th><td class="numeric{{ $negative($s['total']) }}">{{ $money($s['total']) }}</td></tr></tbody></table>@endif
    @else
        @php $components=($s['count_label']??null)==='Bil. Komponen'; @endphp
        @if(!$s['rows'])<p>Tiada butiran lengkap untuk dirumuskan.</p>
        @else<table class="summary-grouped"><colgroup><col style="width:{{ $s['second_label']?($components?45:50):($components?65:75) }}%">@if($s['second_label'])<col style="width:{{ $components?25:30 }}%">@endif @if($components)<col style="width:12%">@endif<col></colgroup><thead>
            @if(!$keep)<tr><th class="section-title" colspan="{{ 2+($s['second_label']?1:0)+($components?1:0) }}">{{ $section['title'] }}</th></tr>@endif
            <tr><th style="width:{{ $s['second_label']?($components?45:50):($components?65:75) }}%">{{ $s['first_label'] }}</th>
            @if($s['second_label'])<th style="width:{{ $components?25:30 }}%">{{ $s['second_label'] }}</th>@endif
            @if($components)<th class="numeric" style="width:12%">Bil. Komponen</th>@endif<th class="numeric">Subtotal (RM)</th></tr></thead>
        <tbody>@foreach($s['rows'] as $row)<tr><th>{{ $row['first'] }}</th>@if($s['second_label'])<td>{{ $row['second'] }}</td>@endif @if($components)<td class="numeric">{{ number_format($row['count']) }}</td>@endif<td class="numeric{{ $negative($row['amount']) }}">{{ $money($row['amount']) }}</td></tr>@endforeach
        <tr class="total"><th colspan="{{ $s['second_label']?2:1 }}">Jumlah Anggaran (RM)</th>@if($components)<td class="numeric">{{ number_format($s['complete']) }}</td>@endif<td class="numeric{{ $negative($s['total']) }}">{{ $money($s['total']) }}</td></tr></tbody></table>@endif
    @endif
    </div>
@endforeach
@endsection