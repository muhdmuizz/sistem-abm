@if($history->isNotEmpty())
    <ul class="bid-readiness-list">
        @foreach($history as $decision)
            <li>
                <strong>{{ ['pulang' => 'Dikembalikan', 'muktamad' => 'Muktamad', 'buka' => 'Dibuka Semula'][$decision->tindakan] }} · Versi {{ $decision->versi }}</strong>
                @if(filled($decision->alasan))
                    <x-abm-authored-note :label="$decision->tindakan === 'pulang' ? 'Alasan Dikembalikan' : 'Alasan Dibuka Semula'"
                        :message="$decision->alasan" :author="$decision->pelaku" :timestamp="$decision->berlaku_pada" />
                @else
                    <span>{{ $decision->pelaku }} · {{ \Carbon\CarbonImmutable::parse($decision->berlaku_pada)->setTimezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}</span>
                @endif
            </li>
        @endforeach
    </ul>
@endif
