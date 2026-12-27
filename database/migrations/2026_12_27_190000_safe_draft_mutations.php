<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['bidaan', 'anggaran'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->bigInteger('draft_epoch')->default(0));
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_draft_epoch_check CHECK (draft_epoch >= 0)");
        }
        // Track lifecycle transitions even if an entity is later reactivated or returned.
        // Ordinary draft revision increments deliberately do not invalidate the epoch.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION abm_bidaan_draft_epoch() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                NEW.draft_epoch := OLD.draft_epoch + CASE WHEN
                    ROW(NEW.status, NEW.diaktifkan, NEW.kitaran_id, NEW.ptj_id, NEW.aktiviti_kewangan_id)
                    IS DISTINCT FROM
                    ROW(OLD.status, OLD.diaktifkan, OLD.kitaran_id, OLD.ptj_id, OLD.aktiviti_kewangan_id)
                    THEN 1 ELSE 0 END;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER abm_bidaan_draft_epoch_trigger BEFORE UPDATE ON bidaan
                FOR EACH ROW EXECUTE FUNCTION abm_bidaan_draft_epoch();
            CREATE OR REPLACE FUNCTION abm_anggaran_draft_epoch() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                NEW.draft_epoch := OLD.draft_epoch + CASE WHEN
                    ROW(NEW.diaktifkan, NEW.bidaan_id, NEW.ptj_id, NEW.rujukan_os_id)
                    IS DISTINCT FROM
                    ROW(OLD.diaktifkan, OLD.bidaan_id, OLD.ptj_id, OLD.rujukan_os_id)
                    THEN 1 ELSE 0 END;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER abm_anggaran_draft_epoch_trigger BEFORE UPDATE ON anggaran
                FOR EACH ROW EXECUTE FUNCTION abm_anggaran_draft_epoch();
            SQL);
        Schema::table('rekod_audit', fn (Blueprint $table) => $table->index(['tindakan', 'id'], 'audit_action_draft_context_index'));
        Schema::create('resit_simpan_draf', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_id');
            $table->string('scope', 160);
            $table->char('digest', 64);
            $table->unsignedBigInteger('result_id')->nullable();
            $table->timestamp('created_at');
            $table->primary(['user_id', 'operation_id']);
        });
    }

    public function down(): void
    {
        // Dropping receipts while retry-capable clients are active is unsafe; roll forward
        // instead. This down path is intended only for isolated migration verification.
        Schema::dropIfExists('resit_simpan_draf');
        Schema::table('rekod_audit', fn (Blueprint $table) => $table->dropIndex('audit_action_draft_context_index'));
        DB::unprepared('DROP TRIGGER IF EXISTS abm_bidaan_draft_epoch_trigger ON bidaan; DROP TRIGGER IF EXISTS abm_anggaran_draft_epoch_trigger ON anggaran; DROP FUNCTION IF EXISTS abm_bidaan_draft_epoch(); DROP FUNCTION IF EXISTS abm_anggaran_draft_epoch();');
        foreach (['bidaan', 'anggaran'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('draft_epoch'));
        }
    }
};
