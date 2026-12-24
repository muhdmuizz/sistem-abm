<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Preserve all legacy publications and submission pins; never rewrite existing rows. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rujukan_kadar_global', function (Blueprint $table) {
            $table->id();
            $table->string('keluarga', 30);
            $table->string('padanan');
            $table->text('kadar')->nullable();
            $table->string('label', 255)->nullable();
            $table->foreignId('sebelum_id')->nullable()->constrained('rujukan_kadar_global')->restrictOnDelete();
            $table->jsonb('asal')->nullable();
            $table->timestampTz('diterbitkan_pada', 6);
            $table->index(['keluarga', 'padanan', 'id'], 'rujukan_global_padanan');
        });
        DB::statement("ALTER TABLE rujukan_kadar_global ADD CHECK (kadar IS NULL OR kadar ~ '^[0-9]+[.][0-9]{2}$')");
        DB::statement('CREATE TRIGGER rujukan_global_immutable BEFORE UPDATE OR DELETE OR TRUNCATE ON rujukan_kadar_global FOR EACH STATEMENT EXECUTE FUNCTION abm_reject_audit_mutation()');

        $sources = [
            'penerbitan_kadar_os21000' => 'travel',
            'penerbitan_kadar_os29000_umum' => 'umum',
            'penerbitan_kadar_berkongsi' => null,
        ];
        foreach ($sources as $table => $family) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('global_rate_id')->nullable()->constrained('rujukan_kadar_global')->restrictOnDelete();
            });
            $columns = $family === null ? ['kitaran_id', 'keluarga', 'padanan'] : ['kitaran_id', 'padanan'];
            $latest = DB::table($table)->selectRaw('distinct on ('.implode(', ', $columns).') *');
            foreach ($columns as $column) { $latest->orderBy($column); }
            $rows = $latest->orderByDesc('id')->get()->groupBy(fn ($row) => json_encode([$family ?? $row->keluarga, $row->padanan], JSON_THROW_ON_ERROR));
            foreach ($rows->sortBy(fn ($group) => $group->max('id')) as $sameKey) {
                $variants = $sameKey->map(fn ($r) => json_encode([$r->kadar, $r->label ?? null], JSON_THROW_ON_ERROR))->unique();
                if ($variants->count() !== 1) {
                    throw new RuntimeException('Konflik kadar antara kitaran. Selesaikan rujukan '.$table.' sebelum migrasi.');
                }
                $last = $sameKey->sortByDesc('id')->first();
                DB::table('rujukan_kadar_global')->insert([
                    'keluarga' => $family ?? $last->keluarga, 'padanan' => $last->padanan,
                    'kadar' => $last->kadar, 'label' => $last->label ?? null,
                    'asal' => json_encode(['table' => $table, 'ids' => $sameKey->pluck('id')->values()->all()], JSON_THROW_ON_ERROR),
                    'diterbitkan_pada' => $last->diterbitkan_pada,
                ]);
            }
        }
        // The approved 2028 fuel planning defaults are the source baseline for future budgets.
        // Keep earlier cycles' no-rate states; only explicit cycle projections enable the defaults there.
        foreach ([
            ['Pukal','Petrol (RON95)','Kereta','4.00'],
            ['Pukal','Diesel','Van','5.00'],
            ['Pukal','Diesel','Bas','5.00'],
            ['Bukan Pukal','Alat Ganti Kenderaan','Diesel (Bukan Pukal)','5.00'],
            ['Bukan Pukal','Alat Ganti Kenderaan','Petrol (Bukan Pukal)','4.00'],
        ] as [$category,$subcategory,$item,$amount]) {
            $key = hash('sha256', json_encode([$category,$subcategory,$item], JSON_THROW_ON_ERROR));
            if (! DB::table('rujukan_kadar_global')->where('keluarga','raw')->where('padanan',$key)->exists()) {
                DB::table('rujukan_kadar_global')->insert([
                    'keluarga'=>'raw','padanan'=>$key,'kadar'=>$amount,
                    'asal'=>json_encode(['source'=>'OS26000-bahan-mentah-reference.md','approved_budget'=>2028], JSON_THROW_ON_ERROR),
                    'diterbitkan_pada'=>now(),
                ]);
            }
        }
        // Do not silently change a populated active or already-open scheduled cycle during migration.
        $global = app(\App\Services\RujukanKadarGlobal::class);
        foreach ($global->participatingCycles() as $cycle) {
            if ($cycle->bidaan()->exists() && $global->pendingForCycle($cycle->id) !== []) {
                throw new RuntimeException('Kitaran aktif mempunyai kadar berbeza. Semak impak dan selesaikan sebelum migrasi.');
            }
            // Empty active/future cycle can retain its existing data; inheritance is append-only.
            if (!$cycle->bidaan()->exists()) {
                $global->inheritEmpty($cycle);
            }
        }
        foreach ($global->futureEmptyCycles() as $cycle) {
            $global->inheritEmpty($cycle);
        }
    }

    public function down(): void
    {
        abort_if(DB::table('rujukan_kadar_global')->whereNull('asal')->exists(), 409,
            'Rujukan global telah diterbitkan; gunakan prosedur pemulihan sandaran yang disahkan.');
        foreach (['penerbitan_kadar_os21000', 'penerbitan_kadar_os29000_umum', 'penerbitan_kadar_berkongsi'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('global_rate_id'));
        }
        Schema::dropIfExists('rujukan_kadar_global');
    }
};
