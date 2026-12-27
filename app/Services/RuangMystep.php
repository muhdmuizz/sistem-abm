<?php

namespace App\Services;

use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\ButiranAnggaran;
use App\Models\RekodAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RuangMystep
{
    public const CATEGORIES = [
        'MySTEP' => 'Pengurusan',
        'MySTEP - Guru Ganti' => 'Guru Ganti',
        'MySTEP - Pembantu Pengurusan Murid (PPM) Ganti' => 'Pembantu Pengurusan Murid',
    ];

    public function __construct(
        private RuangBidaPeruntukan $workspace,
        private KatalogDefinisiAnggaran $catalogue,
        private RuangAnggaran $scope,
        private KawalanPenyediaanKewangan $guard,
        private EditorAnggaran $editor,
    ) {}

    public function options(User $actor, Bidaan $bid): Collection
    {
        $eligible = $this->workspace->catalogue($actor, $bid)
            ->filter(fn ($os) => $os->kod_objek === '29000'
                && isset(self::CATEGORIES[$os->butiran_perbelanjaan])
                && $this->catalogue->untuk($os, $bid) instanceof DefinisiMystep);
        $estimates = $bid->anggaran()->whereIn('rujukan_os_id', $eligible->pluck('id'))->get()->keyBy('rujukan_os_id');

        return $eligible->mapWithKeys(fn ($os) => [
            self::CATEGORIES[$os->butiran_perbelanjaan] => ['os' => $os, 'estimate' => $estimates->get($os->id)],
        ]);
    }

    public function active(Collection $options): Collection
    {
        return $options->map(fn ($option) => $option['estimate'])->filter(fn ($estimate) => $estimate?->diaktifkan);
    }

    public function sources(User $actor, Bidaan $bid, Collection $estimates): Builder
    {
        return ButiranAnggaran::query()->where(function ($rows) use ($actor, $bid, $estimates) {
            $rows->whereRaw('1=0');
            foreach ($estimates as $estimate) {
                $ids = $this->scope->sources($actor, $bid, $estimate)->select('id')->without('tempatBertugas');
                $rows->orWhereIn('id', $ids);
            }
        });
    }

    public function history(User $actor, Bidaan $bid, Collection $estimates): Builder
    {
        return RekodAudit::query()->where(function ($rows) use ($actor, $bid, $estimates) {
            $rows->whereRaw('1=0');
            foreach ($estimates as $estimate) {
                $ids = $this->scope->history($actor, $bid, $estimate)->select('id')->without('pelaku');
                $rows->orWhereIn('id', $ids);
            }
        })->with('pelaku:id,name');
    }

    public function save(Bidaan $context, array $input): void
    {
        $data = Validator::make($input, [
            'semakan_bidaan' => 'required|integer|min:0',
            'semakan_anggaran' => 'required|integer|min:0',
            'draft_context' => 'required_with:operation_id|string|max:65536',
            'operation_id' => 'required_with:draft_context|uuid',
            'reason' => 'nullable|string|max:1000',
            'rekod' => 'present|array|list',
            'rekod.*' => 'array:butiran_id,semakan_butiran,tempat_bertugas_id,kategori1,tujuan,kategori2,tarikh_mula,tarikh_tamat,bil_unit',
            'rekod.*.butiran_id' => 'sometimes|required|integer|min:1|distinct',
            'rekod.*.semakan_butiran' => 'sometimes|required|integer|min:0',
            'rekod.*.tempat_bertugas_id' => 'required|integer|min:1',
            'rekod.*.kategori1' => 'nullable|string|max:128',
            'rekod.*.tujuan' => 'nullable|string|max:256',
            'rekod.*.kategori2' => 'nullable|string|max:128',
            'rekod.*.tarikh_mula' => 'nullable|string|max:10',
            'rekod.*.tarikh_tamat' => 'nullable|string|max:10',
            'rekod.*.bil_unit' => 'nullable|string|max:128',
            'padam' => 'present|array|list',
            'padam.*' => 'array:butiran_id,semakan_butiran',
            'padam.*.butiran_id' => 'required|integer|min:1|distinct',
            'padam.*.semakan_butiran' => 'required|integer|min:0',
        ])->validate();

        DB::transaction(function () use ($context, $data) {
            $actor = $this->guard->actor();
            $this->guard->prepareLocks($context->kitaran_id);
            $bid = Bidaan::whereKey($context->id)->lockForUpdate()->firstOrFail();
            $active = $this->active($this->options($actor, $bid));
            abort_if($active->isEmpty(), 409);
            $safe = app(DrafSimpanSelamat::class);
            $scope = 'mystep:'.$bid->id;
            // Replays contain no draft data; require a current preparation scope.
            if ($active->contains(fn ($estimate) => $this->editor->access($actor, $bid, $estimate)['editable'])
                && $safe->replay($scope, $data)) return;
            $ticket = $safe->ticket($bid, $data, $active);
            if ($ticket === null) {
                $this->guard->current($bid, (int) $data['semakan_bidaan'],
                    [\App\Enums\StatusBidaan::DalamPenyediaan, \App\Enums\StatusBidaan::Dikembalikan]);
                abort_if($active->first()->semakan !== (int) $data['semakan_anggaran'], 409);
            }
            abort_unless($bid->diaktifkan, 409);

            $ids = array_column($data['rekod'], 'butiran_id');
            $deleted = array_column($data['padam'], 'butiran_id');
            abort_if(array_intersect($ids, $deleted), 422);
            $existing = $this->sources($actor, $bid, $active)->whereIn('id', array_merge($ids, $deleted))
                ->get(['id', 'anggaran_id', 'semakan', 'tempat_bertugas_id', 'data_sumber'])->keyBy('id');
            $byEstimate = $active->keyBy('id');
            if ($ticket !== null) {
                $conflicts = [];
                foreach (array_merge($data['rekod'], $data['padam']) as $row) {
                    if (!isset($row['butiran_id'])) continue;
                    $original = $existing->get($row['butiran_id']);
                    if (!$original) $safe->unavailable($ticket, $row['butiran_id']);
                    $target = $byEstimate->get($original->anggaran_id);
                    $this->guard->authorise($actor, \App\Enums\Peranan::PenyediaAnggaran,
                        $bid->kitaran_id, $bid->ptj_id, $bid->aktiviti_kewangan_id, $target->rujukan_os_id,
                        $data['reason'] ?? null, $original->tempat_bertugas_id);
                    if ($original->semakan !== (int) ($row['semakan_butiran'] ?? -1)) {
                        $definition = $this->catalogue->untuk($target->rujukanOs, $bid);
                        if (! $definition->readable($original->data_sumber)) throw new DrafKonflik(DrafSimpanSelamat::CONTEXT_CHANGED);
                        $fields = array_column(array_filter($definition->displayColumns(), fn ($c) => $c['type'] !== 'output'), 'key');
                        $conflicts[] = ['butiran_id' => $original->id, 'semakan_butiran' => $original->semakan,
                            'tempat_bertugas_id' => $original->tempat_bertugas_id, 'tempat_bertugas' => $original->tempatBertugas->nama,
                            'saved' => array_intersect_key($definition->project($original->data_sumber), array_flip($fields))];
                    }
                }
                if ($conflicts) throw new DrafKonflik('Butiran yang sama telah berubah. Perubahan anda belum disimpan.', $conflicts);
            }
            $batches = [];
            foreach ($data['rekod'] as $i => $row) {
                $category = $row['kategori1'] ?? null;
                if (isset($row['butiran_id'])) {
                    $original = $existing->get($row['butiran_id']);
                    abort_unless($original, 404);
                    if (($original->data_sumber->kategori1 ?? null) !== $category) {
                        throw ValidationException::withMessages(["rekod.$i.kategori1" =>
                            'Kategori rekod tersimpan tidak boleh ditukar di sini.']);
                    }
                    $estimate = $byEstimate->get($original->anggaran_id);
                } else {
                    if (count(array_filter(array_diff_key($row, ['tempat_bertugas_id' => true]),
                        fn ($value) => $value !== null && $value !== '')) === 0) continue;
                    $estimate = $active->get($category ?? '');
                    if (!$estimate) {
                        throw ValidationException::withMessages(["rekod.$i.kategori1" =>
                            'Pilih kategori MySTEP yang aktif bagi Aktiviti Kewangan ini.']);
                    }
                }
                $batches[$estimate->id]['rekod'][$i] = $row;
            }
            foreach ($data['padam'] as $row) {
                $original = $existing->get($row['butiran_id']);
                abort_unless($original, 404);
                $batches[$original->anggaran_id]['padam'][] = $row;
            }

            ksort($batches);
            foreach ($batches as $estimateId => $batch) {
                $rows = $batch['rekod'] ?? [];
                $indices = array_keys($rows);
                try {
                    $this->editor->save($estimateId, [
                        'semakan_bidaan' => $bid->fresh()->semakan,
                        'semakan_anggaran' => $byEstimate->get($estimateId)->semakan,
                        'reason' => $data['reason'] ?? null,
                        'rekod' => array_values($rows),
                        'padam' => $batch['padam'] ?? [],
                    ]);
                } catch (ValidationException $exception) {
                    $errors = [];
                    foreach ($exception->errors() as $key => $messages) {
                        $key = preg_replace_callback('/^rekod\.(\d+)(?=\.|$)/',
                            fn ($match) => 'rekod.'.($indices[(int) $match[1]] ?? $match[1]), $key);
                        $errors[$key] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }
            }
            $safe->complete($scope, $data);
        });
    }
}
