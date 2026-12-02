<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\TempatBertugas;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Guarded persistence for one workplace in a permanent payroll draft. */
class DrafGajiEmolumen
{
    public function __construct(
        private KawalanPenyediaanKewangan $guard,
        private JejakAudit $audit,
        private SkopPeranan $roles,
    ) {}

    public function simpanTempat(
        int $bidId,
        int $revision,
        ?int $workplaceId,
        array $draftInput,
        ?string $reason = null,
    ): int {
        $validatedDraft = $this->validateDraft($draftInput);

        return DB::transaction(function () use ($bidId, $revision, $workplaceId, $validatedDraft, $reason) {
            [$bid, $authority, $overrides] = $this->authorise($bidId, $workplaceId, $reason);

            $identity = ['bidaan_id' => $bidId];
            $table = DB::table('draf_gaji_emolumen');
            $saved = (clone $table)->where($identity)->first();
            $current = (int) ($saved->revision ?? 0);
            $draft = $saved ? json_decode(Crypt::decryptString($saved->payload), true, flags: JSON_THROW_ON_ERROR) : [];
            $key = $workplaceId ?? ($bid->ptj->kategori === 'PPD' ? 'office' : 'default');
            if (($draft[$key] ?? null) === $validatedDraft && in_array($revision, [$current, $current - 1], true)) {
                return $current;
            }
            abort_unless($revision === $current, 409, 'Draf Gaji & Emolumen telah berubah. Muat semula sebelum meneruskan.');
            $draft[$key] = $validatedDraft;
            $payload = Crypt::encryptString(json_encode($draft, JSON_THROW_ON_ERROR));
            $next = $current + 1;

            $this->audit->jalankan(Peranan::PenyediaAnggaran, function () use (
                $table, $identity, $saved, $bid, $workplaceId, $payload, $current, $next, $authority, $overrides,
            ) {
                $table->updateOrInsert($identity, [
                    'revision' => $next,
                    'payload' => $payload,
                    'created_at' => $saved->created_at ?? now(),
                    'updated_at' => now(),
                ]);

                return new PeristiwaAudit(
                    'payroll.draft_saved', 'draf_gaji_emolumen', (string) $bid->id,
                    ['revision' => $current], ['revision' => $next, 'pintasan' => $overrides],
                    $authority['reason'] ?: 'Simpan draf Gaji & Emolumen.',
                    ptjId: $bid->ptj_id, aktivitiId: $bid->aktiviti_kewangan_id,
                    tempatBertugasId: $workplaceId, kitaranId: $bid->kitaran_id,
                );
            });

            return $next;
        });
    }

    public function bukaTempat(int $bidId, ?int $workplaceId, ?string $reason = null): array
    {
        return DB::transaction(function () use ($bidId, $workplaceId, $reason) {
            [$bid] = $this->authorise($bidId, $workplaceId, $reason);
            $saved = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bidId)->first();
            $draft = $saved ? json_decode(Crypt::decryptString($saved->payload), true, flags: JSON_THROW_ON_ERROR) : [];
            $key = $workplaceId ?? ($bid->ptj->kategori === 'PPD' ? 'office' : 'default');

            return ['revision' => (int) ($saved->revision ?? 0), 'draft' => $draft[$key] ?? null];
        });
    }

    private function authorise(int $bidId, ?int $workplaceId, ?string $reason): array
    {
        $actor = $this->guard->actor();
        $cycleId = Bidaan::findOrFail($bidId)->kitaran_id;
        $this->guard->prepareLocks($cycleId);
        $bid = Bidaan::with(['ptj', 'aktivitiKewangan'])->lockForUpdate()->findOrFail($bidId);
        abort_unless($bid->diaktifkan && $bid->status === StatusBidaan::DalamPenyediaan, 409);

        if ($workplaceId !== null) {
            abort_unless($bid->ptj->kategori === 'PPD' && TempatBertugas::whereKey($workplaceId)
                ->where('ptj_id', $bid->ptj_id)->where('jenis', '!=', 'sektor')->sharedLock()->first(), 403);
        } else {
            abort_unless($this->roles->meliputi(
                $actor->id, Peranan::PenyediaAnggaran, $bid->ptj_id, $bid->aktiviti_kewangan_id,
            ), 403);
            abort_if(
                $bid->ptj->kategori === 'PPD'
                    && $bid->aktivitiKewangan->singkatan !== 'PPN'
                    && $bid->aktivitiKewangan->nama !== 'Pengurusan Pentadbiran Negeri',
                403,
            );
        }

        $estimates = $bid->anggaran()->where('diaktifkan', true)->with('rujukanOs')->lockForUpdate()->get();
        $payroll = [];
        foreach ($estimates as $estimate) {
            if (in_array($estimate->rujukanOs->kod_objek, PengaktifanKewangan::PAYROLL_OS, true)) {
                $payroll[$estimate->rujukanOs->kod_objek] = $estimate->rujukan_os_id;
            }
        }
        abort_unless(count($payroll) === count(PengaktifanKewangan::PAYROLL_OS), 409);

        $overrides = [];
        foreach ($payroll as $osId) {
            $this->guard->catalogue($bid, $osId);
            $authority = $this->guard->authorise(
                $actor, Peranan::PenyediaAnggaran, $bid->kitaran_id, $bid->ptj_id,
                $bid->aktiviti_kewangan_id, $osId, $reason, $workplaceId,
            );
            $overrides[$osId] = $authority['override'];
        }

        return [$bid, $authority, $overrides];
    }

    private function validateDraft(array $input): array
    {
        $draft = Validator::make(['draft' => $input], [
            'draft' => 'required|array:jik,wizard,ketua',
            'draft.jik' => 'present|array|list|max:10000',
            'draft.jik.*' => 'required|array|list|size:4',
            'draft.jik.*.0' => 'present|nullable|string|max:200',
            'draft.jik.*.1' => 'present|nullable|integer|min:0|max:10000',
            'draft.jik.*.2' => 'present|nullable|integer|min:0|max:10000',
            'draft.jik.*.3' => 'required|uuid|distinct:ignore_case',
            'draft.wizard' => 'present|array|list|max:10000',
            'draft.wizard.*' => 'required|array:position,vacant,fields,other,jikId',
            'draft.wizard.*.position' => 'required|string|max:200',
            'draft.wizard.*.vacant' => 'required|boolean',
            'draft.wizard.*.fields' => 'required|array|list|size:8',
            'draft.wizard.*.fields.*' => 'present|nullable|string|max:200',
            'draft.wizard.*.other' => 'present|array|list|max:100',
            'draft.wizard.*.other.*' => 'required|array|list|size:2',
            'draft.wizard.*.other.*.*' => 'present|nullable|string|max:120',
            'draft.wizard.*.jikId' => 'required|uuid',
            'draft.ketua' => 'present|nullable|string|max:10',
        ])->validate()['draft'];

        $positions = [];
        foreach ($draft['jik'] as $index => [$position, $posts, $filled, $id]) {
            if ($posts !== null && $filled !== null && (int) $filled > (int) $posts) {
                throw ValidationException::withMessages([
                    "draft.jik.$index.2" => 'Bil. Pengisian tidak boleh melebihi Bil. Perjawatan.',
                ]);
            }
            $positions[strtolower($id)] = trim($position ?? '');
        }

        foreach ($draft['wizard'] as $index => $row) {
            if (($positions[strtolower($row['jikId'])] ?? null) !== $row['position']) {
                throw ValidationException::withMessages([
                    "draft.wizard.$index.jikId" => 'Butiran pegawai mesti sepadan dengan Jawatan dalam JIK.',
                ]);
            }
        }

        return $draft;
    }
}
