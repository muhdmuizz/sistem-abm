<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('import_perbelanjaan_sejarah', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('nama_fail', 255);
            $table->string('helaian', 100);
            $table->string('sha256', 64);
            $table->string('cap_data', 64);
            $table->string('status', 16)->default('draf');
            $table->unsignedInteger('bil_baris');
            $table->unsignedInteger('bil_bukan_disember');
            $table->unsignedInteger('bil_ralat');
            $table->jsonb('ralat');
            $table->decimal('jumlah_belanja', 20, 2);
            $table->foreignId('diimport_oleh')->constrained('users')->restrictOnDelete();
            $table->foreignId('disahkan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('menggantikan_id')->nullable()->constrained('import_perbelanjaan_sejarah')->restrictOnDelete();
            $table->text('catatan_sumber');
            $table->text('alasan_pengesahan')->nullable();
            $table->timestampTz('disahkan_pada')->nullable();
            $table->timestampsTz();
            $table->index(['tahun', 'sha256']);
            $table->index(['tahun', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX sejarah_satu_disahkan ON import_perbelanjaan_sejarah (tahun) WHERE status = 'disahkan'");
        DB::statement("ALTER TABLE import_perbelanjaan_sejarah ADD CONSTRAINT sejarah_status CHECK (status IN ('draf', 'disahkan', 'diganti'))");
        Schema::create('butiran_perbelanjaan_sejarah', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('import_perbelanjaan_sejarah')->restrictOnDelete();
            $table->foreignId('aktiviti_kewangan_id')->constrained('aktiviti_kewangans')->restrictOnDelete();
            $table->foreignId('ptj_id')->constrained('ptjs')->restrictOnDelete();
            $table->string('program_asal', 255);
            $table->string('kod_ptj_asal', 8);
            $table->string('nama_ptj_asal', 255);
            $table->string('kod_aktiviti_asal', 6);
            $table->string('kod_objek', 5);
            $table->string('butiran_asal', 512);
            $table->unsignedInteger('baris_sumber');
            $table->decimal('peruntukan_kemaskini', 20, 2)->nullable();
            $table->decimal('baki_sebenar', 20, 2)->nullable();
            $table->decimal('belanja_bersih', 20, 2);
            $table->decimal('belanja_bulanan', 20, 2)->nullable();
            $table->unique(['import_id', 'aktiviti_kewangan_id', 'ptj_id', 'kod_aktiviti_asal', 'kod_objek'], 'sejarah_identiti_sumber');
            $table->index(['aktiviti_kewangan_id', 'ptj_id', 'kod_objek', 'import_id'], 'sejarah_skop_analisis');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('butiran_perbelanjaan_sejarah');
        Schema::dropIfExists('import_perbelanjaan_sejarah');
    }
};
