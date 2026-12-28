<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tetapan_akses_tempat_bertugas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tempat_bertugas_id')->constrained('tempat_bertugas')->restrictOnDelete();
            $table->foreignId('aktiviti_kewangan_id')->constrained('aktiviti_kewangans')->restrictOnDelete();
            $table->foreignId('rujukan_os_id')->nullable()->constrained('rujukan_os')->restrictOnDelete();
            $table->boolean('dibenarkan');
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX tetapan_akses_tempat_identity_unique ON tetapan_akses_tempat_bertugas (tempat_bertugas_id, aktiviti_kewangan_id, rujukan_os_id) NULLS NOT DISTINCT');
        DB::unprepared("CREATE TRIGGER abm_new_org_ref BEFORE INSERT OR UPDATE OF tempat_bertugas_id, aktiviti_kewangan_id ON tetapan_akses_tempat_bertugas
            FOR EACH ROW EXECUTE FUNCTION abm_guard_new_organisation_reference('tempat_bertugas_id', 'tempat_bertugas', 'aktiviti_kewangan_id', 'aktiviti_kewangans')");
    }

    public function down(): void
    {
        // Do not silently erase administrator decisions during a downgrade.
        if (DB::table('tetapan_akses_tempat_bertugas')->exists()) {
            throw new RuntimeException('Tetapan Tempat Bertugas masih wujud; eksport dan semak sebelum undur migrasi.');
        }
        Schema::dropIfExists('tetapan_akses_tempat_bertugas');
    }
};
