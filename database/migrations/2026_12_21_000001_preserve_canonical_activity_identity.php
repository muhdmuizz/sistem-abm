<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aktiviti_kewangans', function (Blueprint $table) {
            $table->string('nama_kanonik')->nullable()->unique();
            $table->string('singkatan_kanonik')->nullable();
        });

        DB::table('aktiviti_kewangans')->update([
            'nama_kanonik' => DB::raw('nama'),
            'singkatan_kanonik' => DB::raw('singkatan'),
        ]);
    }

    public function down(): void
    {
        // Restore the original identity fields before running code that routes by name.
        // Temporary unique labels avoid conflicts if display titles have been reused.
        $rollbackPrefix = '__abm_activity_rollback_'.(string) \Illuminate\Support\Str::uuid().'_';
        foreach (DB::table('aktiviti_kewangans')->whereNotNull('nama_kanonik')->orderBy('id')->cursor() as $row) {
            DB::table('aktiviti_kewangans')->where('id', $row->id)->update([
                'nama' => $rollbackPrefix.$row->id,
            ]);
        }
        DB::table('aktiviti_kewangans')->whereNotNull('nama_kanonik')->update([
            'nama' => DB::raw('nama_kanonik'),
            'singkatan' => DB::raw('singkatan_kanonik'),
        ]);

        Schema::table('aktiviti_kewangans', function (Blueprint $table) {
            $table->dropUnique(['nama_kanonik']);
            $table->dropColumn(['nama_kanonik', 'singkatan_kanonik']);
        });
    }
};
