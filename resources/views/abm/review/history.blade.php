@if($history->isNotEmpty())
    <ul class="bid-readiness-list">
        @foreach($history as $decision)
            <li>
                <strong>{{ ['pulang' => 'Dikembalikan', 'muktamad' => 'Muktamad', 'buka' => 'Dibuka Semula'][$decision->tindakan] }} · Versi {{ $decision->versi }}</strong>
                <span>{{ $decision->pelaku }} · {{ \Carbon\CarbonImmutable::parse($decision->berlaku_pada)->setTimezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}</span>
                @if($decision->alasan)<span>{{ $decision->alasan }}</span>@endif
            </li>
        @endforeach
    </ul>
@endif
