<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\TetapanAksesPtj;
use App\Models\TetapanAksesTempatBertugas;
use App\Models\TempatBertugas;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PengurusanAksesPeruntukan
{
    public const KATEGORI = ['jpnt' => 'JPNT', 'ppd' => 'PPD', 'smk-ptj' => 'SMK PTJ', 'ipg' => 'IPG'];

    public function __construct(private JejakAudit $audit, private PengurusanPengguna $users) {}

    public function kategoriBidaan(): array
    {
        return array_filter(self::KATEGORI, fn ($category) => Ptj::untukBidaan()->where('kategori',$category)->exists());
    }

    public function sasaran(string $kind, string $key): array
    {
        if ($kind === 'kategori') {
            abort_unless(isset($this->kategoriBidaan()[$key]), 404);
            return ['kind' => $kind, 'key' => $key, 'kategori' => self::KATEGORI[$key],
                'ptj_id' => null, 'label' => 'Tetapan Asas Kategori — '.self::KATEGORI[$key]];
        }
        if ($kind === 'tempat') {
            abort_unless(ctype_digit($key), 404);
            $place = TempatBertugas::with('ptj')->findOrFail($key);
            abort_unless(Ptj::untukBidaan()->whereKey($place->ptj_id)->exists(),404);
            return ['kind' => $kind, 'key' => (string) $place->id, 'kategori' => $place->ptj->kategori,
                'ptj_id' => $place->ptj_id, 'tempat_bertugas_id' => $place->id,
                'ptj_label' => $place->ptj->nama, 'label' => $place->nama, 'jenis_tempat' => $place->jenis];
        }
        abort_unless($kind === 'ptj' && ctype_digit($key), 404);
        $ptj = Ptj::untukBidaan()->findOrFail($key);
        return ['kind' => $kind, 'key' => (string) $ptj->id, 'kategori' => $ptj->kategori,
            'ptj_id' => $ptj->id, 'label' => $ptj->nama];
    }

    public function keadaan(array $target, AktivitiKewangan $activity): array
    {
        $catalogue = RujukanOs::untukPelaksanaan()
            ->whereHas('pemetaan', fn ($q) => $q->where('aktiviti_kewangan_id', $activity->idPemetaan()))
            ->when($target['kategori'] === 'IPG' || ($target['jenis_tempat'] ?? null) === 'ipg', fn ($q) => RujukanIpg::filterCatalogue($q, $activity))
            ->when($target['kind'] === 'tempat' && $activity->skopTerhad(), fn ($q) => $q->whereIn('kod_objek', RujukanPusatKokurikulum::OBJECTS))
            ->orderBy('kod_objek')->orderBy('butiran_perbelanjaan')->orderBy('id')->get();
        $settings = TetapanAksesPtj::where('aktiviti_kewangan_id', $activity->id)
            ->where(function ($q) use ($target) {
                $q->where('kategori_ptj', $target['kategori']);
                if ($target['ptj_id'] !== null) { $q->orWhere('ptj_id', $target['ptj_id']); }
            })->orderBy('id')->get();
        $defaults = $settings->where('kategori_ptj', $target['kategori'])->keyBy(fn ($row) => $row->rujukan_os_id ?? 'activity');
        $own = $target['kind'] === 'kategori' ? $defaults :
            $settings->where('ptj_id', $target['ptj_id'])->keyBy(fn ($row) => $row->rujukan_os_id ?? 'activity');
        $placeSettings = $target['kind'] === 'tempat'
            ? TetapanAksesTempatBertugas::where('tempat_bertugas_id', $target['tempat_bertugas_id'])
                ->where('aktiviti_kewangan_id', $activity->id)->orderBy('id')->get()
            : collect();
        $placeOwn = $placeSettings->keyBy(fn ($row) => $row->rujukan_os_id ?? 'activity');
        $resolve = function ($key) use ($defaults, $own, $placeOwn, $target) {
            $record = $own->get($key);
            $inherited = $target['kind'] !== 'kategori' ? $defaults->get($key)?->dibenarkan : null;
            if ($target['kind'] === 'tempat') {
                $inherited = $record?->dibenarkan ?? $inherited;
                $record = $placeOwn->get($key);
            }
            $allowed = $record?->dibenarkan ?? $inherited;
            // A workplace override cannot grant what its financial PTJ does not allow.
            $effective = $target['kind'] === 'tempat' ? ($inherited === true && $allowed === true) : $allowed;
            return ['configured' => $record !== null, 'allowed' => $allowed,
                'inherited' => $inherited, 'effective' => $effective];
        };
        $parent = $resolve('activity');
        $rows = $catalogue->map(function ($os) use ($resolve) {
            return ['os' => $os] + $resolve($os->id);
        });
        // Include category dependencies and stored overrides, not merely rendered checkboxes.
        $snapshot = $settings->map(fn ($row) => [
            'id' => $row->id, 'kategori_ptj' => $row->kategori_ptj, 'ptj_id' => $row->ptj_id,
            'rujukan_os_id' => $row->rujukan_os_id, 'dibenarkan' => $row->dibenarkan,
            'updated_at' => $row->getRawOriginal('updated_at'),
        ])->all();
        if ($target['kind'] === 'tempat') {
            $snapshot = array_merge($snapshot, $placeSettings->map(fn ($row) => [
                'id' => $row->id, 'tempat_bertugas_id' => $row->tempat_bertugas_id,
                'rujukan_os_id' => $row->rujukan_os_id, 'dibenarkan' => $row->dibenarkan,
                'updated_at' => $row->getRawOriginal('updated_at'),
            ])->all());
        }
        $revision = hash('sha256', json_encode([
            'target' => $target, 'activity_id' => $activity->id, 'settings' => $snapshot,
            'catalogue' => $catalogue->map(fn ($os) => [$os->id, $os->kod_objek, $os->butiran_perbelanjaan])->all(),
        ], JSON_THROW_ON_ERROR));
        return ['target' => $target, 'activity' => $activity, 'parent' => $parent, 'rows' => $rows,
            'revision' => $revision, 'snapshot' => $snapshot,
            'count' => $parent['effective'] === true ? $rows->where('effective', true)->count() : 0];
    }

    public function simpan(string $kind, string $key, int $activityId, array $input): void
    {
        DB::transaction(function () use ($kind, $key, $activityId, $input) {
            $actor = User::whereKey(Auth::id())->lockForUpdate()->first();
            abort_unless($actor && $actor->google_subject !== null && $this->users->bolehUrus($actor) &&
                session('abm_access_revision') === $actor->access_revision, 403);
            // Category edits and inheriting PTJ edits must not interleave their dependency check/write.
            DB::select('select pg_advisory_xact_lock(41620101, 8010)');
            $target = $this->sasaran($kind, $key);
            $activity = AktivitiKewangan::findOrFail($activityId);
            abort_if(($target['jenis_tempat'] ?? null) === 'ipg' && !RujukanIpg::isEarly($activity), 403);
            abort_if($activity->skopTerhad() && ($kind === 'kategori'
                || !$activity->membenarkanPtj($target['ptj_id'])
                || !$activity->membenarkanTempat($target['tempat_bertugas_id'] ?? null)), 403);
            $state = $this->keadaan($target, $activity);
            // The simplified form posts one decision. Legacy two-field packets
            // remain accepted and are validated by the same existing rules.
            $input['activity'] = $this->normaliseChoice($input['activity'] ?? null, $kind, true, 'activity');
            if (is_array($input['settings'] ?? null)) {
                foreach ($input['settings'] as $id => $setting) {
                    $input['settings'][$id] = $this->normaliseChoice($setting, $kind, false, 'settings.'.$id);
                }
            }
            $data = Validator::make($input, [
                'revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
                'reason' => ['required', 'string', 'max:1000'],
                'activity' => ['required', 'array:configured,allowed'],
                'activity.configured' => ['required', 'boolean'],
                'activity.allowed' => ['required', 'boolean'],
                'settings' => ['present', 'array'],
                'settings.*' => ['required', 'array:configured,allowed'],
                'settings.*.configured' => ['required', 'boolean'],
                'settings.*.allowed' => ['required', 'boolean'],
            ])->validate();
            abort_unless(hash_equals($state['revision'], $data['revision']), 409,
                'Tetapan atau rujukan telah berubah. Muat semula sebelum menyimpan.');
            $expected = $state['rows']->map(fn ($row) => (string) $row['os']->id)->all();
            $received = array_map('strval', array_keys($data['settings']));
            sort($expected); sort($received);
            if ($expected !== $received) {
                throw ValidationException::withMessages(['settings' => 'Senarai OS tidak lengkap atau mengandungi OS yang tidak dibenarkan. Muat semula.']);
            }
            // Category activity defaults are explicit on/off toggles; only PTJ overrides inherit.
            if ($kind === 'kategori' && ! $data['activity']['configured']) {
                throw ValidationException::withMessages(['activity' => 'Tetapkan Benarkan atau Sekat bagi Aktiviti Kewangan kategori.']);
            }
            if ($target['kategori'] === 'IPG' && $data['activity']['allowed'] && !RujukanIpg::isEarly($activity)) {
                throw ValidationException::withMessages(['activity' => 'IPG hanya dibenarkan bagi Pendidikan Awal (030101).']);
            }
            $reason = trim($data['reason']);
            if ($reason === '') { throw ValidationException::withMessages(['reason' => 'Alasan perubahan diperlukan.']); }
            $before = $state['snapshot'];
            $this->audit->jalankan(Peranan::Superadmin, function () use ($target, $activity, $data, $reason, $before) {
                $this->write($target, $activity->id, null, $data['activity']);
                foreach ($data['settings'] as $osId => $setting) {
                    $this->write($target, $activity->id, (int) $osId, $setting);
                }
                $after = $this->keadaan($target, $activity);
                return new PeristiwaAudit(
                    match ($target['kind']) {
                        'kategori' => 'access.category_permissions_updated',
                        'tempat' => 'access.workplace_permissions_updated',
                        default => 'access.ptj_permissions_updated',
                    },
                    $target['kind'] === 'tempat' ? TetapanAksesTempatBertugas::class : TetapanAksesPtj::class, $target['kind'].':'.$target['key'].'/activity:'.$activity->id,
                    ['settings' => $before], ['settings' => $after['snapshot']], $reason, true,
                    ptjId: $target['ptj_id'], aktivitiId: $activity->id,
                    tempatBertugasId: $target['tempat_bertugas_id'] ?? null,
                );
            });
        });
    }

    private function normaliseChoice(mixed $setting, string $kind, bool $parent, string $field): mixed
    {
        if (!is_array($setting) || !array_key_exists('choice', $setting)) return $setting;
        $options = ['allow', 'deny'];
        if ($kind !== 'kategori') $options[] = 'inherit';
        elseif (!$parent) $options[] = 'unset';
        if (array_keys($setting) !== ['choice'] || !in_array($setting['choice'], $options, true)) {
            throw ValidationException::withMessages([$field => 'Pilih tetapan akses yang sah.']);
        }
        return ['configured' => in_array($setting['choice'], ['allow', 'deny'], true),
            'allowed' => $setting['choice'] === 'allow'];
    }

    private function write(array $target, int $activityId, ?int $osId, array $setting): void
    {
        $model = $target['kind'] === 'tempat' ? TetapanAksesTempatBertugas::class : TetapanAksesPtj::class;
        $identity = ['aktiviti_kewangan_id' => $activityId, 'rujukan_os_id' => $osId];
        $identity += $target['kind'] === 'tempat'
            ? ['tempat_bertugas_id' => $target['tempat_bertugas_id']]
            : ['kategori_ptj' => $target['kind'] === 'kategori' ? $target['kategori'] : null, 'ptj_id' => $target['ptj_id']];
        $record = $model::where($identity)->first();
        if (! $setting['configured']) {
            $record?->delete(); // A PTJ reset restores per-setting inheritance; an unset OS category stays unconfigured.
            return;
        }
        $allowed = (bool) $setting['allowed'];
        if ($record === null) { $model::create($identity + ['dibenarkan' => $allowed]); }
        elseif ($record->dibenarkan !== $allowed) { $record->update(['dibenarkan' => $allowed]); }
    }
}
