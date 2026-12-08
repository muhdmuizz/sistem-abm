<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KategoriPerjalananProgram
{
    public function apply(Bidaan $context, int $estimateId, int $programId, array $data): int
    {
        return DB::transaction(function () use ($context, $estimateId, $programId, $data) {
            $guard = app(KawalanPenyediaanKewangan::class);
            $guard->prepareLocks($context->kitaran_id);
            $bid = Bidaan::whereKey($context->id)->lockForUpdate()->firstOrFail();
            $estimate = $bid->anggaran()->whereKey($estimateId)->lockForUpdate()->firstOrFail();
            $program = $bid->programAktiviti()->whereKey($programId)->lockForUpdate()->firstOrFail();
            $guard->current($bid, (int) $data['semakan_bidaan'], [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan]);
            abort_unless($bid->diaktifkan && $estimate->diaktifkan && $estimate->semakan === (int) $data['semakan_anggaran'], 409);
            $os = $guard->catalogue($bid, $estimate->rujukan_os_id);
            $definition = app(KatalogDefinisiAnggaran::class)->untuk($os, $bid);
            abort_unless($definition instanceof DefinisiPerjalanan && in_array($os->id, $program->os_terpilih ?? [], true), 404);
            $reason = $data['reason'] ?? null;
            $guard->authorise($guard->actor(), Peranan::PenyediaAnggaran, $bid->kitaran_id, $bid->ptj_id,
                $bid->aktiviti_kewangan_id, $os->id, $reason, $program->tempat_bertugas_id);

            [$category, $component] = array_pad(explode('|', $data['kategori'], 2), 2, '');
            abort_unless(isset($definition->references()[$category][$component]), 422);
            $sources = $estimate->butiran()->where('program_aktiviti_id', $programId)->whereNotNull('program_slot')->get();
            $people = $sources->filter(fn ($s) => preg_match('/^person:\d+:\d+$/D', $s->program_slot));
            if ($data['skop'] === 'dipilih') {
                $ids = $data['pilihan'] ?? [];
                $people = $people->whereIn('id', $ids);
                abort_unless($people->isNotEmpty() && $people->count() === count($ids), 422, 'Pilih baris peserta dalam program ini.');
            }
            $byPerson = $sources->groupBy(fn ($s) => explode('~', $s->program_slot)[0]);
            $count = 0;
            foreach ($people as $person) {
                $claims = $byPerson[$person->program_slot];
                if ($claims->contains(fn ($s) => $s->data_sumber->kategori1 === $category && ($s->data_sumber->kategori2 ?? '') === $component)) continue;
                $filled = !empty($person->data_sumber->kategori1);
                if ($filled && $data['tindakan'] === 'kosong') continue;
                $additional = $filled && $data['tindakan'] === 'tambah';
                abort_unless($definition->readable($person->data_sumber), 409);
                $row = get_object_vars($person->data_sumber);
                unset($row['definition']);
                if ($filled) {
                    $row = array_intersect_key($row, array_flip(['nama', 'jawatan', 'gred']));
                }
                $row['kategori1'] = $category;
                $row['kategori2'] = $component ?: null;
                $row = JanaButiranProgram::inherit($row, $program, $definition, $person->program_grade);
                $validated = $definition->validate([$row])[0];
                $payload = ['semakan_bidaan'=>$bid->fresh()->semakan, 'semakan_anggaran'=>$estimate->fresh()->semakan,
                    'program_aktiviti_id'=>$programId, 'tempat_bertugas_id'=>$program->tempat_bertugas_id,
                    'data_sumber'=>$definition->source($validated), 'reason'=>$reason];
                if (!$additional) $payload['semakan_butiran'] = $person->semakan;
                $slot = $additional ? $person->program_slot.'~'.Str::uuid() : $person->program_slot;
                app(DrafButiranAnggaran::class)->simpan($estimateId, $additional ? null : $person->id, $payload, $slot, $person->program_grade);
                $count++;
            }
            return $count;
        });
    }
}
