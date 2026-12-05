@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
<div class="page-heading">
    <div><h1>Semakan Bidaan</h1><p>{{ $bid->ptj->nama }} · {{ $bid->aktivitiKewangan->nama }} · Versi {{ $submission->versi }}</p></div>
</div>
@include('abm.bids.feedback')
<nav aria-label="Ruang semakan" class="bid-card-actions">
    @if($reviewer || auth()->user()->penugasanPeranan->contains('peranan', \App\Enums\Peranan::Superadmin))
        <a class="button" href="{{ route('reviews.show', $bid->id) }}">Anggaran &amp; Butiran</a>
    @else
        <a class="button" href="{{ route('bids.show', $bid->id) }}">Kembali ke Bidaan</a>
    @endif
    <a class="button primary" aria-current="page" href="{{ route('reviews.threads', $bid->id) }}">Semakan</a>
</nav>
<section class="bid-readiness">
    <h2>Ulasan/ Kuiri</h2>
    @include('abm.review.history')
    @if(isset($filters['anggaran']))
        <p>Anggaran #{{ $filters['anggaran'] }} @if(isset($filters['butiran'])) · Butiran #{{ $filters['butiran'] }} @endif</p>
        <a href="{{ route('reviews.threads', $bid->id) }}">Lihat semua Ulasan/ Kuiri Bidaan</a>
    @endif
    @if($reviewer && $canWrite)
        <form class="review-discussion-composer" id="thread-baharu" method="post" action="{{ route('reviews.thread-write', $bid->id) }}">
            @csrf
            <input type="hidden" name="versi" value="{{ $submission->versi }}">
            @isset($filters['anggaran'])<input type="hidden" name="anggaran" value="{{ $filters['anggaran'] }}">@endisset
            @isset($filters['butiran'])<input type="hidden" name="butiran" value="{{ $filters['butiran'] }}">@endisset
            <h3>Ulasan/ Kuiri baharu</h3>
            <p class="small">{{ isset($filters['butiran']) ? 'Butiran #'.$filters['butiran'] : (isset($filters['anggaran']) ? 'Anggaran #'.$filters['anggaran'] : 'Keseluruhan Bidaan') }}</p>
            <label for="review-new-message">Mesej</label>
            <textarea id="review-new-message" name="mesej" rows="3" maxlength="4000" required>{{ old('mesej') }}</textarea>
            <button type="submit" class="button primary">Mulakan Ulasan/ Kuiri</button>
        </form>
    @endif
    <ul class="bid-readiness-list review-discussion-list">
        @forelse($threads as $thread)
            <li>
                <a href="{{ request()->fullUrlWithQuery(['thread' => $thread->id, 'mesej' => null]) }}#thread-heading">
                    {{ $thread->butiran_id ? 'Butiran #'.$thread->butiran_id : ($thread->anggaran_id ? 'Anggaran #'.$thread->anggaran_id : 'Bidaan') }}
                    · Ulasan/ Kuiri #{{ $thread->id }}
                </a>
                <span>{{ $thread->terbuka ? 'Terbuka' : 'Ditutup' }} · Versi {{ $thread->versi }}</span>
            </li>
        @empty
            <li>Tiada Ulasan/ Kuiri untuk rekod ini.</li>
        @endforelse
    </ul>
    {{ $threads->links() }}
</section>
@if($selected)
    <aside class="review-thread-panel" aria-labelledby="thread-heading">
        <a class="button review-panel-close" href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}">Tutup panel</a>
        @include('abm.review.thread-messages', ['submissionVersion' => $submission->versi])
    </aside>
@endif
@endsection
