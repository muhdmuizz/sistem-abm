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

    public function pindaLabel(int $id,string $label,string $revision,string $reason): void
    {
        $this->audit->jalankan(Peranan::Superadmin,function()use($id,$label,$revision,$reason){
            $this->authoriseMutation();
            $row=RujukanOs::query()->lockForUpdate()->findOrFail($id);
            abort_unless(hash_equals($row->semakanIdentiti(),$revision),409,'Rujukan OS telah berubah. Muat semula.');
            $label=trim($label);
            if ($label==='' || RujukanOs::whereKeyNot($id)->where('kod_objek',$row->kod_objek)->where(fn($q)=>$q->whereRaw('lower(butiran_perbelanjaan)=lower(?)',[$label])->orWhereRaw('lower(nama_paparan)=lower(?)',[$label]))->exists()) {
                throw ValidationException::withMessages(['nama_paparan'=>'Gunakan nama paparan unik untuk kod objek ini.']);
            }
            $before=['nama_paparan'=>$row->nama_paparan];
            $row->forceFill(['nama_paparan'=>$label===$row->butiran_perbelanjaan?null:$label])->save();
            return new PeristiwaAudit('os.reference.label_updated',RujukanOs::class,(string)$id,$before,['nama_paparan'=>$row->nama_paparan],$reason,true);
        });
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
