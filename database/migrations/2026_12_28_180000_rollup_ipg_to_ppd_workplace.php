<?php

use App\Services\RujukanIpg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pemetaan_ptj_sejarah', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ptj_sumber_id')->unique()->constrained('ptjs')->restrictOnDelete();
            $table->foreignId('ptj_pelaporan_id')->constrained('ptjs')->restrictOnDelete();
            $table->foreignId('tempat_bertugas_id')->unique();
            $table->foreign(['tempat_bertugas_id','ptj_pelaporan_id'], 'pemetaan_sejarah_workplace_parent')
                ->references(['id','ptj_id'])->on('tempat_bertugas')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE pemetaan_ptj_sejarah ADD CONSTRAINT pemetaan_sejarah_distinct_ptj CHECK (ptj_sumber_id <> ptj_pelaporan_id)');
        DB::unprepared(<<<'SQL'
DROP TRIGGER abm_ipg_workplace_check ON tempat_bertugas;
CREATE FUNCTION abm_ipg_workplace_parent() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE category text;
BEGIN
    SELECT kategori INTO category FROM ptjs WHERE id=NEW.ptj_id;
    IF (NEW.jenis='ipg' AND category NOT IN ('PPD','IPG')) OR (category='IPG' AND NEW.jenis<>'ipg') THEN
        RAISE EXCEPTION 'Tempat Bertugas IPG mesti di bawah PPD atau rujukan sejarah IPG' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER abm_ipg_workplace_check BEFORE INSERT OR UPDATE OF ptj_id,jenis ON tempat_bertugas
FOR EACH ROW EXECUTE FUNCTION abm_ipg_workplace_parent();
CREATE FUNCTION abm_ipg_workplace_financial_scope() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF EXISTS (SELECT 1 FROM tempat_bertugas WHERE id=NEW.tempat_bertugas_id AND jenis='ipg') THEN
        IF TG_TABLE_NAME='program_aktiviti' THEN
            RAISE EXCEPTION 'Program/Aktiviti di luar skop gaji IPG' USING ERRCODE='23514';
        ELSIF NOT EXISTS (
            SELECT 1 FROM anggaran e JOIN bidaan b ON b.id=e.bidaan_id
            JOIN aktiviti_kewangans a ON a.id=b.aktiviti_kewangan_id
            JOIN pemetaan_os p ON p.aktiviti_kewangan_id=a.id AND p.rujukan_os_id=e.rujukan_os_id
            JOIN kod_aktivitis k ON k.id=p.kod_aktiviti_id
            JOIN rujukan_os os ON os.id=e.rujukan_os_id
            WHERE e.id=NEW.anggaran_id AND a.nama_kanonik='Pendidikan Awal'
              AND a.aktiviti_induk_id IS NULL AND k.kod_aktiviti='030101'
              AND NOT os.dikecualikan AND os.kod_objek IN ('11000','12000','13000')
        ) THEN
            RAISE EXCEPTION 'Tempat Bertugas IPG hanya dibenarkan trio Gaji dan Emolumen Pendidikan Awal' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER abm_ipg_workplace_program_check BEFORE INSERT OR UPDATE OF tempat_bertugas_id,bidaan_id ON program_aktiviti
FOR EACH ROW EXECUTE FUNCTION abm_ipg_workplace_financial_scope();
CREATE TRIGGER abm_ipg_workplace_source_check BEFORE INSERT OR UPDATE OF tempat_bertugas_id,anggaran_id ON butiran_anggaran
FOR EACH ROW EXECUTE FUNCTION abm_ipg_workplace_financial_scope();
SQL);
        RujukanIpg::relocateOperationalWorkplace();
    }

    public function down(): void
    {
        if (DB::table('pemetaan_ptj_sejarah')->exists()) {
            throw new RuntimeException('Pemetaan sejarah IPG telah digunakan. Pulihkan sandaran disahkan atau gunakan pembetulan ke hadapan.');
        }
        DB::unprepared('DROP TRIGGER abm_ipg_workplace_source_check ON butiran_anggaran;
            DROP TRIGGER abm_ipg_workplace_program_check ON program_aktiviti;
            DROP FUNCTION abm_ipg_workplace_financial_scope();
            DROP TRIGGER abm_ipg_workplace_check ON tempat_bertugas;
            DROP FUNCTION abm_ipg_workplace_parent();
            CREATE TRIGGER abm_ipg_workplace_check BEFORE INSERT OR UPDATE OF ptj_id,jenis ON tempat_bertugas FOR EACH ROW EXECUTE FUNCTION abm_ipg_payroll_scope();');
        Schema::dropIfExists('pemetaan_ptj_sejarah');
    }
};
