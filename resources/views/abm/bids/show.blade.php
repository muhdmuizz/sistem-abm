@extends('abm.layout')
@section('title', 'Bidaan — '.$bid->aktivitiKewangan->nama)
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Bida Peruntukan</p><h1>{{ $bid->aktivitiKewangan->nama }}</h1>
    </x-slot:heading>
    <x-slot:navigation>
        <a class="button subtle return-action" href="{{ route('bids.index',['kitaran_id'=>$bid->kitaran_id,'ptj_id'=>$bid->ptj_id]) }}" title="Kembali ke Bidaan"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Bidaan</x-abm-action-label></a>
    </x-slot:navigation>
</x-abm-page-header>
@include('abm.bids.feedback')
@if($isReviewPreparer && in_array($bid->status->value, ['dalam_semakan', 'dikembalikan', 'muktamad'], true))
    <section class="bid-readiness bid-review-handoff" aria-label="Semakan Bidaan">
        @if($bid->status->value === 'dikembalikan')
            @php
                $return = $reviewHistory->firstWhere('tindakan', 'pulang');
            @endphp
            @if(filled($return?->alasan))
                <x-abm-authored-note label="Alasan Dikembalikan" :message="$return->alasan"
                    :author="$return->pelaku" :timestamp="$return->berlaku_pada" />
            @endif
        @endif
        <a class="button" href="{{ route('reviews.threads', $bid->id) }}" title="Lihat Ulasan/ Kuiri"><x-abm-action-label icon="eye" :compact="true">Lihat Ulasan/ Kuiri</x-abm-action-label></a>
    </section>
@endif
<dl class="bid-context-facts bid-summary-context-facts">
    <div><dt>Kitaran ABM</dt><dd>{{ $bid->kitaran->tahun }}</dd></div>
    <div><dt>PTJ</dt><dd>{{ $bid->ptj->nama }}</dd></div>
    <div><dt>Status Bidaan</dt><dd><span class="status-pill">{{ \App\Services\RuangBidaPeruntukan::STATUS[$bid->status->value] }}</span></dd></div>
    <div>
        <dt>Fasa &amp; Tempoh</dt>
        @forelse($phaseWindows as $phase)
            <dd class="bid-phase-window">
                <span class="bid-phase-label"><strong>{{ $phase->label() }}</strong> · {{ $phase->dalamTempoh() ? ($phase->dibuka ? 'Dibuka' : 'Ditutup') : 'Di luar tempoh' }}</span>
                <span class="bid-phase-dates"><time datetime="{{ $phase->tarikh_mula->toDateString() }}">{{ $phase->tarikh_mula->format('d/m/Y') }}</time>
                    hingga <time datetime="{{ $phase->tarikh_tamat->toDateString() }}">{{ $phase->tarikh_tamat->format('d/m/Y') }}</time></span>
            </dd>
        @empty
            <dd>Tiada Fasa untuk skop ini</dd>
        @endforelse
    </div>
</dl>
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
        @if($blockedRows->isNotEmpty())
            <details class="bid-readiness-details">
                <summary>Lihat OS tidak lengkap ({{ $blockedRows->count() }})</summary>
                <ul class="bid-readiness-list">
                    @foreach($blockedRows as $row)
                        <li>
                            @if(isset($row['estimate_id']))
                                <a href="{{ $mystepCards->contains(fn ($card) => $card['estimate']?->id === $row['estimate_id']) ? route('mystep.show', $bid->id) : route('estimates.show', [$bid->id,$row['estimate_id']]) }}">{{ $row['label'] }}</a>
                            @else
                                <strong>{{ $row['label'] }}</strong>
                            @endif
                            <span>{{ $row['issue'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if($readyRows->isNotEmpty())
            <details class="bid-readiness-details">
                <summary>Lihat OS lengkap ({{ $readyRows->count() }})</summary>
                <ul class="bid-readiness-list">
                    @foreach($readyRows as $row)
                        <li><a href="{{ $mystepCards->contains(fn ($card) => $card['estimate']?->id === $row['estimate_id']) ? route('mystep.show', $bid->id) : route('estimates.show', [$bid->id,$row['estimate_id']]) }}">{{ $row['label'] }}</a></li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if($bid->status->value === 'dikembalikan' && ! $open)
            <p class="notice">Penghantaran semula tersedia apabila Fasa dibuka untuk skop Bidaan ini.</p>
        @endif
        @if($canSubmit && $submissionReadiness['ready'])
            <form method="post" action="{{ route('bids.submit', $bid->id) }}" class="bid-submit-form">
                @csrf
                <input type="hidden" name="semakan" value="{{ $bid->semakan }}">
                <input type="hidden" name="semakan_gaji" value="{{ $submissionReadiness['payroll_revision'] }}">
                @if($requiresJustification || $errors->has('justifikasi'))
                    <div class="bid-submit-justification">
                        <label for="submission-justification">Justifikasi penghantaran tanpa perubahan (wajib)</label>
                        <textarea id="submission-justification" name="justifikasi" maxlength="1000" rows="3" required
                            @error('justifikasi') aria-invalid="true" aria-describedby="submission-justification-error" @enderror>{{ old('justifikasi') }}</textarea>
                        @error('justifikasi')<p id="submission-justification-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endif
                <button class="button primary" type="submit"><x-abm-action-label icon="send">{{ $bid->status->value === 'dikembalikan' ? 'Hantar Semula Bidaan' : 'Hantar Bidaan' }}</x-abm-action-label></button>
            </form>
        @endif
    </section>
@endif
@if($canViewPrograms)
<div class="bid-section-heading"><h2>Program/ Aktiviti</h2><a class="button info-action" href="{{ route('programs.index',$bid->id) }}" title="Buka Program/ Aktiviti"><x-abm-action-label icon="calendar" :compact="true">Buka Program/ Aktiviti</x-abm-action-label></a></div>
@endif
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
            @if($canOpenPayrollEditor)
                <p class="small">Sediakan butiran melalui jadual draf.</p>
            @elseif($canOpenPayrollSummary)
                <p class="small">Paparkan rumusan Gaji &amp; Emolumen.</p>
            @endif
            <div class="bid-card-actions">
                @if($canOpenPayrollEditor)
                    <a class="button primary" href="{{ route('gaji.permanent', $bid->id) }}"><x-abm-action-label icon="folder-open" :compact="true">Buka</x-abm-action-label><span class="sr-only"> Gaji &amp; Emolumen</span></a>
                @elseif($canOpenPayrollSummary)
                    <a class="button primary" href="{{ route('gaji.summary', $bid->id) }}"><x-abm-action-label icon="folder-open" :compact="true">Buka</x-abm-action-label><span class="sr-only"> Gaji &amp; Emolumen</span></a>
                @else
                    <p class="small">Penyediaan Gaji &amp; Emolumen mengikut skop Penyedia Anggaran.</p>
                @endif
                @if(($payrollCards->first()['deactivation'] ?? false) && ($payrollActivation['open'] && $payrollActivation['central'] || $payrollActivation['needs_reason']))
                    <a class="button caution" href="{{ route('bids.os-deactivate-form', [$bid->id, $payrollCards->first()['os']->id]) }}" title="Nyahaktifkan OS"><x-abm-action-label icon="power-off" :compact="true">Nyahaktifkan OS</x-abm-action-label></a>
                @endif
            </div>
        @elseif($payrollActivation['allowed'])
            <p class="small">Ketiga-tiga OS akan diaktifkan bersama untuk membuka Gaji &amp; Emolumen.</p>
            <div class="bid-card-actions">
                @include('abm.bids.os-activate-action', [
                    'osId' => $payrollActivation['selector'], 'activation' => $payrollActivation,
                    'actionIcon' => 'power', 'actionCompact' => true,
                    'actionText' => 'Aktifkan OS', 'accessibleSuffix' => 'Gaji & Emolumen',
                ])
            </div>
        @else
            <p class="small">{{ $payrollActivation['explanation'] }}</p>
        @endif
    </article>
@endif
@php
    $catalogueCards = $otherCards->values();
    if ($mystepCards->isNotEmpty()) {
        $mystepPosition = $catalogueCards->search(fn ($card) => (int) $card['os']->kod_objek >= 29000);
        $catalogueCards->splice($mystepPosition === false ? $catalogueCards->count() : $mystepPosition, 0, [null]);
    }
@endphp
@foreach($catalogueCards as $card)
@if($card === null)
@php
    $mystepActive = $mystepCards->contains(fn ($mapped) => $mapped['estimate']?->diaktifkan);
    $mystepCanActivate = $mystepCards->contains(fn ($mapped) => $mapped['activation']['allowed']);
@endphp
<article @class(['bid-card', 'inactive' => ! $mystepActive]) id="os-mystep">
    <div class="bid-card-heading">
        <div>
            @foreach($mystepCards as $mapped)<span id="os-{{ $mapped['os']->id }}"></span>@endforeach
            <p class="os-reference">OS29000</p><h3>MySTEP</h3>
        </div>
        <span class="status-pill {{ $mystepActive ? 'positive' : '' }}">{{ $mystepActive ? 'Diaktifkan' : 'Belum Aktif' }}</span>
    </div>
    @if($mystepActive)
        <p class="small">Sediakan butiran melalui jadual draf.</p>
    @endif
    @if($mystepActive || $mystepCanActivate)
    <div class="bid-card-actions">
        @if($mystepActive)
            <a class="button primary" href="{{ route('mystep.show', $bid->id) }}"><x-abm-action-label icon="folder-open" :compact="true">Buka</x-abm-action-label><span class="sr-only"> OS29000 MySTEP</span></a>
        @endif
        @foreach($mystepCards as $mapped)
            @php
                $mappedEstimate = $mapped['estimate'];
                $activation = $mapped['activation'];
                $category = \App\Services\RuangMystep::CATEGORIES[$mapped['os']->butiran_perbelanjaan];
                $suffix = $mystepCards->count() > 1 ? ' · '.$category : '';
            @endphp
            @if($mappedEstimate?->diaktifkan && ($mapped['deactivation'] ?? false) && ($activation['admin'] || ($activation['central'] && $activation['open'])))
                    <a class="button caution" href="{{ route('bids.os-deactivate-form', [$bid->id, $mapped['os']->id]) }}"><x-abm-action-label icon="power-off" :compact="$suffix === ''">Nyahaktifkan OS{{ $suffix }}</x-abm-action-label></a>
            @elseif(! $mappedEstimate?->diaktifkan && $activation['allowed'])
                    @include('abm.bids.os-activate-action', [
                        'osId' => $mapped['os']->id, 'activation' => $activation,
                        'actionIcon' => $mappedEstimate ? 'archive-restore' : 'power', 'actionCompact' => $suffix === '',
                        'actionText' => ($mappedEstimate ? 'Aktifkan Semula OS' : 'Aktifkan OS').$suffix,
                        'accessibleSuffix' => '',
                    ])
            @endif
        @endforeach
    </div>
    @else
        @foreach($mystepCards->pluck('activation.explanation')->filter()->unique() as $explanation)
            <p class="small">{{ $explanation }}</p>
        @endforeach
    @endif
</article>
@else
@php($estimate=$card['estimate'])
<article id="os-{{ $card['os']->id }}" @class(['bid-card','inactive'=>!$estimate?->diaktifkan])>
@include('abm.bids.os-card-details', ['card' => $card])
</article>
@endif
@endforeach
</div>
@endif
@endsection
