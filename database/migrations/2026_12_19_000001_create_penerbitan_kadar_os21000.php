<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerbitan_kadar_os21000', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitaran_id')->constrained('kitarans')->restrictOnDelete();
            $table->string('padanan');
            $table->text('kadar');
            $table->timestampTz('diterbitkan_pada', 6);
            $table->index(['kitaran_id', 'padanan', 'id'], 'penerbitan_os21000_kitaran_padanan');
        });
        DB::statement("ALTER TABLE penerbitan_kadar_os21000 ADD CHECK (kadar ~ '^[0-9]+[.][0-9]{2}$')");
        DB::statement('CREATE TRIGGER penerbitan_os21000_immutable BEFORE UPDATE OR DELETE OR TRUNCATE
            ON penerbitan_kadar_os21000 FOR EACH STATEMENT EXECUTE FUNCTION abm_reject_audit_mutation()');
        Schema::table('penghantaran_bidaan', function (Blueprint $table) {
            $table->foreignId('penerbitan_kadar_os21000_id')->nullable()
                ->constrained('penerbitan_kadar_os21000')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('penghantaran_bidaan', fn (Blueprint $table) => $table->dropConstrainedForeignId('penerbitan_kadar_os21000_id'));
        Schema::dropIfExists('penerbitan_kadar_os21000');
    }
};
