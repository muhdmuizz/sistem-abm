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
    ];
    $isOs21000 = $detail['code'] === '21000';
    $excluded = ['definition', 'id', 'komponen_id'];
    if ($isOs21000) {
        $labels += ['claim' => 'Tuntutan', 'komponen' => 'Komponen Tuntutan'];
    } else {
        $excluded[] = 'komponen';
    }
    $visible = collect($fields)->except($excluded)
        ->filter(fn ($value) => is_scalar($value) && filled($value));
@endphp
@if($visible->isNotEmpty())
    <dl class="bid-context-facts">
        @foreach($visible as $key => $value)
            <div>
                <dt>{{ $labels[$key] ?? str($key)->replace('_', ' ')->title() }}</dt>
                <dd>{{ $isOs21000 ? \App\Services\LabelTuntutanOs21000::savedField($key, $value) : $value }}</dd>
            </div>
        @endforeach
    </dl>
@endif
@foreach(is_array($fields['komponen'] ?? null) ? $fields['komponen'] : [] as $component)
    <h3>Komponen {{ $loop->iteration }}</h3>
    @include('abm.review.snapshot-fields', ['fields' => $component])
@endforeach
