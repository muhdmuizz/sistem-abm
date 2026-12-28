<?php

use App\Services\RujukanTingkatanEnam;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aktiviti_kewangans', function (Blueprint $table) {
            $table->foreignId('kod_aktiviti_induk_id')->nullable()
                ->constrained('aktiviti_kewangans')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE aktiviti_kewangans ADD CONSTRAINT shared_activity_code_identity_check CHECK (
            kod_aktiviti_induk_id IS NULL OR (kod_aktiviti_induk_id <> id AND aktiviti_induk_id IS NULL
            AND nama_kanonik IS NOT NULL AND nama_kanonik='Pendidikan Menengah - Tingkatan Enam'))");
        DB::unprepared(<<<'SQL'
CREATE FUNCTION abm_shared_activity_code_guard() RETURNS trigger LANGUAGE plpgsql AS $abm$
BEGIN
    IF TG_TABLE_NAME='aktiviti_kewangans' THEN
        IF TG_OP='UPDATE' AND OLD.kod_aktiviti_induk_id IS DISTINCT FROM NEW.kod_aktiviti_induk_id THEN
            RAISE EXCEPTION 'Pautan Kod Aktiviti kanonik tidak boleh dipinda' USING ERRCODE='23514';
        END IF;
        IF NEW.kod_aktiviti_induk_id IS NOT NULL AND NOT EXISTS (
            SELECT 1 FROM aktiviti_kewangans a WHERE a.id=NEW.kod_aktiviti_induk_id
            AND a.nama_kanonik='Pendidikan Menengah' AND a.kod_aktiviti_induk_id IS NULL
            AND a.aktiviti_induk_id IS NULL
        ) THEN
            RAISE EXCEPTION 'Induk Kod Aktiviti tidak sah' USING ERRCODE='23514';
        END IF;
    ELSIF EXISTS (SELECT 1 FROM aktiviti_kewangans a WHERE a.id=NEW.aktiviti_kewangan_id AND a.kod_aktiviti_induk_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Kod dan pemetaan milik Aktiviti Kewangan kanonik' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$abm$;
CREATE TRIGGER abm_shared_activity_guard BEFORE INSERT OR UPDATE OF kod_aktiviti_induk_id ON aktiviti_kewangans FOR EACH ROW EXECUTE FUNCTION abm_shared_activity_code_guard();
CREATE TRIGGER abm_shared_code_guard BEFORE INSERT OR UPDATE OF aktiviti_kewangan_id ON kod_aktivitis FOR EACH ROW EXECUTE FUNCTION abm_shared_activity_code_guard();
CREATE TRIGGER abm_shared_mapping_guard BEFORE INSERT OR UPDATE OF aktiviti_kewangan_id ON pemetaan_os FOR EACH ROW EXECUTE FUNCTION abm_shared_activity_code_guard();
SQL);
        RujukanTingkatanEnam::ensure();
    }

    public function down(): void
    {
        if (DB::table('aktiviti_kewangans')->whereNotNull('kod_aktiviti_induk_id')->exists()) {
            throw new RuntimeException('Pautan Tingkatan Enam telah diwujudkan; gunakan pembetulan ke hadapan atau sandaran disahkan.');
        }
        DB::unprepared('DROP TRIGGER abm_shared_activity_guard ON aktiviti_kewangans; DROP TRIGGER abm_shared_code_guard ON kod_aktivitis; DROP TRIGGER abm_shared_mapping_guard ON pemetaan_os; DROP FUNCTION abm_shared_activity_code_guard();');
        DB::statement('ALTER TABLE aktiviti_kewangans DROP CONSTRAINT shared_activity_code_identity_check');
        Schema::table('aktiviti_kewangans',fn (Blueprint $table) => $table->dropConstrainedForeignId('kod_aktiviti_induk_id'));
    }
};
