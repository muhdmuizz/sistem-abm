<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\TempatBertugas;
use Brick\Math\BigDecimal;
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
        private KiraDrafGaji $calculator,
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
            $before = $draft;
            app(RujukanJawatan::class)->validatePayroll($draft[$key] ?? [], $validatedDraft);
            $draft[$key] = $validatedDraft;
            KitarHayatRujukanOrganisasi::rekodPilihanGaji($bid->ptj_id, $before, $draft);
            return $this->persist($bid, $workplaceId, $saved, $draft, $current, $authority, $overrides);
        });
    }

    public function bukaTempat(int $bidId, ?int $workplaceId, ?string $reason = null): array
    {
        return DB::transaction(function () use ($bidId, $workplaceId, $reason) {
            [$bid, $authority, $overrides] = $this->authorise($bidId, $workplaceId, $reason);
            $saved = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bidId)->first();
            $draft = $saved ? json_decode(Crypt::decryptString($saved->payload), true, flags: JSON_THROW_ON_ERROR) : [];
            $key = $workplaceId ?? ($bid->ptj->kategori === 'PPD' ? 'office' : 'default');
            $this->auditOverrideOpen($bid, $workplaceId, $authority, $overrides);

            return [
                'revision' => (int) ($saved->revision ?? 0),
                'draft' => $draft[$key] ?? null,
                'totals' => $draft['totals'][$key] ?? (isset($draft[$key]) ? $this->calculator->kira($draft[$key], $this->district($bid), $this->personnelRates($bid), $this->allowanceRates($bid)) : null),
            ];
        });
    }

    private function auditOverrideOpen(Bidaan $bid, ?int $workplaceId, array $authority, array $overrides): void
    {
        if (! array_filter($overrides, fn (array $flags) => in_array(true, $flags, true))) {
            return;
        }
        $this->audit->jalankan(Peranan::PenyediaAnggaran, fn () => new PeristiwaAudit(
            'payroll.draft_opened_override', 'draf_gaji_emolumen', (string) $bid->id,
            selepas: ['pintasan' => $overrides], alasan: $authority['reason'], wajibAlasan: true,
            ptjId: $bid->ptj_id, aktivitiId: $bid->aktiviti_kewangan_id,
            tempatBertugasId: $workplaceId, kitaranId: $bid->kitaran_id,
        ));
    }

    private function persist(
        Bidaan $bid, ?int $workplaceId, ?object $saved, array $draft, int $current, array $authority, array $overrides,
    ): int {
        $table = DB::table('draf_gaji_emolumen');
        $identity = ['bidaan_id' => $bid->id];
        $district = $this->district($bid);
        $keys = $bid->ptj->kategori === 'PPD' ? $this->summaryKeys($bid) : ['default'];
        $draft['totals'] = [];
        $personnelRates = $this->personnelRates($bid);
        foreach (array_intersect_key($draft, array_flip($keys)) as $key => $workplaceDraft) {
            $draft['totals'][$key] = $this->calculator->kira($workplaceDraft, $district, $personnelRates, $this->allowanceRates($bid));
        }
        $selected = $bid->ptj->kategori === 'PPD'
            ? array_values(array_intersect($draft['included'] ?? array_keys($draft['totals']), $keys))
            : ['default'];
        $outputs = $this->anggaranOutputs($bid, $draft['totals'], $selected, $current + 1);
        $payload = Crypt::encryptString(json_encode($draft, JSON_THROW_ON_ERROR));
        $next = $current + 1;

        $this->audit->jalankan(Peranan::PenyediaAnggaran, function () use (
            $table, $identity, $saved, $bid, $workplaceId, $payload, $current, $next, $authority, $overrides, $outputs,
        ) {
            $table->updateOrInsert($identity, [
                'revision' => $next,
                'payload' => $payload,
                'created_at' => $saved->created_at ?? now(),
                'updated_at' => now(),
            ]);

            DB::table('hasil_gaji_anggaran')->upsert($outputs, ['anggaran_id'], ['semakan_draf', 'amaun']);

            return new PeristiwaAudit(
                'payroll.draft_saved', 'draf_gaji_emolumen', (string) $bid->id,
                ['revision' => $current], ['revision' => $next, 'pintasan' => $overrides],
                $authority['reason'] ?: 'Simpan draf Gaji & Emolumen.',
                ptjId: $bid->ptj_id, aktivitiId: $bid->aktiviti_kewangan_id,
                tempatBertugasId: $workplaceId, kitaranId: $bid->kitaran_id,
            );
        });

        return $next;
    }

    private function anggaranOutputs(Bidaan $bid, array $totals, array $selected, int $revision): array
    {
        $estimates = $bid->anggaran()->where('diaktifkan', true)->with('rujukanOs')->get();
        $outputs = [];
        foreach ($estimates as $estimate) {
            $code = $estimate->rujukanOs->kod_objek;
            if (! in_array($code, PengaktifanKewangan::PAYROLL_OS, true)) {
                continue;
            }
            $amount = $selected === [] ? null : BigDecimal::zero();
            foreach ($selected as $key) {
                $workplaceAmount = $totals[$key]['os'.$code] ?? null;
                if ($workplaceAmount === null) {
                    $amount = null;
                    break;
                }
                $amount = $amount->plus($workplaceAmount);
            }
            $outputs[] = [
                'anggaran_id' => $estimate->id,
                'semakan_draf' => $revision,
                'amaun' => $amount === null ? null : (string) $amount->toScale(2),
            ];
        }

        return $outputs;
    }

    public function bukaRumusan(int $bidId, ?string $reason = null): array
    {
        return DB::transaction(function () use ($bidId, $reason) {
            [$bid, $authority, $overrides] = $this->authorise($bidId, null, $reason, true);
            $allowed = $this->summaryKeys($bid);
            $saved = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bidId)->first();
            $stored = $saved ? json_decode(Crypt::decryptString($saved->payload), true, flags: JSON_THROW_ON_ERROR) : [];
            $included = array_values(array_intersect($stored['included'] ?? array_map('strval', array_keys($stored)), $allowed));
            $totals = array_intersect_key($stored['totals'] ?? [], array_flip($included));
            $personnelRates = $this->personnelRates($bid);
            foreach ($included as $key) {
                if (! isset($totals[$key]) && isset($stored[$key])) {
                    $totals[$key] = $this->calculator->kira($stored[$key], $this->district($bid), $personnelRates, $this->allowanceRates($bid));
                }
            }
            unset($stored['included'], $stored['totals']);
            $this->auditOverrideOpen($bid, null, $authority, $overrides);

            return [
                'revision' => (int) ($saved->revision ?? 0),
                'draft' => ['included' => $included, 'workplaces' => array_intersect_key($stored, array_flip($allowed))],
                'totals' => $totals,
            ];
        });
    }

    public function simpanRumusan(int $bidId, int $revision, array $snapshot, ?string $reason): int
    {
        $data = Validator::make(['snapshot' => $snapshot], [
            'snapshot' => 'required|array:included,workplaces',
            'snapshot.included' => 'present|array|list|max:1000',
            'snapshot.included.*' => 'required|string|distinct',
            'snapshot.workplaces' => 'present|array|max:1000',
            'snapshot.workplaces.*' => 'required|array',
        ])->validate()['snapshot'];

        return DB::transaction(function () use ($bidId, $revision, $data, $reason) {
            [$bid, $authority, $overrides] = $this->authorise($bidId, null, $reason, true);
            $allowed = $this->summaryKeys($bid);
            abort_if(array_diff($data['included'], $allowed) || array_diff(array_keys($data['workplaces']), $allowed), 403);
            $saved = DB::table('draf_gaji_emolumen')->where('bidaan_id', $bidId)->first();
            $current = (int) ($saved->revision ?? 0);
            $stored = $saved ? json_decode(Crypt::decryptString($saved->payload), true, flags: JSON_THROW_ON_ERROR) : [];
            $next = $stored;
            $next['included'] = $data['included'];
            foreach ($data['workplaces'] as $key => $input) {
                $next[$key] = $this->validateDraft($input);
            }
            if ($next === $stored && in_array($revision, [$current, $current - 1], true)) {
                return $current;
            }
            abort_unless($revision === $current, 409, 'Draf Gaji & Emolumen telah berubah. Muat semula sebelum meneruskan.');

            KitarHayatRujukanOrganisasi::rekodPilihanGaji($bid->ptj_id, $stored, $next);

            return $this->persist($bid, null, $saved, $next, $current, $authority, $overrides);
        });
    }

    private function personnelRates(Bidaan $bid): array
    {
        return app(RujukanKadarBerkongsi::class)->overrides('personnel', $bid->kitaran_id);
    }

    private function allowanceRates(Bidaan $bid): array
    {
        return app(RujukanKadarBerkongsi::class)->overrides('allowance', $bid->kitaran_id);
    }
    private function district(Bidaan $bid): string
    {
        return app(RujukanStrukturBerkitaran::class)->district($bid);
    }

    private function summaryKeys(Bidaan $bid): array
    {
        $keys = RujukanIpg::payrollWorkplaces(TempatBertugas::where('ptj_id', $bid->ptj_id), $bid->aktivitiKewangan)
            ->sharedLock()->pluck('id')->map(fn ($id) => (string) $id)->all();
        if ($this->isPpn($bid)) {
            $keys[] = 'office';
        }

        return $keys;
    }

    private function isPpn(Bidaan $bid): bool
    {
        return $bid->aktivitiKewangan->ialahPpnKanonik();
    }

    private function authorise(int $bidId, ?int $workplaceId, ?string $reason, bool $summary = false): array
    {
        $actor = $this->guard->actor();
        $cycleId = Bidaan::findOrFail($bidId)->kitaran_id;
        $this->guard->prepareLocks($cycleId);
        $bid = Bidaan::with(['ptj', 'aktivitiKewangan'])->lockForUpdate()->findOrFail($bidId);
        abort_unless($bid->diaktifkan && in_array($bid->status, [
            StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan,
        ], true), 409);

        abort_if($summary && $bid->ptj->kategori !== 'PPD', 403);
        if ($workplaceId !== null) {
            abort_unless($bid->ptj->kategori === 'PPD' && RujukanIpg::payrollWorkplaces(TempatBertugas::whereKey($workplaceId)
                ->where('ptj_id', $bid->ptj_id), $bid->aktivitiKewangan)->sharedLock()->first(), 403);
        } else {
            abort_unless($this->roles->meliputi(
                $actor->id, Peranan::PenyediaAnggaran, $bid->ptj_id, $bid->aktiviti_kewangan_id,
            ), 403);
            abort_if(
                ! $summary && $bid->ptj->kategori === 'PPD' && ! $this->isPpn($bid),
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
            'draft.wizard.*' => 'required|array:position,vacant,fields,other,jikId,no_kp',
            'draft.wizard.*.position' => 'required|string|max:200',
            'draft.wizard.*.vacant' => 'required|boolean',
            'draft.wizard.*.fields' => 'required|array|list|size:8',
            'draft.wizard.*.fields.*' => 'present|nullable|string|max:200',
            'draft.wizard.*.no_kp' => ['sometimes', 'nullable', 'bail', 'string', 'regex:/^(?:[0-9]{12}|[0-9]{6}-[0-9]{2}-[0-9]{4})$/D'],
            'draft.wizard.*.other' => 'present|array|list|max:100',
            'draft.wizard.*.other.*' => 'required|array|list|size:2',
            'draft.wizard.*.other.*.*' => 'present|nullable|string|max:120',
            'draft.wizard.*.jikId' => 'required|uuid',
            'draft.ketua' => 'present|nullable|string|max:10',
        ], [
            'draft.wizard.*.no_kp.string' => 'No. Kad Pengenalan mesti dalam format 000000-00-0000.',
            'draft.wizard.*.no_kp.regex' => 'No. Kad Pengenalan mesti dalam format 000000-00-0000.',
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
            // A personnel identifier is optional metadata, never part of the eight salary fields.
            // Leave old/blank rows unchanged and retain leading zeros in the encrypted payload.
            $noKp = $row['no_kp'] ?? null;
            if ($noKp === null || $noKp === '') {
                unset($draft['wizard'][$index]['no_kp']);
            } else {
                if ($row['vacant']) {
                    throw ValidationException::withMessages([
                        "draft.wizard.$index.no_kp" => 'Jawatan kosong tidak boleh mempunyai No. Kad Pengenalan.',
                    ]);
                }
                $draft['wizard'][$index]['no_kp'] = str_replace('-', '', $noKp);
            }
            if (($positions[strtolower($row['jikId'])] ?? null) !== $row['position']) {
                throw ValidationException::withMessages([
                    "draft.wizard.$index.jikId" => 'Butiran pegawai mesti sepadan dengan Jawatan dalam JIK.',
                ]);
            }
        }

        return $draft;
    }
}
