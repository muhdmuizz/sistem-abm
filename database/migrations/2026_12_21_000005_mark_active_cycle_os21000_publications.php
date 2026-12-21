<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penerbitan_kadar_os21000', function (Blueprint $table) {
            $table->boolean('kemas_kini_bidaan')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('penerbitan_kadar_os21000', function (Blueprint $table) {
            $table->dropColumn('kemas_kini_bidaan');
        });
    }
};
