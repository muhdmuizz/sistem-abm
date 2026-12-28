<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class AliranSemakanBidaan
{
    public function __construct(
        private KawalanPenyediaanKewangan $guard,
        private SkopPeranan $scope,
        private JejakAudit $audit,
        private PembukaanFasa $phases,
    ) {}

    public function queueActivities(User $user): array
    {
        $roles = [Peranan::PenyeliaBidaan->value];
        if ($user->ptj?->kategori === 'JPNT') {
            $roles[] = Peranan::KetuaBidaan->value;
        }

        $ids = $user->penugasanPeranan()->whereIn('peranan', $roles)
            ->whereNotNull('aktiviti_kewangan_id')->pluck('aktiviti_kewangan_id')->unique();
        return \App\Models\AktivitiKewangan::whereIn('id',$ids)->susunHierarki()->get()
            ->filter(fn ($activity) => $activity->penggunaDalamSkop($user))
            ->pluck('id')->all();
    }

    public function reviewer(User $actor, Bidaan $bid): ?Peranan
    {
        foreach ([Peranan::KetuaBidaan, Peranan::PenyeliaBidaan] as $role) {
            if ($actor->penugasanPeranan->contains('peranan', $role)
                && $this->scope->meliputi($actor->id, $role, $bid->ptj_id, $bid->aktiviti_kewangan_id)) {
                return $role;
            }
        }

        return null;
    }

    public function reviewOpen(Bidaan $bid): bool
    {
        return ! $this->phases->dibenarkan($bid->kitaran_id, $bid->ptj_id, $bid->aktiviti_kewangan_id);
    }

    public function latest(int $bid): object
    {
        $submission = DB::table('penghantaran_bidaan')->where('bidaan_id', $bid)->orderByDesc('versi')->first();
        abort_unless($submission, 404);

        return $submission;
    }

    public function snapshot(object $submission): array
    {
        return json_decode(Crypt::decryptString($submission->snapshot), true, flags: JSON_THROW_ON_ERROR);
    }

    public function estimateAmount(array $estimate): BigDecimal
    {
        $amount = $estimate['amaun_gaji'] === null ? BigDecimal::zero() : BigDecimal::of($estimate['amaun_gaji']);
        foreach ($estimate['hasil_jik_pakaian'] ?? [] as $row) {
            $amount = $amount->plus($row['amaun']);
        }
        foreach ($estimate['butiran'] as $source) {
            foreach ($source['hasil'] as $output) {
                $amount = $amount->plus($output['amaun']);
            }
        }

        return $amount;
    }

    public function submittedTotal(array $snapshot): string
    {
        $total = BigDecimal::zero();
        foreach ($snapshot['anggaran'] as $estimate) {
            $total = $total->plus($this->estimateAmount($estimate));
        }

        return (string) $total;
    }

    public function decision(int $bidId, int $version, int $revision, string $action, ?string $reason, bool $preview = false): void
    {
        DB::transaction(function () use ($bidId, $version, $revision, $action, $reason, $preview) {
            $actor = $this->guard->actor();
            $cycle = Bidaan::whereKey($bidId)->value('kitaran_id');
            abort_unless($cycle, 404);
            $this->guard->prepareLocks($cycle);
            $bid = Bidaan::lockForUpdate()->findOrFail($bidId);
            $role = $this->reviewer($actor, $bid);
            $admin = $actor->penugasanPeranan->contains('peranan', Peranan::Superadmin);
            $allowed = match ($action) {
                'pulang' => $role !== null,
                'muktamad' => $role === Peranan::KetuaBidaan,
                'buka' => $admin,
                default => false,
            };
            abort_unless($allowed, 403);
            abort_if($action !== 'buka' && ! $this->reviewOpen($bid), 409, 'Semakan rasmi bermula selepas Fasa ditutup.');
            $this->guard->current($bid, $revision, [
                $action === 'buka' ? StatusBidaan::Muktamad : StatusBidaan::DalamSemakan,
            ]);
            $submission = $this->latest($bidId);
            abort_unless((int) $submission->versi === $version, 409, 'Versi penghantaran telah berubah.');
            $snapshot = $this->snapshot($submission);
            if ($action === 'muktamad') {
                $this->validateFinalisation($bid, $submission, $snapshot);
            }
            if ($preview) {
                return;
            }
            abort_if($action !== 'muktamad' && trim($reason ?? '') === '', 422, 'Alasan diperlukan.');

            $this->audit->jalankan($action === 'buka' ? Peranan::Superadmin : $role,
                function () use ($actor, $bid, $submission, $snapshot, $action, $reason, $version) {
                    $prior = $bid->status;
                    $next = match ($action) {
                        'pulang' => StatusBidaan::Dikembalikan,
                        'buka' => StatusBidaan::DalamPenyediaan,
                        'muktamad' => StatusBidaan::Muktamad,
                    };
                    if ($action !== 'muktamad') {
                        // The prior official amounts remain in the immutable submission.
                        foreach ($snapshot['anggaran'] as $estimate) {
                            $ids = array_column($estimate['butiran'], 'id');
                            foreach (array_chunk($ids, 500) as $chunk) {
                                DB::table('hasil_pengiraan')->whereIn('butiran_anggaran_id', $chunk)->delete();
                            }
                        }
                    }
                    DB::table('keputusan_bidaan')->insert([
                        'penghantaran_id' => $submission->id, 'pelaku_id' => $actor->id,
                        'tindakan' => $action, 'alasan' => $reason, 'berlaku_pada' => now(),
                    ]);
                    $bid->status = $next;
                    $bid->semakan++;
                    $bid->save();

                    return new PeristiwaAudit('bid.review.'.$action, Bidaan::class, (string) $bid->id,
                        ['status' => $prior->value], ['status' => $next->value], $reason,
                        wajibAlasan: $action !== 'muktamad', ptjId: $bid->ptj_id,
                        aktivitiId: $bid->aktiviti_kewangan_id, kitaranId: $bid->kitaran_id,
                        versiPenghantaran: $version);
                });
        });
    }

    private function validateFinalisation(Bidaan $bid, object $submission, array $snapshot): void
    {
        $expected = collect($snapshot['anggaran'])->pluck('id')->sort()->values()->all();
        $active = $bid->anggaran()->where('diaktifkan', true)->pluck('id')->sort()->values()->all();
        abort_unless($bid->diaktifkan && $expected !== [] && $expected === $active
            && $bid->semakan === $snapshot['bidaan']['semakan'] + 1, 422, 'Anggaran aktif tidak sepadan dengan penghantaran yang sah.');
        abort_if(DB::table('keputusan_bidaan')->where('penghantaran_id', $submission->id)
            ->where('tindakan', 'pulang')->exists(), 409, 'Bidaan ini telah dikembalikan.');
        $hasOpenDiscussion = DB::table('thread_semakan as thread')
            ->join('penghantaran_bidaan as submission', 'submission.id', '=', 'thread.penghantaran_id')
            ->where('submission.bidaan_id', $bid->id)->where('thread.terbuka', true)->exists();
        abort_if($hasOpenDiscussion, 422, 'Tutup semua Ulasan/ Kuiri terbuka sebelum memuktamadkan Bidaan.');

        foreach ($snapshot['anggaran'] as $estimate) {
            abort_unless($estimate['amaun_gaji'] !== null || ! empty($estimate['hasil_jik_pakaian']) || ($estimate['butiran'] !== []
                && collect($estimate['butiran'])->every(fn ($source) => $source['hasil'] !== [])),
                422, 'Semua OS aktif mesti mempunyai hasil rasmi dalam penghantaran.');
        }
    }

    public function changes(array $previous, array $current): array
    {
        $flatten = fn (array $snapshot) => collect($snapshot['anggaran'])
            ->flatMap(fn ($os) => collect($os['butiran'])->map(
                fn ($row) => $row + ['anggaran' => $os['id'], 'kod' => $os['kod_os'], 'tajuk' => $os['tajuk_os']]
            ))->keyBy('id');
        $before = $flatten($previous);
        $after = $flatten($current);
        $counts = ['Ditambah' => 0, 'Dipinda' => 0, 'Dipadam' => 0, 'Tiada Perubahan' => 0];
        $details = [];
        foreach ($before->keys()->merge($after->keys())->unique()->sort() as $id) {
            $old = $before->get($id);
            $new = $after->get($id);
            $kind = match (true) {
                $old === null => 'Ditambah',
                $new === null => 'Dipadam',
                ($old['data_sumber'] === $new['data_sumber'] && $old['hasil'] === $new['hasil']
                    && $old['tempat_bertugas_id'] === $new['tempat_bertugas_id']
                    && $old['program_aktiviti_id'] === $new['program_aktiviti_id']) => 'Tiada Perubahan',
                default => 'Dipinda',
            };
            $counts[$kind]++;
            if ($kind !== 'Tiada Perubahan') {
                $record = $new ?? $old;
                $details[$id] = [
                    'id' => $id, 'kind' => $kind, 'before' => $old, 'after' => $new,
                    'code' => $record['kod'], 'title' => $record['tajuk'],
                ];
            }
        }

        return ['counts' => $counts, 'details' => $details];
    }

    public function history(int $bid)
    {
        return DB::table('penghantaran_bidaan as submission')
            ->join('keputusan_bidaan as decision', 'decision.penghantaran_id', '=', 'submission.id')
            ->join('users as actor', 'actor.id', '=', 'decision.pelaku_id')
            ->where('submission.bidaan_id', $bid)->orderByDesc('submission.versi')->orderByDesc('decision.id')
            ->get(['submission.versi', 'decision.tindakan', 'decision.alasan', 'decision.berlaku_pada', 'actor.name as pelaku']);
    }
}
