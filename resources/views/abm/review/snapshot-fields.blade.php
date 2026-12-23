@php
    $labels = [
        'tujuan' => 'Program / Aktiviti / Tujuan',
        'kategori1' => 'Kategori 1',
        'kategori2' => 'Kategori 2',
        'kategori3' => 'Kategori 3',
        'jam' => 'Jam Sehari',
        'bil_hari' => $detail['code'] === '14000' ? 'Hari Setiap Kejadian' : 'Bilangan Hari / Malam',
        'kekerapan' => $detail['code'] === '14000' && ! filled($fields['bil_hari'] ?? null)
            ? 'Bil. Hari Sebulan' : 'Kekerapan',
        'bil_hari_sebulan' => 'Bil. Hari Sebulan',
        'bil_bulan' => 'Bilangan Bulan',
        'kadar' => 'Kadar (RM)', 'kadar_sejam' => 'Kadar Sejam (RM)', 'kadar_bulanan' => 'Kadar Bulanan (RM)',
        'amaun' => 'Amaun (RM)', 'jumlah' => 'Jumlah', 'bil_unit' => 'Bilangan Unit',
        'tarikh_mula' => 'Tarikh Mula', 'tarikh_tamat' => 'Tarikh Tamat',
        'nama' => 'Nama', 'jawatan' => 'Jawatan', 'gred' => 'Gred', 'jarak' => 'Jarak',
    ];
    $isOs21000 = $detail['code'] === '21000';
    $excluded = ['definition', 'id', 'komponen_id'];
    if ($isOs21000) {
        $labels += ['claim' => 'Tuntutan', 'komponen' => 'Komponen Tuntutan'];
    } else {
        $excluded[] = 'komponen';
    }
    $moneyKeys = ['kadar', 'kadar_sejam', 'kadar_bulanan', 'amaun'];
    $numericKeys = ['jam','bil_hari','kekerapan','bil_hari_sebulan','bil_bulan','bil_unit','jarak'];
    $visible = collect($fields)->except($excluded)
        ->filter(fn ($value) => is_scalar($value) && filled($value));
@endphp
@if($visible->isNotEmpty())
    <dl class="bid-context-facts">
        @foreach($visible as $key => $value)
            <div>
                <dt>{{ $labels[$key] ?? str($key)->replace('_', ' ')->title() }}</dt>
                <dd @class(['review-numeric' => in_array($key, $moneyKeys, true) || in_array($key, $numericKeys, true)])>
                    @if(in_array($key, $moneyKeys, true) && preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D', (string) $value))
                        <x-abm-money :amount="$value" />
                        @if(preg_match('/\.[0-9]{2}[0-9]*[1-9][0-9]*$/D', (string) $value))
                            <span class="small review-exact-value">Nilai tepat: {{ $value }}</span>
                        @endif
                    @elseif(in_array($key, ['tarikh_mula','tarikh_tamat'], true) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', (string) $value))
                        {{ substr($value, 8, 2).'/'.substr($value, 5, 2).'/'.substr($value, 0, 4) }}
                    @else
                        {{ $isOs21000 ? \App\Services\LabelTuntutanOs21000::savedField($key, $value) : $value }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
@foreach(is_array($fields['komponen'] ?? null) ? $fields['komponen'] : [] as $component)
    <h3>Komponen {{ $loop->iteration }}</h3>
    @include('abm.review.snapshot-fields', ['fields' => $component])
@endforeach
