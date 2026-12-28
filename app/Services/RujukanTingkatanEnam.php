<?php

namespace App\Services;

use App\Models\AktivitiKewangan;
use App\Models\PemetaanOs;
use App\Models\TetapanAksesPtj;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Separate bidding identity; the accounting reference catalogue remains canonical. */
final class RujukanTingkatanEnam
{
    public const NAME = 'Pendidikan Menengah - Tingkatan Enam';
    public const PARENT = 'Pendidikan Menengah';

    public static function ensure(): void
    {
        if (!Schema::hasColumn('aktiviti_kewangans', 'kod_aktiviti_induk_id')) return;
        DB::transaction(function (): void {
            DB::select('select pg_advisory_xact_lock(41620101, 8010)');
            $parent = AktivitiKewangan::where('nama_kanonik',self::PARENT)->first();
            if (!$parent || !PemetaanOs::untukPelaksanaan()->where('aktiviti_kewangan_id',$parent->id)->exists()) return;
            $settings = TetapanAksesPtj::where('aktiviti_kewangan_id',$parent->id)->get();
            if ($settings->whereNull('ptj_id')->whereNull('rujukan_os_id')->count() < 4) return;
            $child = AktivitiKewangan::where('nama_kanonik',self::NAME)->first();
            if ($child) {
                if ($child->kod_aktiviti_induk_id !== $parent->id || $child->skopTerhad()) {
                    throw new RuntimeException('Identiti Tingkatan Enam memerlukan penyelarasan manual.');
                }
                return; // Never overwrite later independent access settings.
            }
            if (AktivitiKewangan::where('nama',self::NAME)->exists()) {
                throw new RuntimeException('Nama Tingkatan Enam bertindih dengan rekod sedia ada.');
            }
            $child = AktivitiKewangan::forceCreate([
                'nama'=>self::NAME, 'nama_kanonik'=>self::NAME, 'singkatan'=>'T6',
                'singkatan_kanonik'=>'T6', 'kod_aktiviti_induk_id'=>$parent->id,
            ]);
            foreach ($settings as $setting) {
                // Initial eligibility follows existing Pendidikan Menengah PTJ/OS policy.
                // No user assignment, bid or estimate is created.
                TetapanAksesPtj::create([
                    'kategori_ptj'=>$setting->kategori_ptj, 'ptj_id'=>$setting->ptj_id,
                    'aktiviti_kewangan_id'=>$child->id, 'rujukan_os_id'=>$setting->rujukan_os_id,
                    'dibenarkan'=>$setting->dibenarkan,
                ]);
            }
            KitarHayatRujukanOrganisasi::rekodSumber('aktiviti_kewangans',[$child->id]);
        });
    }
}
