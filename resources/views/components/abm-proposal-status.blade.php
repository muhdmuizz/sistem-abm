@props(['status'])
<span @class(['status-pill', 'positive' => $status === 'diluluskan', 'proposal-status-rejected' => $status === 'ditolak'])>
    {{ \App\Models\CadanganItemAnggaran::STATUS[$status] }}
</span>
