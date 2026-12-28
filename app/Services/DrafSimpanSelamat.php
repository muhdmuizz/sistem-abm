<?php

namespace App\Services;

use App\Enums\StatusBidaan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\ProgramAktiviti;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Editing context and transaction-local, privacy-minimised mutation receipts.
 * Existing strict parent revisions remain authoritative for lifecycle/submission
 * and all callers without a v1 scoped draft ticket.
 */
final class DrafSimpanSelamat
{
    public const CONTEXT_CHANGED = 'Konteks penyediaan telah berubah. Perubahan anda belum disimpan.';
    public const PROGRAM_CHANGED = 'Program/ Aktiviti atau butiran berkaitan telah berubah. Semak sebelum meneruskan.';
    public const OPERATION_CHANGED = 'Percubaan simpan terdahulu telah diterima dengan butiran berbeza. Semak rekod tersimpan sebelum meneruskan.';

    /** @param iterable<Anggaran> $estimates @param iterable<ProgramAktiviti> $programmes */
    public function issue(Bidaan $bid, iterable $estimates = [], iterable $programmes = [], ?ProgramAktiviti $group = null, iterable $sources = [], ?array $captured = null): string
    {
        $programmeVersions = [];
        foreach ($programmes as $programme) {
            $id = is_array($programme) ? $programme['id'] : $programme->id;
            $revision = is_array($programme) ? $programme['semakan'] : $programme->semakan;
            $programmeVersions[(string) $id] = (int) $revision;
        }
        if ($group) $programmeVersions[(string) $group->id] = (int) $group->semakan;
        ksort($programmeVersions, SORT_STRING);
        $visible = [];
        foreach ($sources as $row) $visible[(string) $row['butiran_id']] = (int) $row['semakan_butiran'];
        return Crypt::encryptString(json_encode([
            'v' => 1, 'actor' => (int) Auth::id(), 'access' => (int) Auth::user()?->access_revision, 'context' => $captured ?? $this->context($bid, $estimates),
            'programmes' => $programmeVersions, 'visible' => $visible,
            'group' => $group ? [$group->id, $this->dependencies($group)] : null,
            'issued' => now()->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    /** @param iterable<Anggaran> $estimates */
    public function context(Bidaan $bid, iterable $estimates): array
    {
        $parents = [];
        foreach ($estimates as $estimate) {
            $parents[(string) $estimate->id] = [
                (int) $estimate->draft_epoch, (int) $estimate->rujukan_os_id,
                (int) $estimate->bidaan_id, (bool) $estimate->diaktifkan,
            ];
        }
        ksort($parents, SORT_STRING);
        // Phase administration changes are uncommon and intentionally conservative.
        // The ordinary server-side authorisation still checks current phase dates/scope.
        $phases = DB::table('fasa')->where('kitaran_id', $bid->kitaran_id)->orderBy('id')
            ->get(['id', 'semakan'])->map(fn ($p) => [(int) $p->id, (int) $p->semakan])->all();
        return ['bid' => (int) $bid->id, 'year' => (int) $bid->kitaran_id,
            'ptj' => (int) $bid->ptj_id, 'activity' => (int) $bid->aktiviti_kewangan_id,
            'epoch' => (int) $bid->draft_epoch, 'status' => $bid->status->value,
            'active' => (bool) $bid->diaktifkan, 'estimates' => $parents, 'phases' => $phases,
            // Approved reference publications currently advance the parent content
            // revision to invalidate old previews. A distinct configuration marker
            // preserves that protection when ordinary draft revisions are rebased.
            'reference' => (int) DB::table('rekod_audit')->where(function ($q) {
                $q->whereIn('tindakan', ['global.rate.published','shared.rate.published','os21000.rate.published',
                    'os29000.umum.reference.published','reference.structure.published','access.category_permissions_updated',
                    'access.ptj_permissions_updated','access.workplace_permissions_updated','item.reviewed'])
                    ->orWhere('tindakan','like','os.option.%')->orWhere('tindakan','like','os.reference.%')
                    ->orWhere('tindakan','like','personnel.reference.%')->orWhere('tindakan','like','rpm.reference.%')
                    ->orWhere('tindakan','like','organisation.reference.%');
            })->max('id')];
    }

    private function dependencies(ProgramAktiviti $group): string
    {
        // No raw financial values in the ticket or receipt. A stable identity/revision
        // digest detects any concurrent linked addition, deletion or amendment.
        $rows = $group->butiran()->orderBy('id')->get(['id', 'anggaran_id', 'semakan'])
            ->map(fn ($r) => [(int) $r->id, (int) $r->anggaran_id, (int) $r->semakan])->all();
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public function ticket(Bidaan $bid, array $data, iterable $estimates = [], ?ProgramAktiviti $group = null): ?array
    {
        if (! isset($data['draft_context'])) return null;
        if (DB::transactionLevel() < 1) throw new \LogicException('Draft context requires financial transaction.');
        try {
            $ticket = json_decode(Crypt::decryptString($data['draft_context']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException) {
            throw new DrafKonflik(self::CONTEXT_CHANGED);
        }
        $valid = is_array($ticket) && ($ticket['v'] ?? null) === 1
            && ($ticket['actor'] ?? null) === (int) Auth::id()
            && ($ticket['access'] ?? null) === (int) Auth::user()?->access_revision
            && is_int($ticket['issued'] ?? null) && $ticket['issued'] <= now()->timestamp
            && now()->timestamp - $ticket['issued'] <= 28800
            && ($ticket['context'] ?? null) === $this->context($bid, $estimates)
            && $bid->diaktifkan
            && in_array($bid->status, [StatusBidaan::DalamPenyediaan, StatusBidaan::Dikembalikan], true);
        if (! $valid) throw new DrafKonflik(self::CONTEXT_CHANGED);
        if ($group) {
            $this->programme($ticket, $group);
            if (($ticket['group'] ?? null) !== [$group->id, $this->dependencies($group)]) {
                throw new DrafKonflik(self::PROGRAM_CHANGED);
            }
        }
        return $ticket;
    }

    public function unavailable(?array $ticket, mixed $id): never
    {
        if ($ticket !== null && is_scalar($id) && isset($ticket['visible'][(string) $id])) {
            throw new DrafKonflik('Butiran tidak lagi tersedia. Perubahan anda belum disimpan.', [
                ['butiran_id' => (int) $id, 'unavailable' => true],
            ]);
        }
        abort(404);
    }

    public function programme(?array $ticket, ProgramAktiviti $programme): void
    {
        if ($ticket !== null && ($ticket['programmes'][(string) $programme->id] ?? null) !== (int) $programme->semakan) {
            throw new DrafKonflik(self::PROGRAM_CHANGED);
        }
    }

    /** Replay only a matching exact operation, after current scope/actor authorisation.
     * The caller holds the existing financial/actor locks. Receipt and mutation are atomic.
     */
    public function replay(string $scope, array $data): ?object
    {
        if (! isset($data['operation_id'])) return null;
        $this->assertTransaction();
        $receipt = DB::table('resit_simpan_draf')->where('user_id', Auth::id())
            ->where('operation_id', $data['operation_id'])->first();
        if (! $receipt) return null;
        if ($receipt->scope !== $scope || ! hash_equals($receipt->digest, $this->digest($data))) {
            throw new DrafKonflik(self::OPERATION_CHANGED);
        }
        return $receipt;
    }

    public function complete(string $scope, array $data, ?int $result = null): void
    {
        if (! isset($data['operation_id'])) return;
        $this->assertTransaction();
        DB::table('resit_simpan_draf')->insert(['user_id' => Auth::id(),
            'operation_id' => $data['operation_id'], 'scope' => $scope,
            'digest' => $this->digest($data), 'result_id' => $result, 'created_at' => now()]);
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Draft receipt requires financial transaction.');
    }

    private function digest(array $data): string
    {
        // Preserve array/row ordering while canonicalising field ordering.
        $canon = function (mixed $value) use (&$canon): mixed {
            if (! is_array($value)) return $value;
            if (! array_is_list($value)) ksort($value, SORT_STRING);
            return array_map($canon, $value);
        };
        return hash_hmac('sha256', json_encode($canon($data), JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
