<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerbitan_kadar_os29000_umum', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitaran_id')->constrained('kitarans')->restrictOnDelete();
            $table->char('padanan', 64);
            $table->string('label', 255);
            $table->text('kadar')->nullable();
            $table->timestampTz('diterbitkan_pada', 6);
            $table->index(['kitaran_id', 'id'], 'penerbitan_umum_kitaran');
        });
        DB::statement("ALTER TABLE penerbitan_kadar_os29000_umum ADD CHECK (kadar ~ '^[0-9]+[.][0-9]{2}$')");
        DB::statement('CREATE TRIGGER penerbitan_umum_immutable BEFORE UPDATE OR DELETE OR TRUNCATE
            ON penerbitan_kadar_os29000_umum FOR EACH STATEMENT EXECUTE FUNCTION abm_reject_audit_mutation()');
    }

    public function down(): void
    {
        Schema::dropIfExists('penerbitan_kadar_os29000_umum');
    }
};
