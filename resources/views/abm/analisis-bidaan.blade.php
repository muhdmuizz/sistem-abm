@extends('abm.layout')
@section('title', 'Analisis Bidaan')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
@php($money = fn ($value) => \App\Services\AnalisisBidaan::money($value))
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Ruang Kerja</p>
        <h1>Analisis Bidaan</h1>
        <p class="intro">Bandingkan anggaran dengan perbelanjaan sebenar terdahulu mengikut skop akses anda.</p>
    </x-slot:heading>
</x-abm-page-header>
@if(!$cycle)
    <p class="notice">Tiada Kitaran ABM tersedia.</p>
@else
<form class="analysis-filters" method="get" action="{{ route('analysis.index') }}" data-analysis-filters>
    <div class="analysis-controls" aria-label="Konteks Kitaran ABM">
        <label for="analysis-cycle">Kitaran ABM<select id="analysis-cycle" name="kitaran_id">@foreach($cycles as $option)<option value="{{ $option->id }}" @selected($cycle->id===$option->id)>{{ $option->tahun }}</option>@endforeach</select></label>
        <label for="analysis-phase">Fasa/Pusingan<select id="analysis-phase" name="fasa_id"><option value="">Semua Fasa</option>@foreach($phases as $option)<option value="{{ $option->id }}" @selected($phase?->id===$option->id)>{{ $option->label() }}</option>@endforeach</select></label>
    </div>
    <div class="analysis-controls" aria-label="Penapis Analisis">
        <label for="analysis-activity">Aktiviti Kewangan<select id="analysis-activity" name="aktiviti_kewangan_id"><option value="">Semua</option>@foreach($activities as $option)<option value="{{ $option->id }}" @selected((int)($filters['aktiviti_kewangan_id']??0)===$option->id)>{{ $option->nama }}</option>@endforeach</select></label>
        <label for="analysis-ptj">PTJ<select id="analysis-ptj" name="ptj_id"><option value="">Semua</option>@foreach($ptjs as $option)<option value="{{ $option->id }}" @selected((int)($filters['ptj_id']??0)===$option->id)>{{ $option->nama }}</option>@endforeach</select></label>
        <label for="analysis-os">OS<select id="analysis-os" name="os"><option value="">Semua</option>@foreach($codes as $code)<option value="{{ $code }}" @selected(($filters['os']??null)===$code)>OS{{ $code }}</option>@endforeach</select></label>
        <a class="button subtle" href="{{ route('analysis.index',['kitaran_id'=>$cycle->id]) }}"><x-abm-action-label icon="reset">Set Semula</x-abm-action-label></a>
    </div>
    <div class="analysis-controls" aria-label="Paparan perbandingan">
        <label for="analysis-perspective">Paparan Amaun<select id="analysis-perspective" name="paparan"><option value="semasa" @selected($perspective==='semasa')>Anggaran Semasa</option><option value="muktamad" @selected($perspective==='muktamad')>Jumlah Muktamad</option></select></label>
        <label for="analysis-compare">Tahun Perbandingan<select id="analysis-compare" name="banding" @disabled(!$years)>@if(!$years)<option value="">Tiada tahun disahkan</option>@else @foreach($years as $year)<option value="{{ $year }}" @selected($compare===$year)>{{ $year }}</option>@endforeach @endif</select></label>
        <button class="button" type="submit" data-analysis-submit><x-abm-action-label icon="filter">Tapis</x-abm-action-label></button>
    </div>
</form>
@if(!$pairs)
    <p class="notice">Tiada skop PTJ lengkap untuk pilihan ini. Penugasan Tempat Bertugas sahaja tidak membenarkan perbandingan keseluruhan PTJ.</p>
@else
<div class="analysis-cards" aria-label="Ringkasan Kewangan">
    <article class="home-panel" data-analysis-card="semasa"><h2>Jumlah Anggaran Semasa</h2><strong>{{ $report['current']===null?'—':'RM '.$money($report['current']) }}</strong></article>
    <article class="home-panel" data-analysis-card="muktamad"><h2>Jumlah Muktamad</h2><strong>{{ $report['final']===null?'—':'RM '.$money($report['final']) }}</strong></article>
</div>
@if($report['incomplete'] || array_sum($report['unavailable']))
    <p class="notice" role="status">Sebahagian hasil Anggaran belum lengkap atau snapshot tidak dapat disahkan. Hanya hasil yang sah diambil kira; jumlah snapshot yang tidak dapat disahkan tidak dipaparkan.</p>
@endif
<section aria-labelledby="analysis-results">
    <div class="abm-section-heading"><h2 id="analysis-results">Perbandingan Mengikut OS</h2></div>
    @if(!$years)<p class="notice">Tiada tahun perbelanjaan terdahulu yang lengkap dan disahkan bagi Kitaran ini.</p>@endif
    <p class="small analysis-note">Amaun dalam RM. Tanda — bermaksud tiada nilai sah atau liputan tidak sepadan. Nilai kosong bukan sifar. Fasa menentukan skop PTJ dan Aktiviti Kewangan, bukan rekonstruksi draf lampau. Anggaran Semasa mengikut capaian anda; pengguna semakan sahaja melihat versi penghantaran yang dibenarkan.</p>
    <div class="analysis-scroll" role="region" tabindex="0" aria-label="Jadual perbandingan OS">
        <table class="analysis-table">
            <thead><tr><th scope="col">OS</th>@foreach($years as $year)<th scope="col" class="numeric" @if($compare===$year) aria-label="{{ $year }} (Tahun Perbandingan)" @endif>{{ $year }}</th>@endforeach<th scope="col" class="numeric">{{ $perspective==='muktamad'?'Jumlah Muktamad':'Anggaran Semasa' }}</th><th scope="col" class="numeric">Perbezaan (%)</th></tr></thead>
            <tbody>
                @forelse($report['rows'] as $row)
                    <tr data-analysis-os="{{ $row['code'] }}"><th scope="row"><a class="button subtle analysis-expand" href="{{ route('analysis.index',$query+($expanded===$row['code']?[]:['butiran'=>$row['code']])) }}#analysis-results" aria-expanded="{{ $expanded===$row['code']?'true':'false' }}" aria-label="{{ $expanded===$row['code']?'Tutup':'Lihat' }} butiran OS{{ $row['code'] }}"><x-abm-icon name="chevron"/> OS{{ $row['code'] }}</a></th>
                        @foreach($years as $year)<td class="numeric">{{ $money($row['history'][$year]) }}</td>@endforeach
                        <td class="numeric">{{ $money($row['selected']) }} @if($perspective==='semasa'&&$row['partial'])<span class="small" title="Sebahagian butiran belum lengkap">*</span>@endif</td>
                        <td class="numeric">{{ $row['percent']===null?'—':$money($row['percent']).'%' }}</td></tr>
                    @if($expanded===$row['code'])
                        <tr class="analysis-detail"><td colspan="{{ count($years)+3 }}"><h3>Butiran Perbelanjaan OS{{ $row['code'] }}</h3>
                            <p class="small">Sumber perbelanjaan terdahulu dan Butiran Anggaran dipaparkan secara berasingan; perihal sumber tidak dipadankan secara satu-ke-satu.</p>
                            <div class="analysis-detail-grid">
                            @foreach(array_merge($years,[$perspective]) as $kind)
                                <section><h4>{{ $kind==='semasa'?'Anggaran Semasa':($kind==='muktamad'?'Jumlah Muktamad':$kind) }}</h4>
                                    @forelse(($row['details'][$kind]??[]) as $description=>$amount)
                                        <div class="analysis-detail-line"><span>{{ $description }}</span><span class="numeric">{{ $money($amount) }}</span></div>
                                    @empty <p class="small">Tiada butiran sah.</p> @endforelse
                                </section>
                            @endforeach
                            </div>
                        </td></tr>
                    @endif
                @empty <tr><td colspan="{{ count($years)+3 }}">Tiada OS dalam skop ini.</td></tr> @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif
@endif
@endsection