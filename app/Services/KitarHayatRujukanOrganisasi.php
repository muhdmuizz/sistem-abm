<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\TempatBertugas;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class KitarHayatRujukanOrganisasi
{
    public const TINDAKAN = [
        'padam' => ['Padam', 'trash', 'Rekod tidak digunakan ini akan dipadam secara kekal.'],
        'nyahaktifkan' => ['Nyahaktifkan', 'archive', 'Rujukan tidak boleh dipilih untuk penggunaan baharu. Rekod dan akses sedia ada dikekalkan.'],
        'aktifkan-semula' => ['Aktifkan Semula', 'archive-restore', 'Rujukan akan tersedia semula untuk penggunaan baharu.'],
    ];

    public function __construct(
        private UrusRujukanOrganisasi $references,
        private JejakAudit $audit,
        private KawalanPenyediaanKewangan $guard,
    ) {}

    /** New selections list active rows; an edit can retain its original inactive value. */
    public static function pilihan(Builder $query, iterable $retained = []): Builder
    {
        $ids = collect($retained)->filter(fn ($id) => $id !== null)->unique()->values()->all();
        $key = $query->getModel()->getQualifiedKeyName();

        return $query->where(function (Builder $options) use ($ids, $key) {
            $options->whereNull($options->getModel()->qualifyColumn('nyahaktif_pada'));
            if ($ids !== []) {
                $options->orWhereIn($key, $ids);
            }
        });
    }

    public function tindakan(Model $record, ?bool $digunakan = null): string
    {
        if ($record->getAttribute('nyahaktif_pada') !== null) {
            return 'aktifkan-semula';
        }

        $digunakan ??= DB::table('penggunaan_rujukan_organisasi')
            ->where('jadual', $record->getTable())->where('rujukan_id', $record->getKey())->exists();

        return $digunakan ? 'nyahaktifkan' : 'padam';
    }

    /** @return array<int, string> */
    public function tindakanUntukSenarai(iterable $items): array
    {
        $items = collect($items);
        if ($items->isEmpty()) {
            return [];
        }

        $used = DB::table('penggunaan_rujukan_organisasi')
            ->where('jadual', $items->first()->getTable())
            ->whereIn('rujukan_id', $items->pluck('id'))
            ->pluck('rujukan_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();

        return $items->mapWithKeys(fn (Model $record) => [
            $record->getKey() => $this->tindakan($record, isset($used[$record->getKey()])),
        ])->all();
    }

    /** Approved imports are source-owned even when no current bid uses them. */
    public static function rekodSumber(string $table, array $ids): void
    {
        if (! in_array($table, ['ptjs', 'aktiviti_kewangans', 'tempat_bertugas'], true)
            || ! Schema::hasTable('penggunaan_rujukan_organisasi')) {
            return;
        }
        foreach (array_chunk($ids, 250) as $batch) {
            DB::table('penggunaan_rujukan_organisasi')->insertOrIgnore(array_map(
                fn (int $id) => ['jadual' => $table, 'rujukan_id' => $id],
                $batch,
            ));
        }
    }

    /** Keys in a payroll snapshot are not foreign-key columns. Mark newly selected workplaces explicitly. */
    public static function rekodPilihanGaji(int $ptjId, array $before, array $after): void
    {
        $keys = static fn (array $snapshot): array => array_values(array_unique(array_filter(
            array_map('strval', array_merge(array_keys($snapshot), $snapshot['included'] ?? [])),
            static fn (string $key): bool => ctype_digit($key),
        )));
        $ids = array_values(array_diff($keys($after), $keys($before)));
        if ($ids === []) {
            return;
        }
        $rows = TempatBertugas::where('ptj_id', $ptjId)->whereIn('id', $ids)->orderBy('id')->sharedLock()->get();
        if ($rows->count() !== count($ids) || $rows->contains(fn ($row) => $row->nyahaktif_pada !== null)) {
            throw ValidationException::withMessages(['rujukan' => 'Pilih Tempat Bertugas aktif untuk penggunaan baharu.']);
        }
        DB::table('penggunaan_rujukan_organisasi')->insertOrIgnore($rows->map(fn ($row) => [
            'jadual' => 'tempat_bertugas', 'rujukan_id' => $row->id,
        ])->all());
    }

    public function laksana(string $section, int $id, string $action, string $revision, string $reason): void
    {
        $this->audit->jalankan(Peranan::Superadmin, function () use ($section, $id, $action, $revision, $reason) {
            abort_unless($this->guard->actor()->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
            DB::select('select pg_advisory_xact_lock(41620101, 8010)');
            $record = $this->references->model($section, $id, true);
            abort_unless(hash_equals($this->references->revision($section, $record), $revision)
                && $this->tindakan($record) === $action, 409,
                'Rujukan atau penggunaannya telah berubah. Muat semula sebelum meneruskan.');

            if ($action === 'aktifkan-semula' && in_array($section,['ptj','tempat-bertugas'],true)) {
                $source = $section === 'ptj' ? $record->getKey() : $record->ptj_id;
                abort_if(DB::table(RujukanIpg::HISTORY_MAP)->where('ptj_sumber_id',$source)->exists(),409,
                    'Rujukan ini dikekalkan untuk sejarah sahaja; urus IPG di bawah PPD Kuala Nerus.');
            }

            $before = ['nama' => $record->nama, 'nyahaktif_pada' => $record->getRawOriginal('nyahaktif_pada')];
            if ($action === 'padam') {
                $record->delete();
                $after = ['dipadam' => true];
            } else {
                $record->forceFill([
                    'nyahaktif_pada' => $action === 'nyahaktifkan' ? now() : null,
                    'semakan_kitar_hayat' => (int) $record->semakan_kitar_hayat + 1,
                ])->save();
                $after = ['nyahaktif_pada' => $record->fresh()->getRawOriginal('nyahaktif_pada')];
            }

            return new PeristiwaAudit('organisation.reference.'.$action, $record::class, (string) $id,
                $before, $after, $reason, true);
        });
    }
}
