<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draf_gaji_emolumen', function (Blueprint $table) {
            $table->foreignId('bidaan_id')->primary()->constrained('bidaan')->restrictOnDelete();
            $table->unsignedBigInteger('revision');
            $table->longText('payload');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE draf_gaji_emolumen ADD CONSTRAINT draf_gaji_emolumen_revision_check CHECK (revision > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('draf_gaji_emolumen');
    }
};
