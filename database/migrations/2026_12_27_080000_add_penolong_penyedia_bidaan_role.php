<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->constraints(true);
    }

    public function down(): void
    {
        // A rollback must not remove granted roles or rewrite append-only audit attribution.
        if (DB::table('penugasan_peranan')->where('peranan', 'penolong_penyedia_bidaan')->exists()
            || DB::table('rekod_audit')->where('peranan', 'penolong_penyedia_bidaan')->exists()) {
            throw new RuntimeException('Cannot roll back a role already present in assignments or audit history.');
        }
        $this->constraints(false);
    }

    private function constraints(bool $expanded): void
    {
        $bidRoles = $expanded ? "('penyedia_bidaan', 'penolong_penyedia_bidaan')" : "('penyedia_bidaan')";
        $auditRoles = "'superadmin', 'ketua_bidaan', 'penyelia_bidaan', 'penyedia_bidaan', 'penyedia_anggaran', 'pemantau_bidaan'"
            .($expanded ? ", 'penolong_penyedia_bidaan'" : '');
        DB::statement('ALTER TABLE penugasan_peranan DROP CONSTRAINT penugasan_role_scope_check');
        DB::statement("ALTER TABLE penugasan_peranan ADD CONSTRAINT penugasan_role_scope_check CHECK (
            (peranan = 'superadmin' AND ptj_id IS NULL AND aktiviti_kewangan_id IS NULL AND tempat_bertugas_id IS NULL)
            OR (peranan IN ('ketua_bidaan', 'penyelia_bidaan') AND ptj_id IS NULL AND aktiviti_kewangan_id IS NOT NULL AND tempat_bertugas_id IS NULL)
            OR (peranan IN {$bidRoles} AND ptj_id IS NOT NULL AND aktiviti_kewangan_id IS NOT NULL AND tempat_bertugas_id IS NULL)
            OR (peranan = 'penyedia_anggaran' AND ptj_id IS NOT NULL AND aktiviti_kewangan_id IS NOT NULL)
            OR (peranan = 'pemantau_bidaan' AND tempat_bertugas_id IS NULL AND (ptj_id IS NULL OR aktiviti_kewangan_id IS NULL))
        )");
        DB::statement('ALTER TABLE rekod_audit DROP CONSTRAINT audit_role_check');
        DB::statement("ALTER TABLE rekod_audit ADD CONSTRAINT audit_role_check CHECK (peranan IN ({$auditRoles}))");
    }
};
