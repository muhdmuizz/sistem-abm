<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE penerbitan_kadar_berkongsi DROP CONSTRAINT penerbitan_kadar_berkongsi_check');
        DB::statement("ALTER TABLE penerbitan_kadar_berkongsi ADD CONSTRAINT penerbitan_kadar_berkongsi_check CHECK (keluarga IN ('mystep', 'taska', 'raw', 'office', 'maintenance', 'transport', 'benefit', 'personnel', 'allowance', 'food', 'uniform') AND kadar ~ '^[0-9]+[.][0-9]{2}$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE penerbitan_kadar_berkongsi DROP CONSTRAINT penerbitan_kadar_berkongsi_check');
        DB::statement("ALTER TABLE penerbitan_kadar_berkongsi ADD CONSTRAINT penerbitan_kadar_berkongsi_check CHECK (keluarga IN ('mystep', 'taska', 'raw', 'office', 'maintenance', 'transport', 'benefit', 'personnel', 'allowance') AND kadar ~ '^[0-9]+[.][0-9]{2}$')");
    }
};
