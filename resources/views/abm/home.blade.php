@extends('abm.layout')
@section('title', 'Utama')
@section('page-variant', 'index')
@section('content')
<x-abm-page-header>
    <x-slot:heading>
        <p class="eyebrow">Ruang Kerja</p>
        <h1>Utama</h1>
        <p class="intro">Selamat datang, {{ auth()->user()->name }}.</p>
    </x-slot:heading>
</x-abm-page-header>

<div class="home-workspace">
    @if($returns->isNotEmpty())
        <section class="home-panel" aria-labelledby="review-return-notices">
            <h2 id="review-return-notices">Bidaan Dikembalikan</h2>
            <ul class="home-return-list">
                @foreach($returns as $item)
                    <li>
                        <div class="home-return-heading">
                            <div>
                                <strong>{{ $item->ptj }} · {{ $item->activity }}</strong>
                                <p class="small">Kitaran {{ $item->year }}</p>
                            </div>
                            <a class="button info-action" href="{{ route('bids.show', $item->id) }}" title="Buka Bidaan"><x-abm-action-label icon="folder-open" :compact="true">Buka Bidaan</x-abm-action-label><span class="sr-only"> {{ $item->ptj }} · {{ $item->activity }} · Kitaran {{ $item->year }}</span></a>
                        </div>
                        <x-abm-authored-note label="Alasan Dikembalikan" :message="$item->alasan"
                            :author="$item->pelaku" :timestamp="$item->berlaku_pada" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($canUseBids || $canReview)
        <section class="home-work" aria-label="Ruang Kerja">
            @if($canUseBids)
                <article class="home-panel">
                    <h2>Bida Peruntukan</h2>
                    <p>Buka Bidaan, Program/ Aktiviti dan Anggaran mengikut Kitaran ABM dan PTJ.</p>
                    <a class="button info-action" href="{{ route('bids.index') }}" title="Buka Bida Peruntukan"><x-abm-action-label icon="folder-open" :compact="true">Buka Bida Peruntukan</x-abm-action-label></a>
                </article>
            @endif
            @if($canReview)
                <article class="home-panel">
                    <h2>Semakan Bidaan</h2>
                    <p>{{ $openDiscussions ? $openDiscussions.' Ulasan/ Kuiri terbuka' : 'Tiada Ulasan/ Kuiri terbuka' }}</p>
                    <a class="button info-action" href="{{ route('reviews.index') }}" title="Buka Semakan Bidaan"><x-abm-action-label icon="folder-open" :compact="true">Buka Semakan Bidaan</x-abm-action-label></a>
                </article>
            @endif
        </section>
    @elseif($canUseAnalysis || $canUseReports)
        <section class="home-work" aria-label="Ruang Kerja">
            @if($canUseAnalysis)
                <article class="home-panel">
                    <h2>Analisis Bidaan</h2>
                    <p>Bandingkan anggaran dengan perbelanjaan terdahulu mengikut skop anda.</p>
                    <a class="button info-action" href="{{ route('analysis.index') }}" title="Buka Analisis Bidaan"><x-abm-action-label icon="analysis-table" :compact="true">Buka Analisis Bidaan</x-abm-action-label></a>
                </article>
            @endif
            @if($canUseReports)
                <article class="home-panel">
                    <h2>Jana Laporan</h2>
                    <p>Jana PDF atau ekstrak Excel mengikut skop anda.</p>
                    <a class="button info-action" href="{{ route('reports.index') }}" title="Buka Jana Laporan"><x-abm-action-label icon="report-file" :compact="true">Buka Jana Laporan</x-abm-action-label></a>
                </article>
            @endif
        </section>
    @else
        <p class="notice">Tiada modul kerja dalam skop anda. Hubungi pentadbir untuk menyemak penugasan peranan.</p>
    @endif

    @php($referenceLinks = app(\App\Services\SkopRujukan::class)->links(auth()->user()))
    @if($admin || $referenceLinks !== [])
        <div class="home-admin">
            @if($admin)
            <section class="home-panel" aria-labelledby="home-admin-heading">
                <h2 id="home-admin-heading">Pentadbiran</h2>
                <ul class="home-links">
                    @foreach(config('abm-navigation.pentadbiran') as $item)
                        <li><a href="{{ route($item['route']) }}">{{ $item['label'] }}<x-abm-icon name="chevron"/></a></li>
                    @endforeach
                </ul>
            </section>
            @endif
            @if($referenceLinks !== [])
            <section class="home-panel" aria-labelledby="home-references-heading">
                <h2 id="home-references-heading">Rujukan</h2>
                <ul class="home-links">
                    @foreach($referenceLinks as $item)
                        <li><a href="{{ route($item['route'], $item['parameters'] ?? []) }}">{{ $item['label'] }}<x-abm-icon name="chevron"/></a></li>
                    @endforeach
                </ul>
            </section>
            @endif
        </div>
    @endif

    <details class="home-session">
        <summary>Sesi Akaun</summary>
        <form method="post" action="{{ route('session.logout-all') }}" data-confirm="Log keluar semua peranti ABM anda?">
            @csrf
            <button class="button caution" type="submit"><x-abm-action-label icon="logout">Log Keluar Semua Peranti</x-abm-action-label></button>
        </form>
    </details>
</div>
@endsection
