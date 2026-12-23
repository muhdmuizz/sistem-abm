@extends('abm.layout')
@section('title', 'Cadangan Saya')
@section('cycle-context', 'Kitaran ABM '.$bid->kitaran->tahun)
@section('page-variant', 'index')
@section('content')
@include('abm.estimates.cadangan-context', ['title' => 'Cadangan Saya', 'tracking' => true])
@if(session('status'))<p class="notice success" role="status">{{ session('status') }}</p>@endif
@if(session('proposal-error'))<p class="notice error" role="alert">{{ session('proposal-error') }}</p>@endif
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
                    <th scope="col">Tindakan</th>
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
                        <td data-label="Tindakan">
                            @if(isset($inUse[$item->id]))
                                <span class="small">Digunakan dalam Anggaran</span>
                            @elseif($item->status === 'menunggu' && $item->penyemak_id === null && $item->diputuskan_pada === null)
                                <form method="post" action="{{ route('estimates.item-proposals.withdraw', [$bid->id, $estimate->id, $item->id]) }}"
                                    data-confirm="Padam cadangan ini?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="button danger" type="submit" aria-label="Padam {{ $item->nama }}"><x-abm-action-label icon="trash" :compact="true">Padam</x-abm-action-label></button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $proposals->links() }}
@endif
@endsection
