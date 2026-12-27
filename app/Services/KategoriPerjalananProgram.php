<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\ButiranAnggaran;
use App\Models\ProgramAktiviti;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;

class KategoriPerjalananProgram
{
    public const ALL_GROUPS = 'semua';

    public function __construct(
        private KawalanPenyediaanKewangan $guard,
        private DrafButiranAnggaran $drafts,
        private TuntutanPerjalananBerkumpulan $claims,
    ) {}

    private const INPUTS = ['group', 'claim', 'lokasi', 'eligible', 'quantity', 'jarak', 'kadar'];

    public function apply(Bidaan $context, int $estimateId, int $programId, array $input): void
    {
        $data = Validator::make(['form' => $input], [
            'form' => 'required|array:semakan_bidaan,semakan_anggaran,semakan_butiran,butiran_id,tindakan,reason,claim,draft_context,operation_id',
            'form.semakan_bidaan' => 'required|integer|min:0',
            'form.semakan_anggaran' => 'required|integer|min:0',
            'form.butiran_id' => 'sometimes|required|integer|min:1',
            'form.semakan_butiran' => 'required_with:form.butiran_id|integer|min:0',
            'form.tindakan' => 'required|in:simpan,padam',
            'form.reason' => 'nullable|string|max:1000',
            'form.draft_context' => 'required_with:form.operation_id|string|max:65536',
            'form.operation_id' => 'required_with:form.draft_context|uuid',
            'form.claim' => 'required_if:form.tindakan,simpan|array:'.implode(',', [...self::INPUTS, 'group_rates']),
            'form.claim.group' => 'required_with:form.claim|string|max:100',
            'form.claim.claim' => 'required_with:form.claim|string|max:255',
            'form.claim.lokasi' => 'nullable|string|max:255',
            'form.claim.eligible' => 'nullable|integer|min:0',
            'form.claim.quantity' => 'nullable|string|max:128',
            'form.claim.jarak' => 'nullable|string|max:128',
            'form.claim.kadar' => 'nullable|string|max:128',
            'form.claim.group_rates' => 'sometimes|array',
            'form.claim.group_rates.*' => 'nullable|string|max:128',
        ])->validate()['form'];

        DB::transaction(function () use ($context, $estimateId, $programId, $data) {
            $actor = $this->guard->actor();
            $this->guard->prepareLocks($context->kitaran_id);
            $bid = Bidaan::whereKey($context->id)->lockForUpdate()->firstOrFail();
            $estimate = $bid->anggaran()->whereKey($estimateId)->lockForUpdate()->firstOrFail();
            $program = $bid->programAktiviti()->whereKey($programId)->lockForUpdate()->firstOrFail();
            $os = $this->guard->catalogue($bid, $estimate->rujukan_os_id);
            $definition = app(KatalogDefinisiAnggaran::class)->untuk($os, $bid);
            abort_unless($definition instanceof DefinisiPerjalanan && in_array($os->id, $program->os_terpilih ?? [], true), 404);
            $reason = $data['reason'] ?? null;
            $this->guard->authorise($actor, Peranan::PenyediaAnggaran, $bid->kitaran_id, $bid->ptj_id,
                $bid->aktiviti_kewangan_id, $os->id, $reason, $program->tempat_bertugas_id);
            $safe = app(DrafSimpanSelamat::class);
            $scope = 'travel:'.$bid->id.':'.$estimate->id.':'.$program->id;
            if ($safe->replay($scope, $data)) return;
            $ticket = $safe->ticket($bid, $data, [$estimate], $program);
            if ($ticket === null) {
                $this->guard->current($bid, (int) $data['semakan_bidaan'], [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan]);
                abort_unless($estimate->semakan === (int) $data['semakan_anggaran'], 409);
            }
            abort_unless($bid->diaktifkan && $estimate->diaktifkan, 409);

            $rows = $estimate->butiran()->where('program_aktiviti_id', $program->id);
            $existing = isset($data['butiran_id']) ? (clone $rows)->whereKey($data['butiran_id'])->firstOrFail() : null;
            abort_if($existing && ($existing->data_sumber->definition ?? null) !== TuntutanPerjalananBerkumpulan::VERSION, 409,
                'Butiran individu lama dikekalkan untuk semakan.');
            abort_if($existing && $existing->semakan !== (int) $data['semakan_butiran'], 409);

            if ($data['tindakan'] === 'padam') {
                abort_unless($existing, 422);
                $this->drafts->padam($estimateId, $existing->id, [
                    'semakan_bidaan' => $bid->semakan, 'semakan_anggaran' => $estimate->semakan,
                    'semakan_butiran' => $existing->semakan, 'reason' => $reason,
                ], true);

                $safe->complete($scope, $data);
                return;
            }

            if ($this->hasLegacy($estimate, $program)) {
                throw ValidationException::withMessages(['claim.group' => 'Semak butiran individu lama sebelum menyediakan tuntutan berkumpulan bagi program ini.']);
            }
            if ($data['claim']['group'] === self::ALL_GROUPS) {
                if ($existing || isset($data['claim']['eligible']) || isset($data['claim']['kadar'])) {
                    throw ValidationException::withMessages(['claim.group' => 'Semua Kumpulan hanya terpakai untuk tuntutan baharu.']);
                }
                $this->saveForAllGroups($bid, $estimate, $program, $definition, $data['claim'], $reason);
                $safe->complete($scope, $data);
                return;
            }
            if (isset($data['claim']['group_rates'])) {
                throw ValidationException::withMessages(['claim.group' => 'Kadar mengikut kumpulan hanya terpakai untuk Semua Kumpulan.']);
            }
            $source = $this->claims->source($data['claim'], $program, $definition);
            $this->save($bid, $estimate, $program, $source, $existing, $reason);
            $safe->complete($scope, $data);
        });
    }

    private function saveForAllGroups(Bidaan $bid, Anggaran $estimate, ProgramAktiviti $program, DefinisiPerjalanan $definition, array $input, ?string $reason): void
    {
        $occupied = $estimate->butiran()->where('program_aktiviti_id', $program->id)
            ->whereNotNull('program_slot')->pluck('program_slot')->flip();
        $rates = $input['group_rates'] ?? [];
        unset($input['group_rates']);
        $newClaims = [];
        foreach ($this->claims->groups($program) as $key => $group) {
            if ($occupied->has($this->claims->slot((object) ['group' => $key, 'claim' => $input['claim']]))) {
                continue;
            }
            $reference = $this->claims->rate((object) [
                'claim' => $input['claim'], 'grade' => $group['grade'], 'lokasi' => $input['lokasi'] ?? null,
            ], $definition);
            if ($reference === null) {
                throw ValidationException::withMessages(['claim.lokasi' => 'Pilih lokasi yang mempunyai kadar rujukan bagi setiap kumpulan baharu.']);
            }
            $newClaims[] = $this->claims->source(array_replace($input, [
                'group' => $key, 'kadar' => $rates[$key] ?? null,
            ]), $program, $definition);
            unset($rates[$key]);
        }
        if ($rates || !$newClaims) {
            throw ValidationException::withMessages(['claim.group' => 'Tiada gabungan tuntutan baharu yang sepadan. Semak semula kumpulan dan kadar.']);
        }

        foreach ($newClaims as $source) {
            $this->save($bid->refresh(), $estimate->refresh(), $program, $source, null, $reason);
        }
    }

    public function hasLegacy(Anggaran $estimate, ProgramAktiviti $program): bool
    {
        return $estimate->butiran()->where('program_aktiviti_id', $program->id)
            ->where(fn ($rows) => $rows->whereNull('data_sumber->definition')
                ->orWhere('data_sumber->definition', '<>', TuntutanPerjalananBerkumpulan::VERSION))->exists();
    }

    public function sync(Bidaan $bid, Anggaran $estimate, ProgramAktiviti $program, DefinisiPerjalanan $definition, ?string $reason): void
    {
        $rows = $estimate->butiran()->where('program_aktiviti_id', $program->id)
            ->where('data_sumber->definition', TuntutanPerjalananBerkumpulan::VERSION)->get();
        foreach ($rows as $row) {
            $saved = $row->data_sumber;
            $input = Arr::only((array) $saved, self::INPUTS);
            if ($this->claims->mileage($saved->claim) || ($saved->automatic ?? false)) {
                unset($input['eligible']);
            }
            $source = $this->claims->source($input, $program, $definition, sync: true);
            $this->save($bid->fresh(), $estimate->fresh(), $program, $source, $row, $reason);
        }
    }

    private function save(Bidaan $bid, Anggaran $estimate, ProgramAktiviti $program, stdClass $source, ?ButiranAnggaran $existing, ?string $reason): void
    {
        $slot = $this->claims->slot($source);
        if ($estimate->butiran()->where('program_aktiviti_id', $program->id)->where('program_slot', $slot)
            ->when($existing, fn ($rows) => $rows->whereKeyNot($existing->id))->exists()) {
            throw ValidationException::withMessages(['claim.claim' => 'Gabungan tuntutan dan kumpulan ini sudah tersedia bagi program tersebut.']);
        }

        $this->drafts->simpan($estimate->id, $existing?->id, [
            'semakan_bidaan' => $bid->semakan, 'semakan_anggaran' => $estimate->semakan,
            'program_aktiviti_id' => $program->id, 'tempat_bertugas_id' => $program->tempat_bertugas_id,
            'data_sumber' => $source, 'reason' => $reason,
        ] + ($existing ? ['semakan_butiran' => $existing->semakan] : []), $slot, $source->grade);
    }
}
