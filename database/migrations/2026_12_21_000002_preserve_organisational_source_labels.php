<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['ptjs', 'tempat_bertugas'] as $reference) {
            Schema::table($reference, function (Blueprint $table) {
                $table->string('nama_kanonik')->nullable();
            });
            DB::table($reference)->update(['nama_kanonik' => DB::raw('nama')]);
        }
        Schema::table('tempat_bertugas', function (Blueprint $table) {
            $table->unique(['ptj_id', 'jenis', 'nama_kanonik'], 'workplace_source_identity_unique');
        });
    }

    public function down(): void
    {
        DB::table('ptjs')->whereNotNull('nama_kanonik')->update(['nama' => DB::raw('nama_kanonik')]);
        $prefix = '__abm_workplace_rollback_'.Str::uuid().'_';
        foreach (DB::table('tempat_bertugas')->whereNotNull('nama_kanonik')->select('id')->cursor() as $row) {
            DB::table('tempat_bertugas')->where('id', $row->id)->update(['nama' => $prefix.$row->id]);
        }
        DB::table('tempat_bertugas')->whereNotNull('nama_kanonik')->update(['nama' => DB::raw('nama_kanonik')]);
        Schema::table('tempat_bertugas', function (Blueprint $table) {
            $table->dropUnique('workplace_source_identity_unique');
            $table->dropColumn('nama_kanonik');
        });
        Schema::table('ptjs', function (Blueprint $table) {
            $table->dropColumn('nama_kanonik');
        });
    }
};
