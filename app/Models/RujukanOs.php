<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kod_objek', 'butiran_perbelanjaan', 'dikecualikan'])]
class RujukanOs extends Model
{
    public function anggaran(): HasMany
    {
        return $this->hasMany(Anggaran::class);
    }

    protected $table = 'rujukan_os';

    protected function casts(): array
    {
        return ['kod_objek' => 'string', 'dikecualikan' => 'boolean'];
    }

    public function pemetaan(): HasMany
    {
        return $this->hasMany(PemetaanOs::class);
    }

    public function tetapanAkses(): HasMany
    {
        return $this->hasMany(TetapanAksesPtj::class);
    }

    public function tetapanAksesTempat(): HasMany
    {
        return $this->hasMany(TetapanAksesTempatBertugas::class);
    }

    public function scopeDenganPenggunaan(Builder $query): Builder
    {
        return $query->withExists(['pemetaan', 'anggaran', 'tetapanAkses', 'tetapanAksesTempat'])
            ->selectRaw('EXISTS (SELECT 1 FROM program_aktiviti WHERE os_terpilih @> jsonb_build_array(rujukan_os.id)
                OR os_terpilih @> jsonb_build_array(rujukan_os.id::text)) AS program_exists');
    }

    public function sedangDigunakan(): bool
    {
        return $this->pemetaan_exists || $this->anggaran_exists || $this->tetapan_akses_exists || $this->tetapan_akses_tempat_exists || $this->program_exists;
    }

    public function adaKadarTerurus(): bool
    {
        return !$this->dikecualikan && $this->kod_objek === '21000'
            && in_array($this->butiran_perbelanjaan, [...\App\Services\DefinisiPerjalanan::LABELS, \App\Services\DefinisiPertukaran::LABEL], true);
    }

    public function label(): string { return $this->nama_paparan ?? $this->butiran_perbelanjaan; }

    public function semakanIdentiti(): string
    {
        return hash('sha256', json_encode([
            $this->id, $this->kod_objek, $this->butiran_perbelanjaan, $this->dikecualikan, $this->nama_paparan, $this->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR));
    }

    /** Reference eligibility only; grants no PTJ/user permission or wizard readiness. */
    public function scopeUntukPelaksanaan(Builder $query): Builder
    {
        return $query->where('dikecualikan', false);
    }
}
