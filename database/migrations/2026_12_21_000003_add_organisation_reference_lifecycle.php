<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SOURCES = ['ptjs', 'aktiviti_kewangans', 'tempat_bertugas'];

    // Only new operational associations. Historical snapshots and audit inserts stay readable.
    private const LINKS = [
        'bidaan' => ['ptj_id' => 'ptjs', 'aktiviti_kewangan_id' => 'aktiviti_kewangans'],
        'users' => ['ptj_id' => 'ptjs', 'tempat_bertugas_id' => 'tempat_bertugas'],
        'penugasan_peranan' => ['ptj_id' => 'ptjs', 'aktiviti_kewangan_id' => 'aktiviti_kewangans', 'tempat_bertugas_id' => 'tempat_bertugas'],
        'tempat_bertugas' => ['ptj_id' => 'ptjs'],
        'skop_fasa' => ['ptj_id' => 'ptjs', 'aktiviti_kewangan_id' => 'aktiviti_kewangans'],
        'tetapan_akses_ptj' => ['ptj_id' => 'ptjs', 'aktiviti_kewangan_id' => 'aktiviti_kewangans'],
        'kod_aktivitis' => ['aktiviti_kewangan_id' => 'aktiviti_kewangans'],
        'pemetaan_os' => ['aktiviti_kewangan_id' => 'aktiviti_kewangans'],
        'program_aktiviti' => ['tempat_bertugas_id' => 'tempat_bertugas'],
        'butiran_anggaran' => ['tempat_bertugas_id' => 'tempat_bertugas'],
    ];

    public function up(): void
    {
        Schema::create('penggunaan_rujukan_organisasi', function (Blueprint $table) {
            $table->string('jadual', 32);
            $table->unsignedBigInteger('rujukan_id');
            $table->primary(['jadual', 'rujukan_id'], 'penggunaan_rujukan_organisasi_pk');
        });
        foreach (self::SOURCES as $table) {
            Schema::table($table, function (Blueprint $schema) {
                $schema->timestampTz('nyahaktif_pada')->nullable();
                $schema->unsignedBigInteger('semakan_kitar_hayat')->default(0);
            });
            // Legacy history is not exhaustive. Protect baseline records rather than assume they were never used.
            DB::statement("insert into penggunaan_rujukan_organisasi (jadual, rujukan_id) select ?, id from {$table}", [$table]);
        }

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION abm_guard_new_organisation_reference() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    pos integer := 0;
    field text;
    source text;
    key_value bigint;
    inactive timestamptz;
BEGIN
    WHILE pos < TG_NARGS LOOP
        field := TG_ARGV[pos];
        source := TG_ARGV[pos + 1];
        pos := pos + 2;
        key_value := (to_jsonb(NEW)->>field)::bigint;
        IF key_value IS NULL THEN CONTINUE; END IF;
        IF TG_OP = 'UPDATE' AND (to_jsonb(OLD)->>field) IS NOT DISTINCT FROM (to_jsonb(NEW)->>field) THEN
            CONTINUE;
        END IF;

        -- Lock the reference until the new relationship commits, serialising against inactivation.
        EXECUTE format('SELECT nyahaktif_pada FROM %I.%I WHERE id = $1 FOR SHARE', TG_TABLE_SCHEMA, source)
            INTO inactive USING key_value;
        IF inactive IS NOT NULL THEN
            RAISE EXCEPTION 'Rujukan organisasi tidak aktif untuk pilihan baharu.'
                USING ERRCODE = '23514', CONSTRAINT = 'abm_organisation_reference_active';
        END IF;
        EXECUTE format('INSERT INTO %I.penggunaan_rujukan_organisasi (jadual, rujukan_id) VALUES ($1, $2) ON CONFLICT DO NOTHING', TG_TABLE_SCHEMA)
            USING source, key_value;
    END LOOP;
    RETURN NEW;
END;
$$
SQL);
        foreach (self::LINKS as $table => $links) {
            $args = [];
            foreach ($links as $column => $target) {
                $args[] = "'{$column}', '{$target}'";
            }
            $columns = implode(', ', array_keys($links));
            $parameters = implode(', ', $args);
            DB::unprepared("CREATE TRIGGER abm_new_org_ref BEFORE INSERT OR UPDATE OF {$columns} ON {$table}
                FOR EACH ROW EXECUTE FUNCTION abm_guard_new_organisation_reference({$parameters})");
        }
    }

    public function down(): void
    {
        foreach (self::LINKS as $table => $links) {
            DB::unprepared("DROP TRIGGER abm_new_org_ref ON {$table}");
        }
        DB::unprepared('DROP FUNCTION abm_guard_new_organisation_reference()');
        foreach (self::SOURCES as $table) {
            Schema::table($table, fn (Blueprint $schema) => $schema->dropColumn(['nyahaktif_pada', 'semakan_kitar_hayat']));
        }
        Schema::drop('penggunaan_rujukan_organisasi');
    }
};
