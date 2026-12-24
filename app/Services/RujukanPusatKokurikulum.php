<?php

namespace App\Services;

use App\Models\AktivitiKewangan;
use App\Models\KodAktiviti;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** One explicit PPN exception. No user is assigned and no bid is activated by bootstrap. */
final class RujukanPusatKokurikulum
{
    public const CODE = '010802';
    public const NAME = 'Pusat Kokurikulum';
    public const WORKPLACE = 'Pusat Kokurikulum Negeri';
    public const OBJECTS = ['11000','12000','13000','21000','26000','27000','28000','29000'];

    public static function ensure(): void
    {
        if (!Schema::hasColumn('aktiviti_kewangans', 'aktiviti_induk_id')) return;

        DB::transaction(function () {
            $parent = AktivitiKewangan::where('nama_kanonik', 'Pengurusan Pentadbiran Negeri')->first();
            $ptj = Ptj::where('kod_ptj','41620101')->first();
            if (!$parent || !$ptj) return; // Fresh schema: wait for approved base seeders.
            $place = TempatBertugas::where('ptj_id',$ptj->id)->where('nama_kanonik', self::WORKPLACE)->first();
            $baseCode = KodAktiviti::where('kod_aktiviti','010801')->where('aktiviti_kewangan_id',$parent->id)->first();
            if (!$place || !$baseCode) return;
            $source = PemetaanOs::untukPelaksanaan()->with('rujukanOs')
                ->where('aktiviti_kewangan_id',$parent->id)->where('kod_aktiviti_id',$baseCode->id)
                ->get()->filter(fn ($m) => in_array($m->rujukanOs->kod_objek,self::OBJECTS,true))->values();
            // Base OS seeding may not yet have happened. Fail closed for incomplete/ambiguous source.
            if ($source->isEmpty()) return;
            if ($source->count() !== count(self::OBJECTS)
                || $source->pluck('rujukanOs.kod_objek')->sort()->values()->all() !== self::OBJECTS) {
                throw new RuntimeException('Pemetaan lapan OS Pusat Kokurikulum tidak lengkap atau bertindih.');
            }
            $scope = AktivitiKewangan::where('aktiviti_induk_id',$parent->id)
                ->where('tempat_bertugas_terhad_id',$place->id)->first();
            $newScope = !$scope;
            if (!$scope) {
                if (AktivitiKewangan::where('nama_kanonik', self::NAME)->orWhere('nama', 'PPN - '.self::NAME)->exists()
                    || KodAktiviti::where('kod_aktiviti',self::CODE)->exists()) {
                    throw new RuntimeException('Rujukan 010802 sedia ada memerlukan penyelarasan manual; tiada perubahan dibuat.');
                }
                $scope = new AktivitiKewangan;
                $scope->forceFill(['nama'=>'PPN - '.self::NAME, 'nama_kanonik'=>self::NAME,
                    'singkatan'=>'PK', 'singkatan_kanonik'=>'PK', 'aktiviti_induk_id'=>$parent->id,
                    'ptj_terhad_id'=>$ptj->id,'tempat_bertugas_terhad_id'=>$place->id])->save();
            }
            if ($scope->ptj_terhad_id !== $ptj->id) throw new RuntimeException('PTJ Pusat Kokurikulum tidak sepadan.');
            $code = KodAktiviti::firstOrCreate(['kod_aktiviti'=>self::CODE], ['aktiviti_kewangan_id'=>$scope->id]);
            if ($code->aktiviti_kewangan_id !== $scope->id) throw new RuntimeException('Kod 010802 mempunyai induk yang tidak sah.');
            foreach ($source as $mapping) {
                PemetaanOs::firstOrCreate(['aktiviti_kewangan_id'=>$scope->id,'kod_aktiviti_id'=>$code->id,
                    'rujukan_os_id'=>$mapping->rujukan_os_id],['singkatan_sumber'=>'PPN',
                    'butiran_asal'=>$mapping->butiran_asal,'status_sumber'=>'Eligible reference']);
            }
            if (PemetaanOs::where('aktiviti_kewangan_id',$scope->id)->count() !== count(self::OBJECTS))
                throw new RuntimeException('Pemetaan tambahan Pusat Kokurikulum memerlukan keputusan berasingan.');
            // Individual JPNT access only; no category or role grant. Superadmin can disable/re-enable.
            $identity = ['ptj_id'=>$ptj->id,'kategori_ptj'=>null,'aktiviti_kewangan_id'=>$scope->id];
            if ($newScope) {
                TetapanAksesPtj::firstOrCreate($identity+['rujukan_os_id'=>null],['dibenarkan'=>true]);
                foreach ($source as $mapping) {
                    TetapanAksesPtj::firstOrCreate($identity+['rujukan_os_id'=>$mapping->rujukan_os_id],['dibenarkan'=>true]);
                }
            }
            KitarHayatRujukanOrganisasi::rekodSumber('aktiviti_kewangans',[$scope->id]);
            KitarHayatRujukanOrganisasi::rekodSumber('tempat_bertugas',[$place->id]);
        });
    }
}
