<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PermohonanPendaftaran extends Model
{
    protected $table = 'permohonan_pendaftaran';
    protected $guarded = ['*'];

    public const LABELS = [
        'menunggu' => 'Menunggu Kelulusan', 'diluluskan' => 'Diluluskan',
        'ditolak' => 'Ditolak', 'ditarik_balik' => 'Ditarik Balik',
    ];

    public function pemohon(): BelongsTo { return $this->belongsTo(User::class, 'pemohon_id'); }
    public function pelakuKeputusan(): BelongsTo { return $this->belongsTo(User::class, 'pelaku_keputusan_id'); }
    public function ptj(): BelongsTo { return $this->belongsTo(Ptj::class); }
    public function aktivitiKewangan(): BelongsTo { return $this->belongsTo(AktivitiKewangan::class); }
    public function tempatBertugas(): BelongsTo { return $this->belongsTo(TempatBertugas::class); }
    protected function casts(): array { return ['diputuskan_pada'=>'datetime']; }
}
