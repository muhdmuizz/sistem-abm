<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kod_ptj', 'nama', 'kategori', 'daerah'])]
class Ptj extends Model
{
    /** Approved organisational presentation hierarchy; not an access grant. */
    public const CATEGORY_ORDER = ['JPNT', 'PPD', 'SMK PTJ', 'IPG'];

    public function scopeSusunHierarki(Builder $query): Builder
    {
        $case = 'CASE ptjs.kategori';
        foreach (self::CATEGORY_ORDER as $index => $_) $case .= ' WHEN ? THEN '.$index;
        $case .= ' ELSE '.count(self::CATEGORY_ORDER).' END';
        return $query->orderByRaw($case, self::CATEGORY_ORDER)
            ->orderByRaw('lower(ptjs.nama)')->orderBy('ptjs.kod_ptj')->orderBy('ptjs.id');
    }

    /** Historical source PTJs stay in reference/import data, not active ABM preparation. */
    public function scopeUntukBidaan(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from(\App\Services\RujukanIpg::HISTORY_MAP)
            ->whereColumn('ptj_sumber_id', 'ptjs.id'));
    }

    public function hierarchyKey(): array
    {
        $rank = array_search($this->kategori, self::CATEGORY_ORDER, true);
        return [$rank === false ? count(self::CATEGORY_ORDER) : $rank, mb_strtolower($this->nama), $this->kod_ptj, $this->id];
    }

    public function namaKanonik(): string
    {
        return $this->nama_kanonik ?? $this->nama;
    }

    public function bidaan(): HasMany
    {
        return $this->hasMany(Bidaan::class);
    }

    public function tempatBertugas(): HasMany
    {
        return $this->hasMany(TempatBertugas::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kod_ptj' => 'string',
        ];
    }
}
