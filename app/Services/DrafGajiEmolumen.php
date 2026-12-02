<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Internal write service. Callers must validate the payroll fields before saving. */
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
        array $validatedDraft,
        ?string $reason = null,
    ): int {
        return DB::transaction(function () use ($bidId, $revision, $workplaceId, $validatedDraft, $reason) {
            $actor = $this->guard->actor();
            $cycleId = Bidaan::findOrFail($bidId)->kitaran_id;
            $this->guard->prepareLocks($cycleId);
            $bid = Bidaan::with(['ptj', 'aktivitiKewangan'])->lockForUpdate()->findOrFail($bidId);
            abort_unless($bid->diaktifkan && $bid->status === StatusBidaan::DalamPenyediaan, 409);

            if ($workplaceId === null) {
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
}
