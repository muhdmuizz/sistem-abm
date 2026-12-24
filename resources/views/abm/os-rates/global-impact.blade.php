<div class="data-table proposal-list global-rate-impact" role="region" aria-label="Rumusan Impak Kitaran" tabindex="0">
    <table>
        <thead><tr><th scope="col">Kitaran ABM</th><th scope="col">Status Fasa</th><th scope="col" class="numeric">Bil. Bidaan</th><th scope="col" class="numeric">Sebelum (RM)</th><th scope="col" class="numeric">Selepas (RM)</th><th scope="col" class="numeric">Beza (RM)</th></tr></thead>
        <tbody>
            @forelse($result['cycles'] as $cycleImpact)
                <tr>
                    <th scope="row" data-label="Kitaran ABM">{{ $cycleImpact['tahun'] }}</th>
                    <td data-label="Status Fasa">{{ $cycleImpact['active'] ? 'Aktif' : 'Akan Datang' }}</td>
                    <td class="numeric" data-label="Bil. Bidaan">{{ $cycleImpact['bids'] }}</td>
                    <td class="numeric" data-label="Sebelum (RM)"><x-abm-money :amount="$cycleImpact['old']"/></td>
                    <td class="numeric" data-label="Selepas (RM)"><x-abm-money :amount="$cycleImpact['new']"/></td>
                    <td class="numeric" data-label="Beza (RM)"><x-abm-money :amount="$cycleImpact['delta']"/></td>
                </tr>
            @empty
                <tr><td colspan="6" class="table-empty">Tiada Kitaran terlibat. Rujukan baharu tersedia untuk Kitaran akan datang.</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><th scope="row" colspan="3">Jumlah Impak</th><td class="numeric" data-label="Sebelum (RM)"><x-abm-money :amount="$result['totals']['old']"/></td><td class="numeric" data-label="Selepas (RM)"><x-abm-money :amount="$result['totals']['new']"/></td><td class="numeric" data-label="Beza (RM)"><x-abm-money :amount="$result['totals']['delta']"/></td></tr></tfoot>
    </table>
</div>