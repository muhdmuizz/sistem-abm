<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\Bidaan;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PerbincanganBidaan
{
    public function __construct(
        private AliranSemakanBidaan $workflow,
        private KawalanPenyediaanKewangan $guard,
        private SkopPeranan $scope,
        private AksesPeruntukan $access,
        private JejakAudit $audit,
    ) {}

    public function visible(User $actor, Bidaan $bid): Builder
    {
        $query = DB::table('thread_semakan as thread')
            ->join('penghantaran_bidaan as submission', 'submission.id', '=', 'thread.penghantaran_id')
            ->where('submission.bidaan_id', $bid->id)
            ->select('thread.*', 'submission.versi');
        if ($this->workflow->reviewer($actor, $bid) || $actor->penugasanPeranan->contains('peranan', Peranan::Superadmin)) {
            return $query;
        }

        abort_unless($this->access->bolehAksesAktiviti($bid->ptj_id, $bid->aktiviti_kewangan_id), 403);
        $wide = $this->preparer($actor, $bid);
        $local = $actor->tempat_bertugas_id && $this->preparer($actor, $bid, $actor->tempat_bertugas_id);
        abort_unless($wide || $local, 403);
        $place = $wide === Peranan::PenyediaBidaan ? null :
            $this->access->tempatSkopPenyedia($actor, $bid->ptj_id, $bid->aktiviti_kewangan_id);
        abort_unless($this->access->bolehAksesAktiviti($bid->ptj_id, $bid->aktiviti_kewangan_id, $place), 403);
        $allowed = $bid->anggaran()->get(['id', 'rujukan_os_id'])->filter(fn ($estimate) =>
            $this->access->bolehAksesOs($bid->ptj_id, $bid->aktiviti_kewangan_id, $estimate->rujukan_os_id, $place))->modelKeys();

        return $query->where(function (Builder $scope) use ($wide, $actor, $allowed) {
            $scope->whereIn('thread.anggaran_id', $allowed);
            if ($wide) {
                $scope->orWhereNull('thread.anggaran_id');
            } else {
                $scope->where('thread.tempat_bertugas_id', $actor->tempat_bertugas_id);
            }
        });
    }

    private function preparer(User $actor, Bidaan $bid, ?int $place = null): ?Peranan
    {
        foreach ([Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran] as $role) {
            if ($actor->penugasanPeranan->contains('peranan', $role)
                && $this->scope->meliputi($actor->id, $role, $bid->ptj_id, $bid->aktiviti_kewangan_id, $place)) {
                return $role;
            }
        }

        return null;
    }

    public function write(int $bidId, array $input, ?int $threadId = null): int
    {
        return DB::transaction(function () use ($bidId, $input, $threadId) {
            $actor = $this->guard->actor();
            $this->guard->prepareLocks(Bidaan::findOrFail($bidId)->kitaran_id);
            $bid = Bidaan::lockForUpdate()->findOrFail($bidId);
            abort_unless(in_array($bid->status, [StatusBidaan::DalamSemakan, StatusBidaan::Dikembalikan], true), 409);
            $submission = $this->workflow->latest($bidId);
            abort_unless((int) $submission->versi === (int) $input['versi'], 409, 'Versi penghantaran telah berubah.');
            $reviewer = $this->workflow->reviewer($actor, $bid);
            $thread = $threadId === null ? null : $this->visible($actor, $bid)->where('thread.id', $threadId)->first();
            abort_if($threadId !== null && ! $thread, 404);
            $action = $thread ? $input['tindakan'] : 'mula';
            $role = $reviewer ?? ($action === 'balas' ? $this->preparer($actor, $bid, $thread->tempat_bertugas_id) : null);
            abort_unless($role, 403);
            if ($thread) {
                abort_if(
                    ($action === 'balas' || $action === 'tutup') && ! $thread->terbuka
                    || $action === 'buka' && $thread->terbuka,
                    409, 'Status Ulasan/ Kuiri telah berubah.'
                );
            }

            $estimateId = $thread?->anggaran_id ?? ($input['anggaran'] ?? null);
            $sourceId = $thread?->butiran_id ?? ($input['butiran'] ?? null);
            $place = $thread?->tempat_bertugas_id;
            if (! $thread && $estimateId !== null) {
                $snapshot = $this->workflow->snapshot($submission);
                $estimate = collect($snapshot['anggaran'])->firstWhere('id', (int) $estimateId);
                abort_unless($estimate, 404);
                if ($sourceId !== null) {
                    $source = collect($estimate['butiran'])->firstWhere('id', (int) $sourceId);
                    abort_unless($source, 404);
                    $place = $source['tempat_bertugas_id'];
                }
            }
            abort_if($sourceId !== null && $estimateId === null, 422);
            $id = $threadId;
            $this->audit->jalankan($role, function () use ($actor, $bid, $submission, $thread, $action, $role, $input, $estimateId, $sourceId, $place, &$id) {
                if ($thread === null) {
                    $id = DB::table('thread_semakan')->insertGetId([
                        'penghantaran_id' => $submission->id, 'anggaran_id' => $estimateId,
                        'butiran_id' => $sourceId, 'tempat_bertugas_id' => $place,
                    ]);
                } elseif ($action !== 'balas') {
                    DB::table('thread_semakan')->where('id', $id)->update(['terbuka' => $action === 'buka']);
                }
                DB::table('catatan_semakan')->insert([
                    'thread_id' => $id, 'penghantaran_id' => $submission->id, 'pelaku_id' => $actor->id,
                    'nama_pelaku' => $actor->name, 'peranan' => $role->value, 'tindakan' => $action,
                    'mesej' => $input['mesej'] ?? null, 'berlaku_pada' => now(),
                ]);

                return new PeristiwaAudit('review.thread.'.$action, 'thread_semakan', (string) $id,
                    selepas: ['anggaran_id' => $estimateId, 'butiran_id' => $sourceId], ptjId: $bid->ptj_id,
                    aktivitiId: $bid->aktiviti_kewangan_id, tempatBertugasId: $place,
                    kitaranId: $bid->kitaran_id, versiPenghantaran: (int) $submission->versi);
            });

            return $id;
        });
    }

    public function messages(int $thread)
    {
        return DB::table('catatan_semakan as entry')
            ->join('penghantaran_bidaan as submission', 'submission.id', '=', 'entry.penghantaran_id')
            ->where('entry.thread_id', $thread)->orderBy('entry.id')
            ->select('entry.*', 'submission.versi')->paginate(20, pageName: 'mesej')->withQueryString();
    }
}
