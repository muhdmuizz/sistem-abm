@extends('abm.layout')
@section('title','Jana Laporan')
@section('cycle-context',$cycle ? 'Kitaran ABM '.$cycle->tahun : 'Kitaran belum ditetapkan')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
<x-abm-page-header><x-slot:heading><p class="eyebrow">Ruang Kerja</p><h1>Jana Laporan</h1></x-slot:heading></x-abm-page-header>
@include('abm.report-tabs',['activeReport'=>'pdf'])
@if($errors->any())<div class="notice error export-width" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="home-panel export-width report-panel">
<form method="get" action="{{ route('reports.index') }}" data-report-context>
    <h2>Jenis Laporan</h2>
    <fieldset class="export-scope-options"><legend class="sr-only">Jenis Laporan</legend>
        <label><input type="radio" name="jenis" value="analisis" @checked($jenis==='analisis')> Analisis Bidaan</label>
        <label><input type="radio" name="jenis" value="rumusan" @checked($jenis==='rumusan')> Rumusan OS</label>
    </fieldset>
    @if($cycle)
        <div class="report-grid report-grid-two analysis-controls">
            <label for="report-cycle">Kitaran ABM<select id="report-cycle" name="kitaran_id">@foreach($cycles as $option)<option value="{{ $option->id }}" @selected($option->id===$cycle->id)>{{ $option->tahun }}</option>@endforeach</select></label>
            @if($jenis==='analisis')
            <label for="report-phase">Fasa/Pusingan<select id="report-phase" name="fasa_id"><option value="">Semua Fasa</option>@foreach($phases as $option)<option value="{{ $option->id }}" @selected($phase?->id===$option->id)>{{ $option->label() }}</option>@endforeach</select></label>
            @else
            <label for="report-perspective">Paparan Amaun<select id="report-perspective" name="paparan"><option value="semasa" @selected($perspective==='semasa')>Anggaran Semasa</option><option value="muktamad" @selected($perspective==='muktamad')>Jumlah Muktamad</option></select></label>
            @endif
        </div>
        @if($jenis==='analisis')
            <div class="report-grid report-grid-three analysis-controls">
                <label for="report-activity">Aktiviti Kewangan<select id="report-activity" name="aktiviti_kewangan_id"><option value="">Semua Aktiviti Kewangan</option>@foreach($activities as $option)<option value="{{ $option->id }}" @selected((int)($filters['aktiviti_kewangan_id']??0)===$option->id)>{{ $option->nama }}</option>@endforeach</select></label>
                <label for="report-ptj">PTJ<select id="report-ptj" name="ptj_id"><option value="">Semua PTJ</option>@foreach($ptjs as $option)<option value="{{ $option->id }}" @selected((int)($filters['ptj_id']??0)===$option->id)>{{ $option->nama }}</option>@endforeach</select></label>
                <label for="report-os">OS<select id="report-os" name="os"><option value="">Semua OS</option>@foreach($codes as $code)<option value="{{ $code }}" @selected(($filters['os']??null)===$code)>OS{{ $code }}</option>@endforeach</select></label>
            </div>
            <div class="report-grid report-grid-two analysis-controls">
                <label for="report-perspective">Paparan Amaun<select id="report-perspective" name="paparan"><option value="semasa" @selected($perspective==='semasa')>Anggaran Semasa</option><option value="muktamad" @selected($perspective==='muktamad')>Jumlah Muktamad</option></select></label>
                <label for="report-compare">Banding dengan<select id="report-compare" name="banding" data-comparison-preference="{{ route('comparison.preference') }}" @disabled(!$years)>@forelse($years as $year)<option value="{{ $year }}" @selected($compare===$year)>{{ $year }}</option>@empty<option value="">Tiada tahun disahkan</option>@endforelse</select></label>
            </div>
        @else
            <div class="analysis-controls"><label for="report-bid">Bidaan<select id="report-bid" name="bidaan_id"><option value="">Pilih Bidaan</option>@foreach($candidates as $entry)<option value="{{ $entry['bid']->id }}" @selected($candidate && $candidate['bid']->id===$entry['bid']->id)>{{ $entry['bid']->ptj->nama }} · {{ $entry['bid']->aktivitiKewangan->nama }}</option>@endforeach</select></label></div>
        @endif
    @endif
    <button type="submit" data-report-context-submit class="button"><x-abm-action-label icon="filter">Papar</x-abm-action-label></button>
</form>
@if(!$cycle)
    <p class="notice" role="status">Tiada Kitaran ABM tersedia.</p>
@else
<form method="post" action="{{ route('reports.pdf') }}" class="report-download" data-pdf-form>
    @csrf
    <input type="hidden" name="jenis" value="{{ $jenis }}">
    <input type="hidden" name="kitaran_id" value="{{ $cycle->id }}">
    <input type="hidden" name="paparan" value="{{ $perspective }}">
    @if($jenis==='analisis')
        @foreach(['fasa_id','aktiviti_kewangan_id','ptj_id','os'] as $key)
            @if(isset($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif
        @endforeach
        @if($compare!==null)<input type="hidden" name="banding" value="{{ $compare }}">@endif
        @if($pairs)
            <h2>Kandungan</h2>
            <fieldset class="export-scope-options"><legend class="sr-only">Kandungan</legend>
                <label><input type="radio" name="butiran" value="" checked> Rumusan</label>
                <label><input type="radio" name="butiran" value="semua"> Rumusan dengan Butiran</label>
            </fieldset>
        @else<p class="notice">Tiada skop PTJ lengkap untuk pilihan ini.</p>@endif
    @else
        @if($candidate)
            <input type="hidden" name="bidaan_id" value="{{ $candidate['bid']->id }}">
            @if($options)
            <fieldset class="export-selection"><legend>OS</legend>
                <details class="export-picker" data-report-picker>
                    <summary><span>Pilih OS</span><span class="export-count" data-report-count aria-live="polite">0 dipilih</span><x-abm-icon name="chevron"/></summary>
                    <div class="export-picker-content">
                        <div class="export-search-row"><label><span class="sr-only">Cari OS</span><input type="search" data-report-search placeholder="Cari OS"></label><button type="button" class="button subtle" data-report-clear><x-abm-action-label icon="reset">Kosongkan Pilihan</x-abm-action-label></button></div>
                        <div class="export-choice-list"><label><input type="checkbox" data-report-all> Pilih Semua</label></div><div class="export-choice-list">
                            @foreach($options as $key=>$option)<label><input type="checkbox" name="os_ids[]" value="{{ $key }}" @if($option['payroll']) data-report-payroll @endif><span>{{ $option['label'] }}</span></label>@endforeach
                        </div>
                    </div>
                </details>
            </fieldset>
            @if($candidate['draft'] && $candidate['payrollDetail'] && $candidate['role']===\App\Enums\Peranan::Superadmin && collect($options)->contains('payroll',true))
                <div data-report-reason><label for="report-reason">Alasan Akses Superadmin <span class="required">*</span></label><textarea id="report-reason" name="alasan" rows="2" maxlength="1000"></textarea></div>
            @endif
            @else<p class="notice">Tiada Rumusan OS tersedia dalam skop dan paparan ini.</p>@endif
        @endif
    @endif
    @if(($jenis==='analisis'&&$pairs)||($jenis==='rumusan'&&$candidate&&$options))
    <div class="form-actions"><button type="submit" class="button primary" data-pdf-submit><x-abm-action-label icon="pdf-file">Jana PDF</x-abm-action-label></button><p role="status" aria-live="polite" data-pdf-status></p></div>
    <p class="notice error" role="alert" data-pdf-error hidden></p>
    @endif
</form>
@endif
</section>
@endsection