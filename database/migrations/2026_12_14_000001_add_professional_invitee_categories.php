<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceCheck(true);
    }

    public function down(): void
    {
        $this->replaceCheck(false);
    }

    private function replaceCheck(bool $includeProfessionals): void
    {
        $professionalCategories = $includeProfessionals ? ", 'Penceramah', 'Fasilitator'" : '';
        $professionalGrades = $includeProfessionals
            ? "OR (kategori IN ('Penceramah', 'Fasilitator') AND klasifikasi IS NOT NULL AND klasifikasi >= 1 AND catatan IS NULL)"
            : '';

        DB::statement('ALTER TABLE bilangan_program DROP CONSTRAINT program_headcount_check');
        DB::statement("ALTER TABLE bilangan_program ADD CONSTRAINT program_headcount_check CHECK (
            kumpulan IN ('jemputan','peserta') AND turutan > 0 AND bilangan > 0
            AND (
                (kumpulan = 'peserta' AND kategori IN ('Pegawai','Guru','AKP','Murid Rendah','Murid Menengah','Lain-lain'))
                OR (kumpulan = 'jemputan' AND kategori IN ('Pegawai','AKP','Jemputan — Pegawai','Jemputan — AKP','Urus Setia — Pegawai','Urus Setia — AKP'{$professionalCategories}))
            )
            AND (
                (kategori IN ('Pegawai','Guru','Jemputan — Pegawai','Urus Setia — Pegawai') AND klasifikasi IS NOT NULL AND klasifikasi >= 9 AND catatan IS NULL)
                OR (kategori IN ('AKP','Jemputan — AKP','Urus Setia — AKP') AND klasifikasi IS NOT NULL AND klasifikasi BETWEEN 1 AND 8 AND catatan IS NULL)
                OR (kategori IN ('Murid Rendah','Murid Menengah') AND klasifikasi IS NOT NULL AND klasifikasi BETWEEN 1 AND 6 AND catatan IS NULL)
                OR (kategori = 'Lain-lain' AND klasifikasi IS NULL AND catatan IS NOT NULL AND length(trim(catatan)) > 0)
                {$professionalGrades}
            ))");
    }
};
