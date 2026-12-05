<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('keputusan_bidaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penghantaran_id')->constrained('penghantaran_bidaan')->restrictOnDelete();
            $table->foreignId('pelaku_id')->constrained('users')->restrictOnDelete();
            $table->string('tindakan', 24);
            $table->text('alasan')->nullable();
            $table->timestampTz('berlaku_pada');
            $table->unique(['penghantaran_id', 'tindakan']);
        });
        Schema::create('thread_semakan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penghantaran_id')->constrained('penghantaran_bidaan')->restrictOnDelete();
            $table->unsignedBigInteger('anggaran_id')->nullable();
            $table->unsignedBigInteger('butiran_id')->nullable();
            $table->unsignedBigInteger('tempat_bertugas_id')->nullable();
            $table->boolean('terbuka')->default(true);
            $table->index(['penghantaran_id', 'terbuka', 'id']);
            $table->index(['penghantaran_id', 'anggaran_id', 'butiran_id']);
        });
        Schema::create('catatan_semakan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('thread_semakan')->restrictOnDelete();
            $table->foreignId('penghantaran_id')->constrained('penghantaran_bidaan')->restrictOnDelete();
            $table->foreignId('pelaku_id')->constrained('users')->restrictOnDelete();
            $table->string('nama_pelaku');
            $table->string('peranan', 32);
            $table->string('tindakan', 24);
            $table->text('mesej')->nullable();
            $table->timestampTz('berlaku_pada');
            $table->index(['thread_id', 'id']);
        });
        foreach (['keputusan_bidaan', 'catatan_semakan'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE OR TRUNCATE
                ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION abm_reject_submission_mutation()");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('catatan_semakan');
        Schema::dropIfExists('thread_semakan');
        Schema::dropIfExists('keputusan_bidaan');
    }
};
