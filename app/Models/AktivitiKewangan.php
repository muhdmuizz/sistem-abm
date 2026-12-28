<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nama', 'singkatan'])]
class AktivitiKewangan extends Model
{
    /** Reference presentation follows the existing accounting families and their codes. */
    public function scopeSusunHierarki(Builder $query): Builder
    {
        $familyCode = KodAktiviti::query()->selectRaw('MIN(kod_aktiviti)')
            ->whereRaw('kod_aktivitis.aktiviti_kewangan_id = COALESCE(aktiviti_kewangans.aktiviti_induk_id, aktiviti_kewangans.kod_aktiviti_induk_id, aktiviti_kewangans.id)');
        $ownCode = KodAktiviti::query()->selectRaw('MIN(kod_aktiviti)')
            ->whereRaw('kod_aktivitis.aktiviti_kewangan_id = COALESCE(aktiviti_kewangans.kod_aktiviti_induk_id, aktiviti_kewangans.id)');

        return $query->orderBy($familyCode)
            ->orderByRaw('(aktiviti_kewangans.aktiviti_induk_id IS NOT NULL OR aktiviti_kewangans.kod_aktiviti_induk_id IS NOT NULL)')
            ->orderBy($ownCode)
            ->orderBy('aktiviti_kewangans.nama')->orderBy('aktiviti_kewangans.id');
    }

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

    /** Accounting reference identity only. Never use this for role or Bidaan scope. */
    public function idPemetaan(): int
    {
        return (int) ($this->kod_aktiviti_induk_id ?? $this->id);
    }

    public function kongsiKodAktiviti(): bool
    {
        return $this->kod_aktiviti_induk_id !== null;
    }

    public function kodAktivitiInduk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'kod_aktiviti_induk_id');
    }

    public function namaKanonikPemetaan(): string
    {
        return $this->kongsiKodAktiviti()
            ? $this->kodAktivitiInduk->namaKanonik()
            : $this->namaKanonik();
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
