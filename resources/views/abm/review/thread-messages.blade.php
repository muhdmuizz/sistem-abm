<h2 id="thread-heading">Thread #{{ $selected->id }}</h2>
<p>{{ $selected->terbuka ? 'Terbuka' : 'Ditutup' }} · Versi {{ $selected->versi }}
    @if($selected->butiran_id) · Butiran #{{ $selected->butiran_id }} @endif
</p>
@if($reviewer)
    @php
        $anchor = array_filter(['bid' => $bid->id, 'versi' => $selected->versi, 'anggaran' => $selected->anggaran_id, 'butiran' => $selected->butiran_id]);
    @endphp
    @if($canWrite)
        <a href="{{ route('reviews.threads', array_filter(['bid' => $bid->id,
            'anggaran' => $selected->anggaran_id, 'butiran' => $selected->butiran_id])) }}#thread-baharu">Mulakan thread lain pada rekod ini</a>
    @endif
    <a href="{{ route('reviews.show', $anchor) }}{{ $selected->butiran_id ? '#butiran-terpilih' : ($selected->anggaran_id ? '#butiran-anggaran' : '') }}">Lihat penghantaran berkaitan</a>
@endif
<ol class="bid-readiness-list">
    @foreach($messages as $entry)
        <li>
            <strong>{{ $entry->nama_pelaku }} · {{ \App\Services\RuangAnggaran::ROLE_LABELS[$entry->peranan] }}</strong>
            <span>{{ \Carbon\CarbonImmutable::parse($entry->berlaku_pada)->setTimezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }} · Versi {{ $entry->versi }}</span>
            @if($entry->mesej)
                <p class="review-message">{{ $entry->mesej }}</p>
            @else
                <p>{{ $entry->tindakan === 'tutup' ? 'Thread ditutup' : 'Thread dibuka semula' }}</p>
            @endif
        </li>
    @endforeach
</ol>
{{ $messages->links() }}
@if($canWrite && $selected->terbuka)
    <form method="post" action="{{ route('reviews.thread-write', [$bid->id, $selected->id]) }}">
        @csrf
        @include('abm.review.thread-return-context')
        <input type="hidden" name="versi" value="{{ $submissionVersion }}">
        <input type="hidden" name="tindakan" value="balas">
        <label>Balasan <textarea name="mesej" maxlength="4000" required>{{ old('mesej') }}</textarea></label>
        <button type="submit" class="button primary">Balas</button>
    </form>
@endif
@if($canWrite && $reviewer)
    <form method="post" action="{{ route('reviews.thread-write', [$bid->id, $selected->id]) }}">
        @csrf
        @include('abm.review.thread-return-context')
        <input type="hidden" name="versi" value="{{ $submissionVersion }}">
        <button type="submit" class="button" name="tindakan" value="{{ $selected->terbuka ? 'tutup' : 'buka' }}">{{ $selected->terbuka ? 'Tutup Thread' : 'Buka Semula Thread' }}</button>
    </form>
@endif
