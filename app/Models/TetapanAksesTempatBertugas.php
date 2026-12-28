<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tempat_bertugas_id', 'aktiviti_kewangan_id', 'rujukan_os_id', 'dibenarkan'])]
class TetapanAksesTempatBertugas extends Model
{
    protected $table = 'tetapan_akses_tempat_bertugas';

    protected function casts(): array
    {
        return ['dibenarkan' => 'boolean'];
    }
}
