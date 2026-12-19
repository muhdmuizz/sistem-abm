<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\RujukanOs;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UrusRujukanOs
{
    public function __construct(private JejakAudit $audit, private KawalanPenyediaanKewangan $guard) {}

    public function simpan(?int $id, array $fields, ?string $revision): void
    {
        try {
            $this->audit->jalankan(Peranan::Superadmin, function () use ($id, $fields, $revision) {
                $this->authoriseMutation();
                $record = $id === null ? new RujukanOs : $this->lockUnused($id, $revision);
                $before = $record->exists ? $record->only(['kod_objek', 'butiran_perbelanjaan']) : [];
                $record->fill($fields)->save();

                return new PeristiwaAudit(
                    $id === null ? 'os.reference.created' : 'os.reference.updated', RujukanOs::class, (string) $record->id,
                    $before, $record->only(['kod_objek', 'butiran_perbelanjaan']),
                );
            });
        } catch (QueryException $error) {
            if ($error->getCode() === '23505') {
                throw ValidationException::withMessages(['butiran_perbelanjaan' => 'Kod dan butiran OS ini sudah wujud.']);
            }
            throw $error;
        }
    }

    public function padam(int $id, string $revision): void
    {
        try {
            $this->audit->jalankan(Peranan::Superadmin, function () use ($id, $revision) {
                $this->authoriseMutation();
                $record = $this->lockUnused($id, $revision);
                $before = $record->only(['kod_objek', 'butiran_perbelanjaan', 'dikecualikan']);
                $record->delete();

                return new PeristiwaAudit('os.reference.deleted', RujukanOs::class, (string) $id, $before);
            });
        } catch (QueryException $error) {
            if ($error->getCode() === '23503') {
                abort(409, 'OS ini sudah digunakan dalam rekod lain.');
            }
            throw $error;
        }
    }

    private function authoriseMutation(): void
    {
        abort_unless($this->guard->actor()->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
        // Serialize against the financial and permission paths that attach catalogue references.
        DB::select('select pg_advisory_xact_lock(41620101, 8010)');
    }

    private function lockUnused(int $id, ?string $revision): RujukanOs
    {
        $record = RujukanOs::query()->denganPenggunaan()->lockForUpdate()->findOrFail($id);
        abort_if($record->sedangDigunakan(), 409, 'OS ini sudah digunakan dalam rekod lain.');
        abort_unless($record->semakanIdentiti() === $revision, 409, 'Butiran OS telah berubah. Muat semula sebelum meneruskan.');

        return $record;
    }
}
