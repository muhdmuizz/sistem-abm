<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rujukan_personel', function (Blueprint $table) {
            $table->id();
            $table->string('jawatan', 200);
            $table->string('gred', 20);
            $table->string('nama_jawatan', 200);
            $table->string('nama_gred', 60);
            $table->string('klasifikasi', 100);
            $table->decimal('gaji_minimum', 14, 2);
            $table->decimal('gaji_maksimum', 14, 2);
            $table->decimal('gaji_median', 14, 2);
            $table->decimal('kgt', 14, 2)->nullable();
            $table->string('rujukan_kelulusan', 1000);
            $table->boolean('sumber_asal')->default(false);
            $table->timestampTz('nyahaktif_pada')->nullable();
            $table->unsignedInteger('semakan')->default(0);
            $table->unique(['jawatan', 'gred']);
        });
        $handle = fopen(base_path('docs/references/jawatan-gred-gaji-kgt.csv'), 'rb');
        if ($handle === false) { throw new RuntimeException('Rujukan Jawatan tidak tersedia.'); }
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if ($header !== ['KLASIFIKASI PERKHIDMATAN', 'SKIM PERKHIDMATAN/ JAWATAN', 'SSPA', 'GAJI MINIMUM', 'GAJI MAKSIMUM', 'GAJI MEDIAN', 'KGT']) { throw new RuntimeException('Struktur rujukan Jawatan tidak sah.'); }
            $rows = [];
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if (count($row) !== 7) { throw new RuntimeException('Rujukan Jawatan tidak sah.'); }
                $rows[] = ['jawatan' => $row[1], 'gred' => $row[2], 'nama_jawatan' => $row[1], 'nama_gred' => $row[2],
                    'klasifikasi' => $row[0], 'gaji_minimum' => $row[3], 'gaji_maksimum' => $row[4], 'gaji_median' => $row[5],
                    'kgt' => $row[6] === '' ? null : $row[6], 'rujukan_kelulusan' => 'REF-07', 'sumber_asal' => true];
            }
            if (count($rows) !== 131) { throw new RuntimeException('Rujukan Jawatan tidak lengkap.'); }
            DB::table('rujukan_personel')->insert($rows);
        } finally { fclose($handle); }
    }

    public function down(): void
    {
        Schema::dropIfExists('rujukan_personel');
    }
};
