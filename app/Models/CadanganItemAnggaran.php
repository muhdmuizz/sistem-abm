<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CadanganItemAnggaran extends Model
{
    protected $table = 'cadangan_item_anggaran';

    public const RAW_MATERIAL_CATEGORY = 'Bukan Pukal';

    public const STATUS = [
        'menunggu' => 'Menunggu Semakan',
        'diluluskan' => 'Diluluskan',
        'ditolak' => 'Ditolak',
        'ditarik_balik' => 'Ditarik Balik',
    ];

    public function subkategoriCadangan(): ?string
    {
        return $this->kod_os === '26000' ? $this->kategori : null;
    }

    public function kategoriCadangan(): string
    {
        return $this->kod_os === '26000' ? self::RAW_MATERIAL_CATEGORY : $this->kategori;
    }

    public function pemohon()
    {
        return $this->belongsTo(User::class, 'pemohon_id');
    }

    public function penyemak()
    {
        return $this->belongsTo(User::class, 'penyemak_id');
    }

    public function ptj()
    {
        return $this->belongsTo(Ptj::class);
    }

    public function anggaran(): BelongsTo
    {
        return $this->belongsTo(Anggaran::class);
    }
}
