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
                'kembali_os' => request()->query('kembali_os'), 'kembali_versi' => request()->query('kembali_versi')])) }}#thread-baharu"><x-abm-action-label icon="message">Mulakan Ulasan/ Kuiri lain</x-abm-action-label></a>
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
    <form class="review-discussion-composer" method="post" action="{{ route('reviews.thread-write', [$bid->id, $selected->id]) }}">
        @csrf
        @include('abm.review.thread-return-context')
        <input type="hidden" name="versi" value="{{ $submissionVersion }}">
        <input type="hidden" name="tindakan" value="balas">
        <label for="review-reply">Balasan</label>
        <textarea id="review-reply" name="mesej" rows="3" maxlength="4000" required>{{ old('mesej') }}</textarea>
        <button type="submit" class="button primary"><x-abm-action-label icon="message">Balas</x-abm-action-label></button>
    </form>
@endif
@if($canWrite && $reviewer)
    <form method="post" action="{{ route('reviews.thread-write', [$bid->id, $selected->id]) }}">
        @csrf
        @include('abm.review.thread-return-context')
        <input type="hidden" name="versi" value="{{ $submissionVersion }}">
        <input type="hidden" name="tindakan" value="{{ $selected->terbuka ? 'tutup' : 'buka' }}">
        <button type="submit" class="button"><x-abm-action-label :icon="$selected->terbuka ? 'lock' : 'unlock'">{{ $selected->terbuka ? 'Tutup Ulasan/ Kuiri' : 'Buka Semula Ulasan/ Kuiri' }}</x-abm-action-label></button>
    </form>
@endif
