<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hasil_gaji_anggaran', function (Blueprint $table) {
            $table->foreignId('anggaran_id')->primary()->constrained('anggaran')->restrictOnDelete();
            $table->bigInteger('semakan_draf');
        });

        DB::statement('ALTER TABLE hasil_gaji_anggaran ADD COLUMN amaun numeric');
        DB::statement("ALTER TABLE hasil_gaji_anggaran ADD CONSTRAINT hasil_gaji_valid_check
            CHECK (semakan_draf > 0 AND (amaun IS NULL OR
                (amaun >= 0 AND amaun NOT IN ('NaN'::numeric, 'Infinity'::numeric, '-Infinity'::numeric))))");
    }

    public function down(): void
    {
        Schema::dropIfExists('hasil_gaji_anggaran');
    }
};
