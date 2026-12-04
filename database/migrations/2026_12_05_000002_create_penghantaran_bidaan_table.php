<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penghantaran_bidaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bidaan_id')->constrained('bidaan')->restrictOnDelete();
            $table->foreignId('penghantar_id')->constrained('users')->restrictOnDelete();
            $table->bigInteger('versi');
            $table->timestampTz('dihantar_pada');
            $table->longText('snapshot');
            $table->unique(['bidaan_id', 'versi']);
        });
        DB::statement('ALTER TABLE penghantaran_bidaan ADD CHECK (versi > 0)');
        DB::unprepared("CREATE FUNCTION abm_reject_submission_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN RAISE EXCEPTION 'Submission snapshot is immutable'; END; \$\$");
        DB::statement('CREATE TRIGGER penghantaran_bidaan_immutable BEFORE UPDATE OR DELETE OR TRUNCATE
            ON penghantaran_bidaan FOR EACH STATEMENT EXECUTE FUNCTION abm_reject_submission_mutation()');
    }

    public function down(): void
    {
        Schema::dropIfExists('penghantaran_bidaan');
        DB::statement('DROP FUNCTION IF EXISTS abm_reject_submission_mutation()');
    }
};
