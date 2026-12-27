<section aria-label="Takwim Program/ Aktiviti">
    @php($monthContext = [$bid->id] + $filters + $origin + ['paparan' => 'takwim'])
    <div class="programme-calendar-controls">
        <h2>{{ $calendarMonth->locale('ms')->translatedFormat('F Y') }}</h2>
        <nav class="programme-calendar-nav" aria-label="Navigasi bulan">
            @if($calendarMonth->month > 1)
                <a class="button" href="{{ route('programs.index', $monthContext + ['bulan' => $calendarMonth->month - 1]) }}" title="Bulan Sebelumnya"><x-abm-action-label icon="arrow-left" :compact="true">Bulan Sebelumnya</x-abm-action-label></a>
            @endif
            @if($calendarMonth->month < 12)
                <a class="button" href="{{ route('programs.index', $monthContext + ['bulan' => $calendarMonth->month + 1]) }}" title="Bulan Seterusnya"><x-abm-action-label icon="arrow-right" :compact="true">Bulan Seterusnya</x-abm-action-label></a>
            @endif
        </nav>
    </div>
    @if($scheduled->isEmpty())
        <p class="notice">Tiada Program/ Aktiviti dijadualkan dalam bulan ini.</p>
    @endif
    <div class="programme-calendar" @if($scheduled->isEmpty()) data-calendar-empty @endif>
        @foreach(['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'] as $weekday)
            <div class="programme-calendar-weekday" aria-hidden="true">{{ $weekday }}</div>
        @endforeach
        @foreach($calendarDays as $cell)
            @if(!$cell)
                <div class="programme-calendar-blank" aria-hidden="true"></div>
            @else
                <div @class(['programme-calendar-day', 'programme-calendar-day-empty' => $cell['programs']->isEmpty()]) data-calendar-date="{{ $cell['date']->toDateString() }}">
                    <time datetime="{{ $cell['date']->toDateString() }}" aria-label="{{ $cell['date']->locale('ms')->translatedFormat('l, j F Y') }}">
                        <span class="programme-calendar-day-number">{{ $cell['date']->day }}</span>
                        <span class="programme-calendar-day-label">{{ $cell['date']->locale('ms')->translatedFormat('l, j F') }}</span>
                    </time>
                    @if($cell['programs']->isNotEmpty())
                        <ul class="programme-calendar-events">
                            @foreach($cell['programs'] as $entry)
                                <li><a href="{{ route('programs.edit', [$bid->id, $entry->id] + $origin) }}" data-calendar-program="{{ $entry->id }}">
                                    <strong>{{ $entry->nama ?? 'Draf tanpa nama' }}</strong>
                                    <span>{{ $entry->tempatBertugas->nama }}</span>
                                    @if(!$entry->tarikh_tamat)<span class="small">Tarikh Tamat belum ditetapkan</span>@endif
                                </a></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        @endforeach
    </div>
    @if($undatedCount > 0)
        <p class="small programme-calendar-undated">{{ $undatedCount }} Program/ Aktiviti belum mempunyai Tarikh Mula. Lihat dalam <a href="{{ route('programs.index', [$bid->id] + $filters + $origin) }}">Senarai</a>.</p>
    @endif
</section>
