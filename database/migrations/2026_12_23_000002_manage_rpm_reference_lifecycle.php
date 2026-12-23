<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    private const TABLES=['teras_strategik','strategi_rpm','prakarsa_rpm'];
    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name,function(Blueprint $table){
                $table->text('nama_paparan')->nullable();
                $table->boolean('sumber_asal')->default(true);
                $table->text('rujukan_kelulusan')->nullable();
                $table->timestampTz('nyahaktif_pada')->nullable();
                $table->timestampTz('digunakan_pada')->nullable();
                $table->unsignedInteger('semakan')->default(0);
            });
        }
    }
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name,fn(Blueprint $table)=>$table->dropColumn(['nama_paparan','sumber_asal','rujukan_kelulusan','nyahaktif_pada','digunakan_pada','semakan']));
        }
    }
};
