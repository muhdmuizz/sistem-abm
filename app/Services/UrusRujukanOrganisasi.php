<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UrusRujukanOrganisasi
{
    public const SECTIONS = [
        'ptj' => [Ptj::class, 'PTJ', ['kod_ptj' => 'Kod PTJ', 'nama' => 'Nama PTJ', 'kategori' => 'Kategori', 'daerah' => 'Daerah']],
        'aktiviti' => [AktivitiKewangan::class, 'Aktiviti Kewangan', ['nama' => 'Nama Aktiviti Kewangan', 'singkatan' => 'Singkatan']],
        'tempat-bertugas' => [TempatBertugas::class, 'Tempat Bertugas', ['nama' => 'Nama Tempat Bertugas', 'jenis' => 'Jenis', 'ptj_id' => 'PTJ']],
    ];

    public function __construct(private JejakAudit $audit, private KawalanPenyediaanKewangan $guard) {}

public const KATEGORI = ['JPNT', 'PPD', 'SMK PTJ'];

    public const JENIS = ['sektor' => 'Sektor', 'sekolah_non_ptj' => 'Sekolah Bukan PTJ', 'smk_ptj' => 'SMK PTJ'];

    public function daerah(): array
    {
        return Ptj::query()->whereNotNull('daerah')->where('daerah', '<>', '')
            ->distinct()->orderBy('daerah')->pluck('daerah', 'daerah')->all();
    }

    public function create(string $section, array $fields, string $reason): Model
    {
        [$model, , $labels] = self::SECTIONS[$section];
        $record = new $model(array_intersect_key($fields, $labels));
        $this->audit->jalankan(Peranan::Superadmin, function () use ($record, $labels, $reason) {
            abort_unless($this->guard->actor()->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            DB::select('select pg_advisory_xact_lock(41620101, 8010)');
            $sameName = $record->newQuery()->where(fn ($query) => $query
                ->whereRaw('lower(nama) = lower(?)', [$record->nama])
                ->orWhereRaw('lower(nama_kanonik) = lower(?)', [$record->nama]));
            if ($record instanceof Ptj) {
                $record->kod_ptj = strtoupper($record->kod_ptj);
                if (($record->kategori === 'JPNT') !== ($record->daerah === 'JPNT')) {
                    throw ValidationException::withMessages(['daerah' => 'Pilih daerah yang sepadan dengan kategori PTJ.']);
                }
                if (Ptj::query()->whereRaw('upper(kod_ptj) = ?', [$record->kod_ptj])->exists()) {
                    throw ValidationException::withMessages(['kod_ptj' => 'Kod PTJ ini sudah digunakan.']);
                }
            } elseif ($record instanceof TempatBertugas) {
                $parent = Ptj::query()->whereKey($record->ptj_id)->whereNull('nyahaktif_pada')->lockForUpdate()->first();
                if ($parent === null) {
                    throw ValidationException::withMessages(['ptj_id' => 'Pilih PTJ yang masih aktif.']);
                }
                $allowed = match ($record->jenis) {
                    'sektor' => in_array($parent->kategori, ['JPNT', 'PPD'], true),
                    'sekolah_non_ptj' => $parent->kategori === 'PPD',
                    'smk_ptj' => $parent->kategori === 'SMK PTJ',
                };
                if (! $allowed) {
                    throw ValidationException::withMessages(['ptj_id' => 'Kategori PTJ tidak sepadan dengan jenis tempat bertugas.']);
                }
                $sameName->where('ptj_id', $parent->id)->where('jenis', $record->jenis);
                if ($record->jenis === 'smk_ptj' && ($record->nama !== $parent->namaKanonik()
                    || TempatBertugas::query()->where('ptj_id', $parent->id)->where('jenis', 'smk_ptj')->exists())) {
                    throw ValidationException::withMessages(['nama' => 'Gunakan nama kanonik PTJ. Hanya satu tempat bertugas SMK PTJ dibenarkan bagi setiap PTJ.']);
                }
            } elseif ($record->singkatan !== null && $record->newQuery()->where(fn ($query) => $query
                ->whereRaw('lower(singkatan) = lower(?)', [$record->singkatan])
                ->orWhereRaw('lower(singkatan_kanonik) = lower(?)', [$record->singkatan]))->exists()) {
                throw ValidationException::withMessages(['singkatan' => 'Singkatan ini sudah digunakan.']);
            }
            if ($sameName->exists()) {
                throw ValidationException::withMessages(['nama' => 'Nama rujukan ini sudah digunakan dalam skop yang sama.']);
            }

            $canonical = ['nama_kanonik' => $record->nama];
            if ($record instanceof AktivitiKewangan) {
                $canonical['singkatan_kanonik'] = $record->singkatan;
            }
            $record->forceFill($canonical)->save();

            return new PeristiwaAudit('organisation.reference.created', $record::class, (string) $record->getKey(),
                [], $record->only(array_keys($labels)), $reason, true);
        });

        return $record;
    }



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
            $record instanceof AktivitiKewangan => ['nama', 'singkatan'],
        };
    }

    public function revision(string $section, Model $record): string
    {
        return hash('sha256', json_encode([
            $record->getKey(), $record->only(array_keys(self::SECTIONS[$section][2])),
            $record->getRawOriginal('nyahaktif_pada'), (int) $record->semakan_kitar_hayat, $record->getRawOriginal('updated_at'),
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
            if ($record->nama_kanonik === null) {
                // A custom record keeps its original identity on the first display edit.
                $canonical = ['nama_kanonik' => $record->nama];
                if ($record instanceof AktivitiKewangan) {
                    $canonical['singkatan_kanonik'] = $record->singkatan;
                }
                $record->forceFill($canonical);
            }
            $record->fill($fields);
            $changed = array_keys($record->getDirty());
            $before = array_intersect_key($record->getOriginal(), array_flip($changed));
            $record->save();

            return new PeristiwaAudit('organisation.reference.updated', $record::class, (string) $id,
                $before, $record->only($changed), $reason, true);
        });
    }
}
