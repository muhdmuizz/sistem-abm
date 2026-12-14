<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE cadangan_item_anggaran DROP CONSTRAINT cadangan_item_anggaran_status_check');
        DB::statement("ALTER TABLE cadangan_item_anggaran ADD CONSTRAINT cadangan_item_anggaran_status_check CHECK (status IN ('menunggu', 'diluluskan', 'ditolak', 'ditarik_balik'))");
        DB::statement('DROP INDEX cadangan_item_aktif_unik');
        DB::statement("CREATE UNIQUE INDEX cadangan_item_aktif_unik ON cadangan_item_anggaran (kod_os, kategori, nama_normal) WHERE status IN ('menunggu', 'diluluskan')");
    }

    public function down(): void
    {
        if (DB::table('cadangan_item_anggaran')->where('status', 'ditarik_balik')->exists()) {
            throw new RuntimeException('The proposal withdrawal migration cannot be reverted while withdrawn proposals exist.');
        }

        DB::statement('ALTER TABLE cadangan_item_anggaran DROP CONSTRAINT cadangan_item_anggaran_status_check');
        DB::statement("ALTER TABLE cadangan_item_anggaran ADD CONSTRAINT cadangan_item_anggaran_status_check CHECK (status IN ('menunggu', 'diluluskan', 'ditolak'))");
        DB::statement('DROP INDEX cadangan_item_aktif_unik');
        DB::statement("CREATE UNIQUE INDEX cadangan_item_aktif_unik ON cadangan_item_anggaran (kod_os, kategori, nama_normal) WHERE status <> 'ditolak'");
    }
};
