<?php

namespace App\Services;

use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Approved IPG payroll-only PTJ scope; never assigns accounts or creates bids. */
final class RujukanIpg
{
    public const CODE = '41220319';
    public const PARENT_PPD_CODE = '41621001';
    public const HISTORY_MAP = 'pemetaan_ptj_sejarah';
    public const NAME = "IPG Kampus Dato' Razali Ismail";
    public const ACTIVITY_CODE = '030101';
    public const OBJECTS = ['11000', '12000', '13000'];

    public static function isEarly(AktivitiKewangan $activity): bool
    {
        return !$activity->skopTerhad() && $activity->namaKanonik() === 'Pendidikan Awal';
    }

    public static function allowsActivity(?Ptj $ptj, AktivitiKewangan $activity): bool
    {
        return $ptj?->kategori !== 'IPG' || self::isEarly($activity);
    }

    public static function filterCatalogue($query, AktivitiKewangan $activity)
    {
        if (!self::isEarly($activity)) return $query->whereRaw('1 = 0');
        return $query->whereIn('kod_objek', self::OBJECTS)->whereHas('pemetaan', fn ($q) =>
            $q->where('aktiviti_kewangan_id', $activity->id)
                ->whereHas('kodAktiviti', fn ($k) => $k->where('kod_aktiviti', self::ACTIVITY_CODE)));
    }

    public static function allowsOs(?Ptj $ptj, AktivitiKewangan $activity, int $osId): bool
    {
        return $ptj?->kategori !== 'IPG' || self::filterCatalogue(RujukanOs::untukPelaksanaan()->whereKey($osId), $activity)->exists();
    }

    public static function allowsWorkplaceActivity(?TempatBertugas $place, AktivitiKewangan $activity): bool
    {
        return $place?->jenis !== 'ipg' || self::isEarly($activity);
    }

    public static function allowsWorkplaceOs(?TempatBertugas $place, AktivitiKewangan $activity, int $osId): bool
    {
        return $place?->jenis !== 'ipg' || self::filterCatalogue(RujukanOs::untukPelaksanaan()->whereKey($osId), $activity)->exists();
    }

    /** Select only appropriate cost centres for the combined PPD payroll workspace. */
    public static function payrollWorkplaces($query, AktivitiKewangan $activity)
    {
        return $query->where('jenis', '!=', 'sektor')->when(!self::isEarly($activity), fn ($q) => $q->where('jenis', '!=', 'ipg'));
    }

    /** Preserve original imported PTJ identity; only the operational destination changes. */
    public static function relocateOperationalWorkplace(): void
    {
        if (!Schema::hasTable(self::HISTORY_MAP)) return;
        $source = Ptj::where('kod_ptj', self::CODE)->first();
        if (!$source) return; // fresh migration before approved reference seeds
        DB::transaction(function () use ($source) {
            DB::select('select pg_advisory_xact_lock(41620101, 8010)');
            $source = Ptj::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $parent = Ptj::where('kod_ptj', self::PARENT_PPD_CODE)->where('kategori','PPD')->whereNull('nyahaktif_pada')->first();
            if (!$parent || $source->kategori !== 'IPG' || $source->namaKanonik() !== self::NAME) {
                throw new RuntimeException('Identiti IPG atau PPD Kuala Nerus tidak sepadan.');
            }
            $mapping = DB::table(self::HISTORY_MAP)->where('ptj_sumber_id',$source->id)->first();
            if ($mapping) {
                $place = TempatBertugas::whereKey($mapping->tempat_bertugas_id)->first();
                if ($mapping->ptj_pelaporan_id !== $parent->id || $place?->ptj_id !== $parent->id
                    || $place?->jenis !== 'ipg' || $place?->namaKanonik() !== self::NAME || $source->nyahaktif_pada === null) {
                    throw new RuntimeException('Pemetaan IPG terdahulu tidak sepadan; jangan gantikan identiti sedia ada.');
                }
                return;
            }
            foreach (['bidaan','users','penugasan_peranan','permohonan_pendaftaran'] as $table) {
                if (DB::table($table)->where('ptj_id',$source->id)->exists())
                    throw new RuntimeException('IPG mempunyai rekod penugasan atau Bidaan; penyelarasan manual diperlukan.');
            }
            $oldPlace = TempatBertugas::where('ptj_id',$source->id)->where('jenis','ipg')->first();
            if (!$oldPlace) $oldPlace = TempatBertugas::forceCreate(['ptj_id'=>$source->id,'jenis'=>'ipg','nama'=>self::NAME,'nama_kanonik'=>self::NAME]);
            if ($oldPlace->namaKanonik() !== self::NAME) throw new RuntimeException('Identiti Tempat Bertugas IPG tidak sepadan.');
            $place = TempatBertugas::where('ptj_id',$parent->id)->where('jenis','ipg')->first();
            if (!$place) $place = TempatBertugas::forceCreate(['ptj_id'=>$parent->id,'jenis'=>'ipg','nama'=>self::NAME,'nama_kanonik'=>self::NAME]);
            if ($place->namaKanonik() !== self::NAME || $place->nyahaktif_pada !== null) throw new RuntimeException('Tempat Bertugas IPG di PPD tidak sepadan.');
            DB::table(self::HISTORY_MAP)->insert(['ptj_sumber_id'=>$source->id,'ptj_pelaporan_id'=>$parent->id,
                'tempat_bertugas_id'=>$place->id,'created_at'=>now(),'updated_at'=>now()]);
            KitarHayatRujukanOrganisasi::rekodSumber('ptjs',[$source->id,$parent->id]);
            KitarHayatRujukanOrganisasi::rekodSumber('tempat_bertugas',[$oldPlace->id,$place->id]);
            foreach ([$oldPlace,$source] as $record) {
                if ($record->nyahaktif_pada === null) $record->forceFill(['nyahaktif_pada'=>now(),
                    'semakan_kitar_hayat'=>$record->semakan_kitar_hayat+1])->save();
            }
        });
    }

    /** Upgrade existing seeded installations only; fresh schemas use the normal reference seeders. */
    public static function upgradeExisting(): void
    {
        $early = AktivitiKewangan::where('nama_kanonik', 'Pendidikan Awal')->first();
        if (!$early) return;
        DB::transaction(function () use ($early) {
            $ptj = Ptj::firstOrNew(['kod_ptj' => self::CODE]);
            if ($ptj->exists && ($ptj->kategori !== 'IPG' || $ptj->namaKanonik() !== self::NAME)) {
                throw new RuntimeException('Identiti IPG sedia ada memerlukan penyelarasan manual.');
            }
            if (!$ptj->exists) $ptj->forceFill(['nama'=>self::NAME, 'nama_kanonik'=>self::NAME,
                'kategori'=>'IPG', 'daerah'=>'Kuala Nerus'])->save();
            $place = TempatBertugas::where('ptj_id',$ptj->id)->where('jenis','ipg')->first();
            if (!$place) $place = TempatBertugas::forceCreate(['ptj_id'=>$ptj->id,'jenis'=>'ipg',
                'nama'=>self::NAME,'nama_kanonik'=>self::NAME]);
            if ($place->namaKanonik() !== self::NAME) throw new RuntimeException('Tempat Bertugas IPG tidak sepadan.');
            KitarHayatRujukanOrganisasi::rekodSumber('ptjs',[$ptj->id]);
            KitarHayatRujukanOrganisasi::rekodSumber('tempat_bertugas',[$place->id]);
            foreach (AktivitiKewangan::whereNull('aktiviti_induk_id')->get() as $activity) {
                TetapanAksesPtj::firstOrCreate(['kategori_ptj'=>'IPG','ptj_id'=>null,
                    'aktiviti_kewangan_id'=>$activity->id,'rujukan_os_id'=>null], ['dibenarkan'=>self::isEarly($activity)]);
            }
            self::ensurePayrollDefaults(requireComplete: true);
        });
    }

    /** Idempotent, and does not overwrite a later deliberate Superadmin configuration. */
    public static function ensurePayrollDefaults(bool $requireComplete = false): void
    {
        if (!Schema::hasColumn('aktiviti_kewangans','aktiviti_induk_id')) return;
        $activity = AktivitiKewangan::where('nama_kanonik','Pendidikan Awal')->first();
        if (!$activity || !Ptj::where('kod_ptj',self::CODE)->where('kategori','IPG')->exists()) return;
        if (!TetapanAksesPtj::where('kategori_ptj','IPG')->where('aktiviti_kewangan_id',$activity->id)->whereNull('rujukan_os_id')->exists()) return;
        $refs = self::filterCatalogue(RujukanOs::untukPelaksanaan(), $activity)->orderBy('kod_objek')->get();
        if ($refs->isEmpty() && !$requireComplete) return; // OS seed may run later.
        if ($refs->pluck('kod_objek')->all() !== self::OBJECTS) throw new RuntimeException('Pemetaan trio gaji IPG tidak lengkap atau bertindih.');
        foreach ($refs as $os) {
            TetapanAksesPtj::firstOrCreate(['kategori_ptj'=>'IPG','ptj_id'=>null,
                'aktiviti_kewangan_id'=>$activity->id,'rujukan_os_id'=>$os->id],['dibenarkan'=>true]);
        }
    }
}
