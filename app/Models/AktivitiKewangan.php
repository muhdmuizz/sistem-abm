<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'singkatan'])]
class AktivitiKewangan extends Model
{
    public function skopTerhad(): bool
    {
        return $this->tempat_bertugas_terhad_id !== null;
    }

    public function penggunaDalamSkop(User $user): bool
    {
        return !$this->skopTerhad() || ($user->ptj_id === $this->ptj_terhad_id
            && $user->tempat_bertugas_id === $this->tempat_bertugas_terhad_id);
    }

    public function membenarkanPtj(int $ptjId): bool
    {
        return !$this->skopTerhad() || $this->ptj_terhad_id === $ptjId;
    }

    public function membenarkanTempat(?int $workplaceId): bool
    {
        return !$this->skopTerhad() || $workplaceId === null || $workplaceId === $this->tempat_bertugas_terhad_id;
    }

    public function kodIndukTerhad(): ?string
    {
        return $this->skopTerhad() ? \App\Services\RujukanPusatKokurikulum::CODE : null;
    }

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
