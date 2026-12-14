@extends('abm.layout')
@section('title', 'Cadangan Saya')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('content')
@include('abm.estimates.cadangan-context', ['title' => 'Cadangan Saya', 'tracking' => true])
@if($proposals->isEmpty())
    <p class="empty-state">Tiada cadangan anda bagi Anggaran ini.</p>
@else
    <div class="data-table proposal-list" role="region" aria-label="Senarai Cadangan Saya" tabindex="0">
        <table>
            <thead>
                <tr>
                    <th scope="col">{{ $os->kod_objek === '26000' ? 'Subkategori' : 'Kategori' }}</th>
                    <th scope="col">Nama Item</th>
                    <th scope="col" class="numeric">Harga Seunit Dicadangkan (RM)</th>
                    <th scope="col" class="numeric">Harga Seunit Diluluskan (RM)</th>
                    <th scope="col">Tarikh Cadangan</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($proposals as $item)
                    <tr>
                        <td data-label="{{ $os->kod_objek === '26000' ? 'Subkategori' : 'Kategori' }}">{{ $item->kategori }}</td>
                        <th scope="row" data-label="Nama Item">{{ $item->nama }}</th>
                        <td class="numeric" data-label="Harga Dicadangkan"><span><x-abm-money :amount="$item->kadar_cadangan" /></span></td>
                        <td class="numeric" data-label="Harga Diluluskan"><span>@if($item->kadar_diluluskan !== null)<x-abm-money :amount="$item->kadar_diluluskan" />@else — @endif</span></td>
                        <td data-label="Tarikh Cadangan"><time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->timezone('Asia/Kuala_Lumpur')->format('d/m/Y') }}</time></td>
                        <td data-label="Status"><div>
                            <x-abm-proposal-status :status="$item->status" />
                            @if(filled($item->catatan_keputusan))
                                <details class="proposal-remarks">
                                    <summary>Catatan Keputusan</summary>
                                    <x-abm-authored-note label="Catatan Keputusan" :message="$item->catatan_keputusan"
                                        :author="$item->penyemak?->name" :timestamp="$item->diputuskan_pada" />
                                </details>
                            @endif
                        </div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $proposals->links() }}
@endif
@endsection
