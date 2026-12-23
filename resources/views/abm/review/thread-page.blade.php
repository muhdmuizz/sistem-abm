@extends('abm.layout')
@section('title', 'Semakan Bidaan')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'workspace')
@section('page-spacing', 'stack')
@section('content')
@include('abm.review.workspace-header', ['reviewTab' => 'discussion'])
@include('abm.bids.feedback')
@include('abm.review.workspace-tabs', ['reviewTab' => 'discussion'])
<div class="bid-readiness review-workspace-discussions">
    <section aria-labelledby="discussion-list-heading">
    <h2 id="discussion-list-heading">Ulasan/ Kuiri</h2>
    @if(isset($filters['anggaran']))
        <p>Anggaran #{{ $filters['anggaran'] }} @if(isset($filters['butiran'])) · Butiran #{{ $filters['butiran'] }} @endif</p>
        <a href="{{ route('reviews.threads', $bid->id) }}">Lihat semua Ulasan/ Kuiri Bidaan</a>
    @endif
    @if($reviewer && $canWrite)
        <details id="thread-baharu" class="review-new-discussion" @if($threads->isEmpty() || $errors->any() || request()->boolean('baharu')) open @endif>
        <summary>Baharu</summary>
        <form class="review-discussion-composer" data-review-validation method="post" action="{{ route('reviews.thread-write', $bid->id) }}">
            @csrf
            @include('abm.review.thread-return-context')
            <input type="hidden" name="versi" value="{{ $submission->versi }}">
            @isset($filters['anggaran'])<input type="hidden" name="anggaran" value="{{ $filters['anggaran'] }}">@endisset
            @isset($filters['butiran'])<input type="hidden" name="butiran" value="{{ $filters['butiran'] }}">@endisset
            <h3>Ulasan/ Kuiri baharu</h3>
            <p class="small">{{ isset($filters['butiran']) ? 'Butiran #'.$filters['butiran'] : (isset($filters['anggaran']) ? 'Anggaran #'.$filters['anggaran'] : 'Keseluruhan Bidaan') }}</p>
            <div class="review-decision-field">
                <label for="review-new-message">Mesej <span class="required" aria-hidden="true">*</span></label>
                <textarea id="review-new-message" name="mesej" rows="3" maxlength="4000" required data-review-required="Masukkan mesej Ulasan/ Kuiri." aria-describedby="review-new-message-error" @if(!old('tindakan') && $errors->has('mesej')) aria-invalid="true" @endif>{{ !old('tindakan') ? old('mesej') : '' }}</textarea>
                <p id="review-new-message-error" class="field-error" data-review-field-error @unless(!old('tindakan') && $errors->has('mesej')) hidden @endunless>{{ !old('tindakan') ? $errors->first('mesej') : '' }}</p>
            </div>
            <button type="submit" class="button primary"><x-abm-action-label icon="message-plus" :compact="true">Mulakan Ulasan/ Kuiri</x-abm-action-label></button>
        </form>
        </details>
    @endif
    <ul class="bid-readiness-list review-discussion-list">
        @forelse($threads as $thread)
            <li>
                <a class="review-discussion-topic" @if($selected?->id === $thread->id) aria-current="true" @endif
                    href="{{ request()->fullUrlWithQuery(['thread' => $thread->id, 'mesej' => null]) }}#thread-heading">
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
    <section class="review-workspace-conversation" aria-label="Perbualan Ulasan dan Kuiri">
        @if($selected)
            @include('abm.review.thread-messages', ['submissionVersion' => $submission->versi])
        @else
            <p class="muted">Tiada perbualan untuk dipaparkan.</p>
        @endif
    </section>
</div>
@if($reviewer || $canReopen)
    @include('abm.review.decisions')
@else
    @include('abm.review.history')
@endif
@endsection
