<?php

use App\Services\RujukanPusatKokurikulum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aktiviti_kewangans', function (Blueprint $table) {
            $table->foreignId('aktiviti_induk_id')->nullable()->constrained('aktiviti_kewangans')->restrictOnDelete();
            $table->foreignId('ptj_terhad_id')->nullable()->constrained('ptjs')->restrictOnDelete();
            $table->unsignedBigInteger('tempat_bertugas_terhad_id')->nullable();
            $table->foreign(['tempat_bertugas_terhad_id', 'ptj_terhad_id'], 'aktiviti_terhad_workplace_parent_fk')
                ->references(['id', 'ptj_id'])->on('tempat_bertugas')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE aktiviti_kewangans ADD CONSTRAINT aktiviti_terhad_scope_check CHECK (
            (aktiviti_induk_id IS NULL AND ptj_terhad_id IS NULL AND tempat_bertugas_terhad_id IS NULL)
            OR (aktiviti_induk_id IS NOT NULL AND aktiviti_induk_id <> id AND ptj_terhad_id IS NOT NULL AND tempat_bertugas_terhad_id IS NOT NULL)
        )');

        // Defence in depth: storage cannot admit a different PTJ, workplace, or unmapped OS.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION abm_restricted_bid_scope() RETURNS trigger LANGUAGE plpgsql AS $abm_scope$
DECLARE a record;
BEGIN
    IF TG_TABLE_NAME = 'bidaan' THEN
        SELECT * INTO a FROM aktiviti_kewangans WHERE id = NEW.aktiviti_kewangan_id;
        IF a.ptj_terhad_id IS NOT NULL AND NEW.ptj_id <> a.ptj_terhad_id THEN
            RAISE EXCEPTION 'PTJ di luar skop Bidaan terhad' USING ERRCODE='23514';
        END IF;
    ELSIF TG_TABLE_NAME = 'anggaran' THEN
        SELECT ak.* INTO a FROM aktiviti_kewangans ak JOIN bidaan b ON b.aktiviti_kewangan_id=ak.id WHERE b.id=NEW.bidaan_id;
        IF a.ptj_terhad_id IS NOT NULL AND NOT EXISTS (
            SELECT 1 FROM pemetaan_os p JOIN kod_aktivitis k ON k.id=p.kod_aktiviti_id
            JOIN rujukan_os os ON os.id=p.rujukan_os_id
            WHERE p.aktiviti_kewangan_id=a.id AND p.rujukan_os_id=NEW.rujukan_os_id AND k.kod_aktiviti='010802'
              AND NOT os.dikecualikan AND os.kod_objek IN ('11000','12000','13000','21000','26000','27000','28000','29000')
        ) THEN
            RAISE EXCEPTION 'OS di luar skop Bidaan terhad' USING ERRCODE='23514';
        END IF;
    ELSIF TG_TABLE_NAME = 'program_aktiviti' THEN
        SELECT ak.* INTO a FROM aktiviti_kewangans ak JOIN bidaan b ON b.aktiviti_kewangan_id=ak.id WHERE b.id=NEW.bidaan_id;
        IF a.tempat_bertugas_terhad_id IS NOT NULL AND NEW.tempat_bertugas_id <> a.tempat_bertugas_terhad_id THEN
            RAISE EXCEPTION 'Tempat Bertugas di luar skop Bidaan terhad' USING ERRCODE='23514';
        END IF;
    ELSIF TG_TABLE_NAME = 'butiran_anggaran' THEN
        SELECT ak.* INTO a FROM aktiviti_kewangans ak JOIN bidaan b ON b.aktiviti_kewangan_id=ak.id
            JOIN anggaran e ON e.bidaan_id=b.id WHERE e.id=NEW.anggaran_id;
        IF a.tempat_bertugas_terhad_id IS NOT NULL AND NEW.tempat_bertugas_id <> a.tempat_bertugas_terhad_id THEN
            RAISE EXCEPTION 'Tempat Bertugas di luar skop Bidaan terhad' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END;
$abm_scope$;
CREATE TRIGGER abm_restricted_bid_check BEFORE INSERT OR UPDATE OF ptj_id, aktiviti_kewangan_id ON bidaan FOR EACH ROW EXECUTE FUNCTION abm_restricted_bid_scope();
CREATE TRIGGER abm_restricted_os_check BEFORE INSERT OR UPDATE OF bidaan_id, rujukan_os_id ON anggaran FOR EACH ROW EXECUTE FUNCTION abm_restricted_bid_scope();
CREATE TRIGGER abm_restricted_place_check BEFORE INSERT OR UPDATE OF anggaran_id, tempat_bertugas_id ON butiran_anggaran FOR EACH ROW EXECUTE FUNCTION abm_restricted_bid_scope();
CREATE TRIGGER abm_restricted_program_check BEFORE INSERT OR UPDATE OF bidaan_id, tempat_bertugas_id ON program_aktiviti FOR EACH ROW EXECUTE FUNCTION abm_restricted_bid_scope();
SQL);
        // Existing seeded installations are upgraded without altering any existing bid, role or snapshot.
        RujukanPusatKokurikulum::ensure();
    }

    public function down(): void
    {
        // Never silently remove a restricted scope and expose its financial data to a wider audience.
        if (DB::table('aktiviti_kewangans')->whereNotNull('aktiviti_induk_id')->exists()) {
            throw new RuntimeException('Skop Bidaan terhad telah diwujudkan. Gunakan pembetulan ke hadapan atau pulihkan sandaran yang disahkan.');
        }
        DB::unprepared('DROP TRIGGER abm_restricted_bid_check ON bidaan;
            DROP TRIGGER abm_restricted_os_check ON anggaran;
            DROP TRIGGER abm_restricted_place_check ON butiran_anggaran;
            DROP TRIGGER abm_restricted_program_check ON program_aktiviti;
            DROP FUNCTION abm_restricted_bid_scope();');
        DB::statement('ALTER TABLE aktiviti_kewangans DROP CONSTRAINT aktiviti_terhad_scope_check');
        Schema::table('aktiviti_kewangans', function (Blueprint $table) {
            $table->dropForeign('aktiviti_terhad_workplace_parent_fk');
            $table->dropConstrainedForeignId('aktiviti_induk_id');
            $table->dropConstrainedForeignId('ptj_terhad_id');
            $table->dropColumn('tempat_bertugas_terhad_id');
        });
    }
};
