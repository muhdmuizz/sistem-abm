<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UrusRujukanPersonel
{
    public const TABLE = 'rujukan_personel';

    public function __construct(private JejakAudit $audit, private KawalanPenyediaanKewangan $guard) {}

    public function row(int $id): object
    {
        return DB::table(self::TABLE)->where('id', $id)->first() ?? abort(404);
    }

    public function revision(object $row): string
    {
        return hash('sha256', json_encode([(int) $row->id, (int) $row->semakan], JSON_THROW_ON_ERROR));
    }

    public function create(array $data): int
    {
        $id = 0;
        $this->audit->jalankan(Peranan::Superadmin, function () use ($data, &$id) {
            $this->lock();
            $job = strtoupper(trim($data['jawatan']));
            $grade = strtoupper(trim($data['gred']));
            $sameJob = DB::table(self::TABLE)->where('jawatan', $job)->get();
            if (DB::table(self::TABLE)->where('jawatan', $job)->where('gred', $grade)->exists()) {
                throw ValidationException::withMessages(['gred' => 'Padanan Jawatan dan Gred ini sudah wujud.']);
            }
            // Existing exact grade codes already have a verified source mapping. Do not invent new mappings or VU7 policy.
            abort_unless($grade !== 'VU7' && DB::table(self::TABLE)->where('gred', $grade)->where('sumber_asal', true)->exists(), 422,
                'Gred baharu memerlukan semakan pemetaan rasmi sebelum digunakan.');
            $rank = static fn (string $g): int => preg_match('/^([A-Z]+)(\d+)$/D', $g, $m)
                ? (in_array($m[1], ['VU','VK'], true) ? 100 - (int)$m[2] : (int)$m[2]) : PHP_INT_MAX;
            // The existing vacancy rule derives the lowest grade. A lower/equal-rank new grade must not silently reprice historical vacancies.
            if ($sameJob->isNotEmpty() && $rank($grade) <= $sameJob->min(fn ($r) => $rank($r->gred))) {
                throw ValidationException::withMessages(['gred' => 'Tambahan ini mengubah gred asas kekosongan. Semakan impak dasar diperlukan.']);
            }
            $min = BigDecimal::of($data['gaji_minimum']);
            $max = BigDecimal::of($data['gaji_maksimum']);
            $median = BigDecimal::of($data['gaji_median']);
            if ($min->compareTo($median) > 0 || $median->compareTo($max) > 0) {
                throw ValidationException::withMessages(['gaji_median' => 'Gaji median mesti antara gaji minimum dan maksimum.']);
            }
            $values = ['jawatan' => $job, 'gred' => $grade, 'nama_jawatan' => $sameJob->first()?->nama_jawatan ?? $job,
                'nama_gred' => $grade, 'klasifikasi' => trim($data['klasifikasi']), 'gaji_minimum' => $data['gaji_minimum'],
                'gaji_maksimum' => $data['gaji_maksimum'], 'gaji_median' => $data['gaji_median'], 'kgt' => $data['kgt'],
                'rujukan_kelulusan' => trim($data['rujukan_kelulusan']), 'sumber_asal' => false];
            $id = DB::table(self::TABLE)->insertGetId($values);
            return new PeristiwaAudit('personnel.reference.create', self::TABLE, (string)$id, [], $values, $data['alasan'], true);
        });
        app(RujukanJawatan::class)->resetRegistry();
        return $id;
    }

    public function update(int $id, string $revision, array $data): void
    {
        $this->audit->jalankan(Peranan::Superadmin, function () use ($id, $revision, $data) {
            $this->lock();
            $row = $this->row($id);
            abort_unless(hash_equals($this->revision($row), $revision), 409, 'Rujukan telah berubah. Muat semula.');
            $before = ['nama_jawatan' => $row->nama_jawatan, 'nama_gred' => $row->nama_gred];
            $after = ['nama_jawatan' => trim($data['nama_jawatan']), 'nama_gred' => trim($data['nama_gred'])];
            // The display name is shared by all grades of this canonical job.
            DB::table(self::TABLE)->where('jawatan', $row->jawatan)
                ->update(['nama_jawatan' => $after['nama_jawatan'], 'semakan' => DB::raw('semakan + 1')]);
            DB::table(self::TABLE)->where('id', $id)->update(['nama_gred' => $after['nama_gred']]);
            return new PeristiwaAudit('personnel.reference.update', self::TABLE, (string)$id, $before, $after, $data['alasan'], true);
        });
        app(RujukanJawatan::class)->resetRegistry();
    }

    public function lifecycle(int $id, string $revision, string $action, string $reason): void
    {
        $this->audit->jalankan(Peranan::Superadmin, function () use ($id, $revision, $action, $reason) {
            $this->lock();
            $row = $this->row($id);
            $active = $row->nyahaktif_pada === null;
            abort_unless(hash_equals($this->revision($row), $revision)
                && $action === ($active ? 'nyahaktifkan' : 'aktifkan-semula'), 409, 'Rujukan telah berubah. Muat semula.');
            $after = $active ? now()->toIso8601String() : null;
            DB::table(self::TABLE)->where('id', $id)->update(['nyahaktif_pada' => $after, 'semakan' => DB::raw('semakan + 1')]);
            return new PeristiwaAudit('personnel.reference.'.$action, self::TABLE, (string)$id,
                ['nyahaktif_pada' => $row->nyahaktif_pada], ['nyahaktif_pada' => $after], $reason, true);
        });
        app(RujukanJawatan::class)->resetRegistry();
    }

    private function lock(): void
    {
        abort_unless($this->guard->actor()->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
        DB::select('select pg_advisory_xact_lock(41620101, 8070)');
    }
}
