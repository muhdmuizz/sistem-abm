<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('rujukan_os',fn(Blueprint $table)=>$table->string('nama_paparan',255)->nullable()); }
    public function down(): void { Schema::table('rujukan_os',fn(Blueprint $table)=>$table->dropColumn('nama_paparan')); }
};
