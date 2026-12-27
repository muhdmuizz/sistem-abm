<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permohonan_pendaftaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pemohon_id')->constrained('users')->restrictOnDelete();
            $table->string('peranan_pemohon');
            $table->string('nama');
            $table->string('email');
            $table->foreignId('ptj_id')->constrained('ptjs')->restrictOnDelete();
            $table->foreignId('aktiviti_kewangan_id')->constrained('aktiviti_kewangans')->restrictOnDelete();
            $table->unsignedBigInteger('tempat_bertugas_id');
            $table->foreign(['tempat_bertugas_id','ptj_id'], 'pendaftaran_workplace_parent_fk')
                ->references(['id','ptj_id'])->on('tempat_bertugas')->restrictOnDelete();
            $table->string('status')->default('menunggu');
            $table->foreignId('pelaku_keputusan_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('alasan_keputusan')->nullable();
            $table->timestampTz('diputuskan_pada')->nullable();
            $table->foreignId('pengguna_diluluskan_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('penugasan_diluluskan_id')->nullable();
            $table->timestampsTz();
            $table->index(['pemohon_id','status','id'], 'pendaftaran_pemohon_status_idx');
            $table->index(['status','id'], 'pendaftaran_status_idx');
        });
        DB::statement("ALTER TABLE permohonan_pendaftaran ADD CONSTRAINT pendaftaran_pemohon_role_ck CHECK (peranan_pemohon IN ('penyedia_bidaan','penolong_penyedia_bidaan'))");
        DB::statement("ALTER TABLE permohonan_pendaftaran ADD CONSTRAINT pendaftaran_email_ck CHECK (email = lower(btrim(email)) AND btrim(email) <> '' AND btrim(nama) <> '')");
        DB::statement(<<<'SQL'
ALTER TABLE permohonan_pendaftaran ADD CONSTRAINT pendaftaran_status_ck CHECK (
    (status = 'menunggu' AND pelaku_keputusan_id IS NULL AND diputuskan_pada IS NULL AND alasan_keputusan IS NULL AND pengguna_diluluskan_id IS NULL AND penugasan_diluluskan_id IS NULL)
 OR (status IN ('diluluskan','ditolak','ditarik_balik') AND pelaku_keputusan_id IS NOT NULL AND diputuskan_pada IS NOT NULL AND alasan_keputusan IS NOT NULL AND btrim(alasan_keputusan) <> ''
     AND ((status = 'diluluskan' AND pengguna_diluluskan_id IS NOT NULL AND penugasan_diluluskan_id IS NOT NULL) OR (status <> 'diluluskan' AND pengguna_diluluskan_id IS NULL AND penugasan_diluluskan_id IS NULL))
     AND (status <> 'ditarik_balik' OR pelaku_keputusan_id = pemohon_id))
)
SQL);
        // One pending nomination per normalized identity and exact assignment, even across requesters.
        DB::statement("CREATE UNIQUE INDEX pendaftaran_pending_identity_unique ON permohonan_pendaftaran (email, ptj_id, aktiviti_kewangan_id, tempat_bertugas_id) WHERE status = 'menunggu'");
    }

    public function down(): void
    {
        if (DB::table('permohonan_pendaftaran')->exists()) {
            throw new RuntimeException('Cannot remove registration request history.');
        }
        Schema::dropIfExists('permohonan_pendaftaran');
    }
};
