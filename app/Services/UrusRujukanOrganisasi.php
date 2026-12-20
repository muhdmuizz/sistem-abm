<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class UrusRujukanOrganisasi
{
    public const SECTIONS = [
        'ptj' => [Ptj::class, 'PTJ', ['kod_ptj' => 'Kod PTJ', 'nama' => 'Nama PTJ', 'kategori' => 'Kategori', 'daerah' => 'Daerah']],
        'aktiviti' => [AktivitiKewangan::class, 'Aktiviti Kewangan', ['nama' => 'Nama Aktiviti Kewangan', 'singkatan' => 'Singkatan']],
        'tempat-bertugas' => [TempatBertugas::class, 'Tempat Bertugas', ['nama' => 'Nama Tempat Bertugas', 'jenis' => 'Jenis', 'ptj_id' => 'PTJ']],
    ];

    private const CANONICAL_ACTIVITIES = ['Pengurusan Pentadbiran Negeri', 'Pendidikan Awal',
        'Pendidikan Rendah', 'Pendidikan Menengah', 'Pengurusan Asrama'];

    public function __construct(private JejakAudit $audit, private KawalanPenyediaanKewangan $guard) {}

    public function model(string $section, int $record, bool $lock = false): Model
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);
        [$model] = self::SECTIONS[$section];

        return $model::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($record);
    }

    public function editable(Model $record): array
    {
        return match (true) {
            $record instanceof Ptj, $record instanceof TempatBertugas => ['nama'],
            $record instanceof AktivitiKewangan => in_array($record->nama, self::CANONICAL_ACTIVITIES, true)
                || $record->kodAktiviti()->exists() || $record->bidaan()->exists()
                    ? ['singkatan'] : ['nama', 'singkatan'],
        };
    }

    public function revision(string $section, Model $record): string
    {
        return hash('sha256', json_encode([
            $record->getKey(), $record->only(array_keys(self::SECTIONS[$section][2])),
            $record->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR));
    }

    public function update(string $section, int $id, array $fields, string $revision, string $reason): void
    {
        $this->audit->jalankan(Peranan::Superadmin, function () use ($section, $id, $fields, $revision, $reason) {
            abort_unless($this->guard->actor()->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            DB::select('select pg_advisory_xact_lock(41620101, 8010)');
            $record = $this->model($section, $id, true);
            abort_unless(hash_equals($this->revision($section, $record), $revision), 409,
                'Rekod telah berubah. Muat semula sebelum menyimpan.');
            abort_if(array_diff(array_keys($fields), $this->editable($record)) !== [], 409,
                'Medan ini kini dikunci. Muat semula sebelum menyimpan.');
            abort_if($record instanceof AktivitiKewangan && array_key_exists('singkatan', $fields)
                && $record->nama !== 'Pengurusan Pentadbiran Negeri'
                && (($fields['singkatan'] === 'PPN') !== ($record->singkatan === 'PPN')),
                422, 'Singkatan PPN tidak boleh ditambah atau dibuang bagi aktiviti ini.');

            $record->fill($fields);
            $changed = array_keys($record->getDirty());
            $before = array_intersect_key($record->getOriginal(), array_flip($changed));
            $record->save();

            return new PeristiwaAudit('organisation.reference.updated', $record::class, (string) $id,
                $before, $record->only($changed), $reason, true);
        });
    }
}
