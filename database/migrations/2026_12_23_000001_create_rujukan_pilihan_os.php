<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rujukan_pilihan_os', function (Blueprint $table) {
            $table->id();
            $table->string('kumpulan', 60);
            $table->string('kanonik', 255);
            $table->string('nama', 255);
            $table->boolean('sumber_asal');
            $table->string('rujukan_kelulusan', 1000)->nullable();
            $table->timestampTz('nyahaktif_pada')->nullable();
            $table->timestampTz('digunakan_pada')->nullable();
            $table->unsignedInteger('semakan')->default(0);
            $table->unique(['kumpulan', 'kanonik']);
        });
    }

    public function down(): void { Schema::dropIfExists('rujukan_pilihan_os'); }
};
