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
    <h2>Thread Semakan</h2>
    @include('abm.review.history')
    @if(isset($filters['anggaran']))
        <p>Anggaran #{{ $filters['anggaran'] }} @if(isset($filters['butiran'])) · Butiran #{{ $filters['butiran'] }} @endif</p>
        <a href="{{ route('reviews.threads', $bid->id) }}">Lihat semua thread Bidaan</a>
    @endif
    <ul class="bid-readiness-list">
        @forelse($threads as $thread)
            <li>
                <a href="{{ request()->fullUrlWithQuery(['thread' => $thread->id, 'mesej' => null]) }}#thread-heading">
                    {{ $thread->butiran_id ? 'Butiran #'.$thread->butiran_id : ($thread->anggaran_id ? 'Anggaran #'.$thread->anggaran_id : 'Bidaan') }}
                    · Thread #{{ $thread->id }}
                </a>
                <span>{{ $thread->terbuka ? 'Terbuka' : 'Ditutup' }} · Versi {{ $thread->versi }}</span>
            </li>
        @empty
            <li>Tiada thread dalam skop semakan ini.</li>
        @endforelse
    </ul>
    {{ $threads->links() }}
    @if($reviewer && $canWrite)
        <form id="thread-baharu" method="post" action="{{ route('reviews.thread-write', $bid->id) }}">
            @csrf
            <input type="hidden" name="versi" value="{{ $submission->versi }}">
            @isset($filters['anggaran'])<input type="hidden" name="anggaran" value="{{ $filters['anggaran'] }}">@endisset
            @isset($filters['butiran'])<input type="hidden" name="butiran" value="{{ $filters['butiran'] }}">@endisset
            <label>Catatan baharu <textarea name="mesej" maxlength="4000" required>{{ old('mesej') }}</textarea></label>
            <button type="submit" class="button primary">Mulakan Thread</button>
        </form>
    @endif
</section>
@if($selected)
    <aside class="review-thread-panel" aria-labelledby="thread-heading">
        <a href="{{ request()->fullUrlWithoutQuery(['thread', 'mesej']) }}">Tutup panel</a>
        @include('abm.review.thread-messages', ['submissionVersion' => $submission->versi])
    </aside>
@endif
@endsection
