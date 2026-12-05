@extends('abm.layout')
@section('title', 'Bidaan — '.$bid->aktivitiKewangan->nama)
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
<div class="page-heading"><div><p class="eyebrow">Bida Peruntukan</p><h1>{{ $bid->aktivitiKewangan->nama }}</h1></div><a class="button" href="{{ route('bids.index',['kitaran_id'=>$bid->kitaran_id,'ptj_id'=>$bid->ptj_id]) }}">Kembali ke Bidaan</a></div>
@include('abm.bids.feedback')
@if($isReviewPreparer && in_array($bid->status->value, ['dalam_semakan', 'dikembalikan', 'muktamad'], true))
    <section class="bid-readiness" aria-label="Semakan Bidaan">
        @if($bid->status->value === 'dikembalikan')
            @php
                $return = $reviewHistory->firstWhere('tindakan', 'pulang');
            @endphp
            @if($return)<p role="status"><strong>Bidaan dikembalikan untuk pembetulan.</strong> {{ $return->alasan }}</p>@endif
        @endif
        <a href="{{ route('reviews.threads', $bid->id) }}">Lihat Semakan Bidaan</a>
    </section>
@endif
<dl class="bid-context-facts"><div><dt>Kitaran ABM</dt><dd>{{ $bid->kitaran->tahun }}</dd></div><div><dt>PTJ</dt><dd>{{ $bid->ptj->nama }}</dd></div><div><dt>Status Bidaan</dt><dd>{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</dd></div><div><dt>Tempoh penyediaan</dt><dd>{{ $open ? 'Fasa dibuka dalam tempoh' : 'Tiada Fasa dibuka dalam tempoh' }}</dd></div></dl>
@if($submissionReadiness !== null)
    @php
        $readinessRows = collect($submissionReadiness['rows'])->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE);
        $blockedRows = $readinessRows->whereNotNull('issue');
        $readyRows = $readinessRows->whereNull('issue');
    @endphp
    <section class="bid-readiness" aria-labelledby="submission-readiness-heading">
        <header class="bid-readiness-heading">
            <div>
                <h2 id="submission-readiness-heading">Kesediaan Penghantaran</h2>
                @if($readinessRows->isEmpty())
                    <p class="small">Aktifkan dan lengkapkan sekurang-kurangnya satu OS.</p>
                @else
                    <p class="small">{{ $readyRows->count() }} daripada {{ $readinessRows->count() }} OS aktif lengkap</p>
                @endif
            </div>
            @if($readinessRows->isNotEmpty())
                <span @class(['status-pill', 'positive' => $submissionReadiness['ready']])>
                    {{ $submissionReadiness['ready'] ? 'Lengkap' : $blockedRows->count().' belum lengkap' }}
                </span>
            @endif
        </header>
        @foreach([['Semak OS belum lengkap', $blockedRows], ['Lihat OS lengkap', $readyRows]] as [$label, $rows])
            @if($rows->isNotEmpty())
                <details class="bid-readiness-details">
                    <summary>{{ $label }} ({{ $rows->count() }})</summary>
                    <ul class="bid-readiness-list">
                        @foreach($rows as $row)
                            <li>
                                <strong>{{ $row['label'] }}</strong>
                                @if($row['issue'] !== null)
                                    <span>{{ $row['issue'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach
        @if($canSubmit && $submissionReadiness['ready'])
            <form method="post" action="{{ route('bids.submit', $bid->id) }}" class="bid-card-actions">
                @csrf
                <input type="hidden" name="semakan" value="{{ $bid->semakan }}">
                <input type="hidden" name="semakan_gaji" value="{{ $submissionReadiness['payroll_revision'] }}">
                @if($hasPreviousSubmission)
                    <label>Justifikasi jika tiada perubahan <textarea name="justifikasi" maxlength="1000">{{ old('justifikasi') }}</textarea></label>
                @endif
                <button class="button primary" type="submit">Hantar Bidaan</button>
            </form>
        @endif
    </section>
@endif
<div class="bid-section-heading"><h2>Program/ Aktiviti</h2><a class="button" href="{{ route('programs.index',$bid->id) }}">Buka Program/ Aktiviti</a></div>
<div class="bid-section-heading"><h2>OS tersedia</h2><p class="small">{{ $cards->count() }} OS</p></div>
@if(! $bid->diaktifkan)<p class="notice">Bidaan belum diaktifkan. Pengaktifan OS belum tersedia.</p>@endif
@if($cards->isEmpty())
<section class="empty-state"><h2>Tiada OS tersedia dalam skop anda.</h2><p>Hubungi pentadbir untuk menyemak kebenaran OS bagi Aktiviti Kewangan ini.</p></section>
@else
<div class="bid-catalogue os-catalogue">
@if($payrollCards->isNotEmpty())
    <article @class(['bid-card', 'inactive' => ! $payrollActivation['active']])>
        <div class="bid-card-heading">
            <div>
                <p class="os-reference">OS11000 · OS12000 · OS13000</p>
                <h3>Gaji &amp; Emolumen</h3>
            </div>
            <span class="status-pill {{ $payrollActivation['active'] ? 'positive' : '' }}">{{ $payrollActivation['active'] ? 'Diaktifkan' : 'Belum Aktif' }}</span>
        </div>
        @if($payrollActivation['active'])
            <div class="bid-card-actions">
                <a class="button" href="{{ route('gaji.permanent', $bid->id) }}"><x-abm-icon name="chevron"/>Buka<span class="sr-only"> Gaji &amp; Emolumen</span></a>
                <a class="button" href="{{ route('gaji.preview', $bid->id) }}">Pratonton</a>
                @if(($payrollCards->first()['deactivation'] ?? false) && ($payrollActivation['open'] && $payrollActivation['central'] || $payrollActivation['needs_reason']))
                    <a class="button" href="{{ route('bids.os-deactivate-form', [$bid->id, $payrollCards->first()['os']->id]) }}">Nyahaktifkan OS</a>
                @endif
            </div>
        @elseif($payrollActivation['allowed'])
            <div class="bid-card-actions">
                <a class="button primary" href="{{ route('bids.os-form', [$bid->id, $payrollActivation['selector']]) }}"><x-abm-icon name="plus"/>Aktifkan OS<span class="sr-only"> Gaji &amp; Emolumen</span></a>
            </div>
            @if($payrollActivation['needs_reason'])<p class="small">Alasan pintasan Superadmin diperlukan.</p>@endif
        @else
            <p class="small">{{ $payrollActivation['explanation'] }}</p>
        @endif
    </article>
@endif
@foreach($otherCards as $card)
@php($estimate=$card['estimate'])
<article id="os-{{ $card['os']->id }}" @class(['bid-card','inactive'=>!$estimate?->diaktifkan])>
@include('abm.bids.os-card-details', ['card' => $card])
</article>
@endforeach
</div>
@endif
@endsection
