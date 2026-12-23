<h2 id="thread-heading" tabindex="-1">Ulasan/ Kuiri #{{ $selected->id }}</h2>
<p>{{ $selected->terbuka ? 'Terbuka' : 'Ditutup' }} · Versi {{ $selected->versi }}
    @if($selected->butiran_id) · Butiran #{{ $selected->butiran_id }} @endif
</p>
@if($reviewer)
    @php
        $anchor = array_filter(['bid' => $bid->id, 'versi' => $selected->versi, 'anggaran' => $selected->anggaran_id, 'butiran' => $selected->butiran_id]);
    @endphp
    <div class="review-thread-actions">
        @if($canWrite)
            <a class="button" href="{{ route('reviews.threads', array_filter(['bid' => $bid->id,
                'anggaran' => $selected->anggaran_id, 'butiran' => $selected->butiran_id, 'baharu' => 1,
                'kembali_os' => request()->query('kembali_os'), 'kembali_versi' => request()->query('kembali_versi')])) }}#thread-baharu"><x-abm-action-label icon="message-plus" :compact="true">Mulakan Ulasan/ Kuiri lain</x-abm-action-label></a>
        @endif
        <a class="button" href="{{ route('reviews.show', $anchor) }}{{ $selected->butiran_id ? '#butiran-terpilih' : ($selected->anggaran_id ? '#butiran-anggaran' : '') }}" title="Lihat penghantaran berkaitan"><x-abm-action-label icon="eye" :compact="true">Lihat penghantaran berkaitan</x-abm-action-label></a>
    </div>
@endif
<ol class="review-conversation" aria-label="Perbualan Ulasan dan Kuiri">
    @foreach($messages as $entry)
        @php
            $timestamp = \Carbon\CarbonImmutable::parse($entry->berlaku_pada)->setTimezone('Asia/Kuala_Lumpur');
            $roleLabel = \App\Services\RuangAnggaran::ROLE_LABELS[$entry->peranan];
        @endphp
        @if($entry->mesej !== null)
            <li class="review-conversation-item">
                <x-abm-authored-note :label="$entry->tindakan === 'balas' ? 'Balasan' : 'Ulasan/ Kuiri'"
                    :message="$entry->mesej" :author="$entry->nama_pelaku" :role="$roleLabel"
                    :timestamp="$timestamp" :context="'Versi '.$entry->versi" />
            </li>
        @else
            <li class="review-conversation-event">
                <strong>{{ $entry->tindakan === 'tutup' ? 'Ulasan/ Kuiri ditutup' : 'Ulasan/ Kuiri dibuka semula' }}</strong>
                <span>{{ $entry->nama_pelaku }} · {{ $roleLabel }}</span>
                <span><time datetime="{{ $timestamp->toIso8601String() }}">{{ $timestamp->format('d/m/Y · H:i') }}</time> · Versi {{ $entry->versi }}</span>
            </li>
        @endif
    @endforeach
</ol>
{{ $messages->links() }}
@if($canWrite && $selected->terbuka)
    <form class="review-discussion-composer" data-review-validation method="post" action="{{ route('reviews.thread-write', [$bid->id, $selected->id]) }}">
        @csrf
        @include('abm.review.thread-return-context')
        <input type="hidden" name="versi" value="{{ $submissionVersion }}">
        <input type="hidden" name="tindakan" value="balas">
        <div class="review-decision-field">
            <label for="review-reply">Balasan <span class="required" aria-hidden="true">*</span></label>
            <textarea id="review-reply" name="mesej" rows="3" maxlength="4000" required data-review-required="Masukkan balasan." aria-describedby="review-reply-error" @if(old('tindakan') === 'balas' && $errors->has('mesej')) aria-invalid="true" @endif>{{ old('tindakan') === 'balas' ? old('mesej') : '' }}</textarea>
            <p id="review-reply-error" class="field-error" data-review-field-error @unless(old('tindakan') === 'balas' && $errors->has('mesej')) hidden @endunless>{{ old('tindakan') === 'balas' ? $errors->first('mesej') : '' }}</p>
        </div>
        <button type="submit" class="button primary"><x-abm-action-label icon="reply" :compact="true">Balas</x-abm-action-label></button>
    </form>
@endif
@if($canWrite && $reviewer)
    <form method="post" action="{{ route('reviews.thread-write', [$bid->id, $selected->id]) }}">
        @csrf
        @include('abm.review.thread-return-context')
        <input type="hidden" name="versi" value="{{ $submissionVersion }}">
        <input type="hidden" name="tindakan" value="{{ $selected->terbuka ? 'tutup' : 'buka' }}">
        <button type="submit" class="button positive-action"><x-abm-action-label :icon="$selected->terbuka ? 'lock' : 'unlock'">{{ $selected->terbuka ? 'Tutup Ulasan/ Kuiri' : 'Buka Semula Ulasan/ Kuiri' }}</x-abm-action-label></button>
    </form>
@endif
