@extends('abm.layout')
@section('title', 'Analisis Bidaan')
@section('cycle-context', $cycle ? 'Kitaran ABM '.$cycle->tahun : 'Kitaran belum ditetapkan')
@section('page-variant', 'index')
@section('page-spacing', 'stack')
@section('content')
@php($money = fn ($value) => \App\Services\AnalisisBidaan::money($value))
@php($negative = fn ($value) => $value !== null && $value->isNegative())
<form class="analysis-filters" method="get" action="{{ route('analysis.index') }}" data-analysis-filters>
    <x-abm-page-header class="analysis-header">
        <x-slot:heading>
            <p class="eyebrow">Ruang Kerja</p>
            <h1>Analisis Bidaan</h1>
        </x-slot:heading>
        @if($cycle)
            <div class="analysis-context analysis-controls" role="group" aria-label="Konteks Analisis Bidaan">
                <label for="analysis-cycle">Kitaran ABM<select id="analysis-cycle" name="kitaran_id">@foreach($cycles as $option)<option value="{{ $option->id }}" @selected($cycle->id===$option->id)>{{ $option->tahun }}</option>@endforeach</select></label>
                <label for="analysis-phase">Fasa/Pusingan<select id="analysis-phase" name="fasa_id"><option value="">Semua Fasa</option>@foreach($phases as $option)<option value="{{ $option->id }}" @selected($phase?->id===$option->id)>{{ $option->label() }}</option>@endforeach</select></label>
            </div>
        @endif
    </x-abm-page-header>
    @if(!$cycle)
        <p class="notice" role="status">Tiada Kitaran ABM tersedia.</p>
    @else
        <div class="analysis-cascade analysis-controls" role="group" aria-label="Penapis Analisis">
            <label for="analysis-activity">Aktiviti Kewangan<select id="analysis-activity" name="aktiviti_kewangan_id"><option value="">Semua Aktiviti Kewangan</option>@foreach($activities as $option)<option value="{{ $option->id }}" @selected((int)($filters['aktiviti_kewangan_id']??0)===$option->id)>{{ $option->nama }}</option>@endforeach</select></label>
            <label for="analysis-ptj">PTJ<select id="analysis-ptj" name="ptj_id"><option value="">Semua PTJ</option>@foreach($ptjs as $option)<option value="{{ $option->id }}" @selected((int)($filters['ptj_id']??0)===$option->id)>{{ $option->nama }}</option>@endforeach</select></label>
            <label for="analysis-os">OS<select id="analysis-os" name="os"><option value="">Semua OS</option>@foreach($codes as $code)<option value="{{ $code }}" @selected(($filters['os']??null)===$code)>OS{{ $code }}</option>@endforeach</select></label>
            <button class="button" type="submit" data-analysis-submit><x-abm-action-label icon="filter">Tapis</x-abm-action-label></button>
            <a class="button subtle" href="{{ route('analysis.index',['kitaran_id'=>$cycle->id]) }}" title="Set semula semua pilihan Analisis; Kitaran ABM dikekalkan" aria-label="Set semula semua pilihan Analisis; Kitaran ABM dikekalkan"><x-abm-action-label icon="reset">Set Semula</x-abm-action-label></a>
        </div>
        @if(!$pairs)
            <p class="notice" role="status">Tiada skop PTJ lengkap untuk pilihan ini.</p>
        @else
            <div class="analysis-cards" aria-label="Ringkasan Kewangan">
                <article class="home-panel" data-analysis-card="semasa"><h2>Anggaran Semasa</h2><strong @class(['analysis-negative'=>$negative($report['current'])])>{{ $report['current']===null?'—':'RM '.$money($report['current']) }}</strong></article>
                <article class="home-panel" data-analysis-card="muktamad"><h2>Jumlah Muktamad</h2><strong @class(['analysis-negative'=>$negative($report['final'])])>{{ $report['final']===null?'—':'RM '.$money($report['final']) }}</strong></article>
            </div>
            @if($report['incomplete'] || array_sum($report['unavailable']))
                <p class="notice analysis-warning" role="status">
                    @if($report['incomplete'])Sebahagian Anggaran belum lengkap. @endif
                    @if(array_sum($report['unavailable']))Sebahagian snapshot tidak dapat disahkan.@endif
                </p>
            @endif
            <section class="analysis-results" aria-labelledby="analysis-results">
                <div class="analysis-results-heading">
                    <h2 id="analysis-results">Perbandingan Mengikut Objek Sebagai</h2>
                    <div class="analysis-comparison analysis-controls" role="group" aria-label="Paparan perbandingan">
                        <label for="analysis-perspective">Amaun ABM<select id="analysis-perspective" name="paparan"><option value="semasa" @selected($perspective==='semasa')>Anggaran Semasa</option><option value="muktamad" @selected($perspective==='muktamad')>Jumlah Muktamad</option></select></label>
                        <label for="analysis-compare">Banding dengan<select id="analysis-compare" name="banding" @disabled(!$years)>@if(!$years)<option value="">Tiada tahun disahkan</option>@else @foreach($years as $year)<option value="{{ $year }}" @selected($compare===$year)>{{ $year }}</option>@endforeach @endif</select></label>
                    </div>
                </div>
                @if(!$years)<p class="notice" role="status">Tiada tahun perbelanjaan terdahulu yang disahkan.</p>@endif
                <div class="analysis-scroll-hint small" aria-hidden="true">Leret jadual untuk melihat semua lajur.</div>
                <div class="analysis-scroll" role="region" tabindex="0" aria-label="Jadual perbandingan Objek Sebagai (RM)">
                    <table class="analysis-table">
                        <thead><tr>
                            <th scope="col" class="analysis-object-heading">Objek Sebagai</th>
                            @foreach($years as $year)
                                <th scope="col" @class(['numeric','analysis-reference'=>$compare===$year]) @if($compare===$year) aria-label="Belanja {{ $year }} (Tahun Perbandingan)" @endif>
                                    Belanja {{ $year }}
                                    @if($compare===$year)<span class="analysis-reference-label">Perbandingan</span>@endif
                                </th>
                            @endforeach
                            <th scope="col" class="numeric analysis-abm-heading">{{ $perspective==='muktamad'?'Jumlah Muktamad':'Anggaran Semasa' }}</th>
                            <th scope="col" class="numeric">Beza (%)</th>
                        </tr></thead>
                        <tbody>
                            @forelse($report['rows'] as $row)
                                <tr data-analysis-os="{{ $row['code'] }}" @class(['analysis-row-expanded'=>$expanded===$row['code']])>
                                    <th scope="row" class="analysis-object">
                                        <div class="analysis-object-identity">
                                            <a class="button subtle analysis-expand" href="{{ route('analysis.index',$query+($expanded===$row['code']?[]:['butiran'=>$row['code']])) }}#analysis-results" aria-expanded="{{ $expanded===$row['code']?'true':'false' }}" @if($expanded===$row['code']) aria-controls="analysis-detail-{{ $row['code'] }}" @endif aria-label="{{ $expanded===$row['code']?'Tutup':'Lihat' }} butiran OS{{ $row['code'] }}"><x-abm-icon name="chevron"/> OS{{ $row['code'] }}</a>
                                            <span class="analysis-object-name">{{ \App\Services\AnalisisBidaan::objectLabel($row['code']) }}</span>
                                        </div>
                                    </th>
                                    @foreach($years as $year)
                                        <td @class(['numeric','analysis-reference'=>$compare===$year,'analysis-negative'=>$negative($row['history'][$year])])>{{ $money($row['history'][$year]) }}</td>
                                    @endforeach
                                    <td @class(['numeric','analysis-abm-value','analysis-negative'=>$negative($row['selected'])])>{{ $money($row['selected']) }}@if($perspective==='semasa'&&$row['partial']) <span class="analysis-partial" aria-label="Anggaran belum lengkap">*</span>@endif</td>
                                    <td @class(['numeric','analysis-percent','analysis-negative'=>$negative($row['percent'])])>{{ \App\Services\AnalisisBidaan::percentage($row['percent']) }}</td>
                                </tr>
                                @if($expanded===$row['code'])
                                    <tr class="analysis-detail"><td colspan="{{ count($years)+3 }}">
                                        <section class="analysis-detail-panel" id="analysis-detail-{{ $row['code'] }}" aria-labelledby="analysis-detail-title-{{ $row['code'] }}">
                                            <h3 id="analysis-detail-title-{{ $row['code'] }}">Butiran Perbelanjaan OS{{ $row['code'] }}@if($compare !== null) <span class="analysis-detail-year">· Belanja {{ $compare }}</span>@endif</h3>
                                            @forelse(($row['details'][$compare]??[]) as $description=>$amount)
                                                <div class="analysis-detail-line"><span>{{ $description }}</span><span @class(['numeric','analysis-negative'=>$negative($amount)])>{{ $money($amount) }}</span></div>
                                            @empty
                                                <p class="analysis-detail-empty">Tiada butiran sah.</p>
                                            @endforelse
                                        </section>
                                    </td></tr>
                                @endif
                            @empty <tr><td class="analysis-empty" colspan="{{ count($years)+3 }}">Tiada OS dalam skop ini.</td></tr> @endforelse
                        </tbody>
                        @if($report['rows'])
                            <tfoot>
                                <tr class="analysis-total" data-analysis-total>
                                    <th scope="row" class="analysis-object">Jumlah Keseluruhan</th>
                                    @foreach($years as $year)
                                        <td @class(['numeric','analysis-reference'=>$compare===$year,'analysis-negative'=>$negative($report['total']['history'][$year])]) data-analysis-total-year="{{ $year }}">{{ $money($report['total']['history'][$year]) }}</td>
                                    @endforeach
                                    <td @class(['numeric','analysis-abm-value','analysis-negative'=>$negative($report['total']['selected'])]) data-analysis-total-abm>{{ $money($report['total']['selected']) }}@if($perspective==='semasa'&&$report['incomplete']) <span class="analysis-partial" aria-label="Anggaran belum lengkap">*</span>@endif</td>
                                    <td @class(['numeric','analysis-percent','analysis-negative'=>$negative($report['total']['percent'])]) data-analysis-total-percent>{{ \App\Services\AnalisisBidaan::percentage($report['total']['percent']) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
                <p class="analysis-legend small">— Tiada nilai atau beza tidak dapat dikira jika belanja asas sifar atau tiada.@if($perspective==='semasa'&&$report['incomplete']) <span>* Anggaran belum lengkap.</span>@endif</p>
            </section>
        @endif
    @endif
</form>
@endsection
