<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('rujukan_struktur_kitaran',function(Blueprint $table){
            $table->id(); $table->string('jenis',30); $table->unsignedBigInteger('rujukan_id');
            $table->foreignId('kitaran_id')->nullable()->constrained('kitarans')->restrictOnDelete();
            $table->jsonb('data'); $table->unsignedInteger('semakan')->default(1); $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX rujukan_struktur_scope_unique ON rujukan_struktur_kitaran (jenis, rujukan_id, kitaran_id) NULLS NOT DISTINCT');
        DB::statement("ALTER TABLE rujukan_struktur_kitaran ADD CONSTRAINT rujukan_struktur_kind_check CHECK (jenis IN ('ptj','pemetaan'))");
    }
    public function down(): void { Schema::dropIfExists('rujukan_struktur_kitaran'); }
};
