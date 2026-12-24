<?php

use App\Services\RujukanIpg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE tempat_bertugas DROP CONSTRAINT tempat_bertugas_jenis_check');
        DB::statement("ALTER TABLE tempat_bertugas ADD CONSTRAINT tempat_bertugas_jenis_check CHECK (jenis IN ('sektor','sekolah_non_ptj','smk_ptj','ipg'))");
        DB::statement("CREATE UNIQUE INDEX tempat_bertugas_ipg_single ON tempat_bertugas (ptj_id) WHERE jenis='ipg'");
        DB::statement('ALTER TABLE tetapan_akses_ptj DROP CONSTRAINT tetapan_akses_category_check');
        DB::statement("ALTER TABLE tetapan_akses_ptj ADD CONSTRAINT tetapan_akses_category_check CHECK (kategori_ptj IS NULL OR kategori_ptj IN ('JPNT','PPD','SMK PTJ','IPG'))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION abm_ipg_payroll_scope() RETURNS trigger LANGUAGE plpgsql AS $abm_ipg$
DECLARE owner_id bigint; activity_id bigint;
BEGIN
    IF TG_TABLE_NAME = 'bidaan' THEN
        owner_id := NEW.ptj_id;
        activity_id := NEW.aktiviti_kewangan_id;
        IF EXISTS (SELECT 1 FROM ptjs WHERE id=owner_id AND kategori='IPG') AND NOT EXISTS (
            SELECT 1 FROM aktiviti_kewangans a JOIN kod_aktivitis k ON k.aktiviti_kewangan_id=a.id
            WHERE a.id=activity_id AND a.nama_kanonik='Pendidikan Awal' AND a.aktiviti_induk_id IS NULL AND k.kod_aktiviti='030101'
        ) THEN RAISE EXCEPTION 'IPG hanya dibenarkan Pendidikan Awal (030101)' USING ERRCODE='23514'; END IF;
    ELSIF TG_TABLE_NAME = 'anggaran' THEN
        SELECT b.ptj_id,b.aktiviti_kewangan_id INTO owner_id,activity_id FROM bidaan b WHERE b.id=NEW.bidaan_id;
        IF EXISTS (SELECT 1 FROM ptjs WHERE id=owner_id AND kategori='IPG') AND NOT EXISTS (
            SELECT 1 FROM pemetaan_os p JOIN kod_aktivitis k ON k.id=p.kod_aktiviti_id
            JOIN rujukan_os os ON os.id=p.rujukan_os_id
            WHERE p.aktiviti_kewangan_id=activity_id AND p.rujukan_os_id=NEW.rujukan_os_id AND k.kod_aktiviti='030101'
              AND NOT os.dikecualikan AND os.kod_objek IN ('11000','12000','13000')
        ) THEN RAISE EXCEPTION 'IPG hanya dibenarkan trio Gaji dan Emolumen' USING ERRCODE='23514'; END IF;
    ELSIF TG_TABLE_NAME = 'program_aktiviti' THEN
        SELECT ptj_id INTO owner_id FROM bidaan WHERE id=NEW.bidaan_id;
        IF EXISTS (SELECT 1 FROM ptjs WHERE id=owner_id AND kategori='IPG') THEN
            RAISE EXCEPTION 'Program/Aktiviti di luar skop gaji IPG' USING ERRCODE='23514'; END IF;
    ELSIF TG_TABLE_NAME = 'tempat_bertugas' THEN
        IF (NEW.jenis='ipg') <> EXISTS (SELECT 1 FROM ptjs WHERE id=NEW.ptj_id AND kategori='IPG') THEN
            RAISE EXCEPTION 'Tempat Bertugas IPG mesti sepadan dengan kategori PTJ' USING ERRCODE='23514'; END IF;
    END IF;
    RETURN NEW;
END;
$abm_ipg$;
CREATE TRIGGER abm_ipg_bid_check BEFORE INSERT OR UPDATE OF ptj_id,aktiviti_kewangan_id ON bidaan FOR EACH ROW EXECUTE FUNCTION abm_ipg_payroll_scope();
CREATE TRIGGER abm_ipg_os_check BEFORE INSERT OR UPDATE OF bidaan_id,rujukan_os_id ON anggaran FOR EACH ROW EXECUTE FUNCTION abm_ipg_payroll_scope();
CREATE TRIGGER abm_ipg_program_check BEFORE INSERT OR UPDATE OF bidaan_id ON program_aktiviti FOR EACH ROW EXECUTE FUNCTION abm_ipg_payroll_scope();
CREATE TRIGGER abm_ipg_workplace_check BEFORE INSERT OR UPDATE OF ptj_id,jenis ON tempat_bertugas FOR EACH ROW EXECUTE FUNCTION abm_ipg_payroll_scope();
SQL);
        RujukanIpg::upgradeExisting();
    }

    public function down(): void
    {
        if (DB::table('ptjs')->where('kategori','IPG')->exists() ||
            DB::table('tetapan_akses_ptj')->where('kategori_ptj','IPG')->exists() ||
            DB::table('tempat_bertugas')->where('jenis','ipg')->exists()) {
            throw new RuntimeException('Rujukan IPG telah diwujudkan. Gunakan pembetulan ke hadapan atau pulihkan sandaran yang disahkan.');
        }
        DB::unprepared('DROP TRIGGER abm_ipg_bid_check ON bidaan;
            DROP TRIGGER abm_ipg_os_check ON anggaran;
            DROP TRIGGER abm_ipg_program_check ON program_aktiviti;
            DROP TRIGGER abm_ipg_workplace_check ON tempat_bertugas;
            DROP FUNCTION abm_ipg_payroll_scope();');
        DB::statement('DROP INDEX tempat_bertugas_ipg_single');
        DB::statement('ALTER TABLE tempat_bertugas DROP CONSTRAINT tempat_bertugas_jenis_check');
        DB::statement("ALTER TABLE tempat_bertugas ADD CONSTRAINT tempat_bertugas_jenis_check CHECK (jenis IN ('sektor','sekolah_non_ptj','smk_ptj'))");
        DB::statement('ALTER TABLE tetapan_akses_ptj DROP CONSTRAINT tetapan_akses_category_check');
        DB::statement("ALTER TABLE tetapan_akses_ptj ADD CONSTRAINT tetapan_akses_category_check CHECK (kategori_ptj IS NULL OR kategori_ptj IN ('JPNT','PPD','SMK PTJ'))");
    }
};
