<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerbitan_kadar_berkongsi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitaran_id')->constrained('kitarans')->restrictOnDelete();
            $table->string('keluarga', 30);
            $table->string('padanan');
            $table->text('kadar');
            $table->timestampTz('diterbitkan_pada', 6);
            $table->index(['kitaran_id', 'keluarga', 'padanan', 'id'], 'penerbitan_berkongsi_padanan');
        });
        DB::statement("ALTER TABLE penerbitan_kadar_berkongsi ADD CHECK (keluarga IN ('mystep', 'taska', 'raw', 'office', 'maintenance') AND kadar ~ '^[0-9]+[.][0-9]{2}$')");
        DB::statement('CREATE TRIGGER penerbitan_berkongsi_immutable BEFORE UPDATE OR DELETE OR TRUNCATE
            ON penerbitan_kadar_berkongsi FOR EACH STATEMENT EXECUTE FUNCTION abm_reject_audit_mutation()');
    }

    public function down(): void
    {
        Schema::dropIfExists('penerbitan_kadar_berkongsi');
    }
};
