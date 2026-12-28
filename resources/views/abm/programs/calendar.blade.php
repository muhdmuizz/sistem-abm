<section aria-label="Takwim Program/ Aktiviti">
    @php($monthContext = [$bid->id] + $filters + $origin + ['paparan' => 'takwim', 'bulan' => $calendarMonth->month])
    @if($calendarDay)
        <div class="programme-calendar-controls">
            <h2>{{ $calendarDay->locale('ms')->translatedFormat('l, j F Y') }}</h2>
            <nav class="programme-calendar-nav" aria-label="Navigasi takwim">
                <a class="button subtle return-action" href="{{ route('programs.index', $monthContext) }}"><x-abm-action-label icon="arrow-left" :compact="true">Kembali ke Takwim</x-abm-action-label></a>
            </nav>
        </div>
        @if($dayPrograms->isEmpty())
            <p class="notice">Tiada Program/ Aktiviti dijadualkan pada tarikh ini.</p>
        @else
            <div class="data-table program-list programme-day-list"><table>
                <caption class="sr-only">Program/ Aktiviti pada {{ $calendarDay->format('d/m/Y') }}</caption>
                <thead><tr><th scope="col">Program/ Aktiviti</th><th scope="col">Sektor</th><th scope="col">Tarikh</th><th scope="col">OS Terlibat</th><th scope="col">Tindakan</th></tr></thead>
                <tbody>
                @foreach($dayPrograms as $entry)
                    <tr data-day-program="{{ $entry->id }}">
                        <td data-label="Program/ Aktiviti"><div><strong>{{ $entry->nama ?? 'Draf tanpa nama' }}</strong><div class="small">{{ $entry->jenis ?? 'Jenis belum dipilih' }} · {{ $entry->kategori ?? 'Kategori belum dipilih' }}</div></div></td>
                        <td data-label="Sektor">{{ $entry->tempatBertugas->nama }}</td>
                        <td data-label="Tarikh">{{ $entry->tarikh_mula->format('d/m/Y') }}@if($entry->tarikh_tamat && !$entry->tarikh_tamat->eq($entry->tarikh_mula)) – {{ $entry->tarikh_tamat->format('d/m/Y') }}@elseif(!$entry->tarikh_tamat)<span class="small"> · Tarikh Tamat belum ditetapkan</span>@endif</td>
                        <td data-label="OS Terlibat">
                            @php($dayOs = $choices->whereIn('id', $entry->os_terpilih ?? [])->pluck('kod_objek')->unique())
                            {{ $dayOs->map(fn($code) => 'OS'.$code)->implode(', ') ?: '—' }}
                        </td>
                        <td data-label="Tindakan"><a class="button icon-button" href="{{ route('programs.edit', [$bid->id, $entry->id] + $origin) }}" title="Lihat" aria-label="Lihat {{ $entry->nama ?? 'draf tanpa nama' }}"><x-abm-icon name="chevron"/></a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    @else
        <div class="programme-calendar-controls">
            <h2>{{ $calendarMonth->locale('ms')->translatedFormat('F Y') }}</h2>
            <nav class="programme-calendar-nav" aria-label="Navigasi bulan">
                @if($calendarMonth->month > 1)
                    <a class="button" href="{{ route('programs.index', array_replace($monthContext, ['bulan' => $calendarMonth->month - 1])) }}" title="Bulan Sebelumnya"><x-abm-action-label icon="arrow-left" :compact="true">Bulan Sebelumnya</x-abm-action-label></a>
                @endif
                @if($calendarMonth->month < 12)
                    <a class="button" href="{{ route('programs.index', array_replace($monthContext, ['bulan' => $calendarMonth->month + 1])) }}" title="Bulan Seterusnya"><x-abm-action-label icon="arrow-right" :compact="true">Bulan Seterusnya</x-abm-action-label></a>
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
                    @php($dayUrl = route('programs.index', $monthContext + ['hari' => $cell['date']->day]))
                    @php($hidden = $cell['programs']->slice(3))
                    <div @class(['programme-calendar-day', 'programme-calendar-day-empty' => $cell['programs']->isEmpty()]) data-calendar-date="{{ $cell['date']->toDateString() }}">
                        <a class="programme-calendar-date-link" href="{{ $dayUrl }}" aria-label="Lihat {{ $cell['date']->locale('ms')->translatedFormat('l, j F Y') }} ({{ $cell['programs']->count() }} Program/ Aktiviti)">
                            <time datetime="{{ $cell['date']->toDateString() }}">
                                <span class="programme-calendar-day-number">{{ $cell['date']->day }}</span>
                                <span class="programme-calendar-day-label">{{ $cell['date']->locale('ms')->translatedFormat('l, j F') }}</span>
                            </time>
                        </a>
                        @if($cell['programs']->isNotEmpty())
                            <ul class="programme-calendar-events">
                                @foreach($cell['programs']->take(3) as $entry)
                                    <li><a href="{{ route('programs.edit', [$bid->id, $entry->id] + $origin) }}" data-calendar-program="{{ $entry->id }}"
                                        data-programme-kind="{{ match($entry->jenis) { 'Sukan' => 'sukan', 'Kokurikulum' => 'kokurikulum', default => 'umum' } }}"
                                        title="{{ ($entry->nama ?? 'Draf tanpa nama').' · '.$entry->tempatBertugas->nama.(!$entry->tarikh_tamat ? ' · Tarikh Tamat belum ditetapkan' : '') }}">
                                        <strong>{{ $entry->nama ?? 'Draf tanpa nama' }}</strong>
                                    </a></li>
                                @endforeach
                            </ul>
                        @endif
                        @if($hidden->isNotEmpty())
                            @php($preview = $hidden->take(5)->map(fn($entry) => $entry->nama ?? 'Draf tanpa nama')->implode("\n"))
                            <a class="programme-calendar-more" href="{{ $dayUrl }}" data-calendar-overflow="{{ $hidden->count() }}" aria-label="{{ $hidden->count() }} lagi Program/ Aktiviti; lihat semua" title="{{ $preview.($hidden->count() > 5 ? "\n+".($hidden->count() - 5).' lagi' : '') }}">··· +{{ $hidden->count() }} lagi</a>
                        @endif
                    </div>
                @endif
            @endforeach
        </div>
        @if($undatedCount > 0)
            <p class="small programme-calendar-undated">{{ $undatedCount }} Program/ Aktiviti belum mempunyai Tarikh Mula. Lihat dalam <a href="{{ route('programs.index', [$bid->id] + $filters + $origin) }}">Senarai</a>.</p>
        @endif
    @endif
</section>
