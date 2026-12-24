<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['ptj_id', 'nama', 'jenis'])]
class TempatBertugas extends Model
{
    protected $table = 'tempat_bertugas';

    public function namaKanonik(): string
    {
        return $this->nama_kanonik ?? $this->nama;
    }

    public function labelJenis(): string
    {
        return match ($this->jenis) {
            'sektor' => 'Sektor',
            'sekolah_non_ptj' => 'Sekolah Bukan PTJ',
            'smk_ptj' => 'SMK PTJ',
            'ipg' => 'IPG',
            default => str($this->jenis)->replace('_', ' ')->title()->toString(),
        };
    }

    public function butiranAnggaran(): HasMany
    {
        return $this->hasMany(ButiranAnggaran::class);
    }

    public function ptj(): BelongsTo
    {
        return $this->belongsTo(Ptj::class);
    }

    /** Organisational references only; this scope grants no user permission. */
    public function scopeSektor(Builder $query): Builder
    {
        return $query->where('jenis', 'sektor');
    }
}
