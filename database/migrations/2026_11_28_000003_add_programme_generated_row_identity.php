<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('butiran_anggaran', function (Blueprint $table) {
            $table->string('program_slot', 100)->nullable();
            $table->unsignedInteger('program_grade')->nullable();
            $table->unique(['program_aktiviti_id','anggaran_id','program_slot'], 'program_generated_slot_unique');
        });
    }
    public function down(): void {
        Schema::table('butiran_anggaran', function (Blueprint $table) {
            $table->dropUnique('program_generated_slot_unique');
            $table->dropColumn(['program_slot','program_grade']);
        });
    }
};
