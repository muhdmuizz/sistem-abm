<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'singkatan'])]
class AktivitiKewangan extends Model
{
    public function namaKanonik(): string
    {
        return $this->nama_kanonik ?? $this->nama;
    }

    public function ialahPpnKanonik(): bool
    {
        $singkatan = $this->nama_kanonik === null ? $this->singkatan : $this->singkatan_kanonik;

        return $singkatan === 'PPN' || $this->namaKanonik() === 'Pengurusan Pentadbiran Negeri';
    }

    public function bidaan(): HasMany
    {
        return $this->hasMany(Bidaan::class);
    }

    public function kodAktiviti(): HasMany
    {
        return $this->hasMany(KodAktiviti::class);
    }
}
