<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Audit\PeristiwaAudit;
use App\Models\AktivitiKewangan;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UjiPeranan
{
    public const PROFILE_DOMAIN = '@role-test.invalid';
    public const SESSION_KEY = 'abm_uji_peranan';
    public const ACTOR = 'abm_uji_peranan_actor';
    public const PROFILE = 'abm_uji_peranan_profile';

    public function available(User $actor): bool
    {
        return app()->environment('local', 'staging')
            && config('uji-peranan.enabled') === true
            && $actor->penugasanPeranan()->where('peranan', Peranan::Superadmin)->exists()
            && DB::connection()->getDriverName() === 'pgsql'
            && str_ends_with(DB::scalar('select current_database()'), '_uji_peranan');
    }

    public function profiles(): Collection
    {
        $emails = array_filter(array_map('trim', explode(',', config('uji-peranan.profiles', ''))));

        return User::query()->where('is_active', true)->whereNotNull('ptj_id')
            ->where(function ($query) use ($emails) {
                $query->where('email', 'like', '%'.self::PROFILE_DOMAIN)->whereNull('google_subject')
                    ->orWhere(fn ($legacy) => $legacy->whereIn('email', $emails)->whereNotNull('google_subject')->where('google_subject', '<>', ''));
            })
            ->with(['ptj', 'tempatBertugas', 'penugasanPeranan.aktivitiKewangan'])
            ->orderBy('name')->get()->filter(function (User $profile) {
                $roles = $profile->penugasanPeranan->pluck('peranan')->unique();
                return $roles->count() === 1 && ! $roles->contains(Peranan::Superadmin);
            })->sortBy(fn (User $profile) => [
                ...$profile->ptj->hierarchyKey(),
                $profile->tempatBertugas?->nama ?? '',
                $profile->penugasanPeranan->first()->aktivitiKewangan?->nama ?? '',
                $profile->penugasanPeranan->first()->peranan->susunanPaparan(),
                $profile->name,
                $profile->id,
            ])->values();
    }
    public static function isSynthetic(User $profile): bool
    {
        return $profile->google_subject === null && str_ends_with($profile->email, self::PROFILE_DOMAIN);
    }

    public function createProfiles(User $actor, AktivitiKewangan $activity, JejakAudit $audit): void
    {
        abort_unless($this->available($actor) && $actor->ptj?->kategori === 'JPNT' && $actor->tempat_bertugas_id, 403);

        abort_unless($activity->membenarkanPtj($actor->ptj_id),403);
        $workplace = $activity->tempat_bertugas_terhad_id ?? $actor->tempat_bertugas_id;
        DB::transaction(function () use ($actor, $activity, $audit, $workplace) {
            DB::select('select pg_advisory_xact_lock(41620101, 8059)');
            $audit->jalankan(Peranan::Superadmin, function () use ($actor, $activity, $workplace) {
                $created = [];
                foreach ([Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaAnggaran, Peranan::PenyeliaBidaan, Peranan::KetuaBidaan, Peranan::PemantauBidaan] as $role) {
                    $email = "{$role->value}.{$actor->ptj_id}.{$workplace}.{$activity->id}".self::PROFILE_DOMAIN;
                    if (User::where('email', $email)->exists()) {
                        continue;
                    }

                    $profile = User::create(['name' => 'Profil Ujian', 'email' => $email]);
                    $profile->forceFill(['is_active' => true, 'ptj_id' => $actor->ptj_id,
                        'tempat_bertugas_id' => $workplace])->save();
                    $profile->penugasanPeranan()->create([
                        'peranan' => $role,
                        'ptj_id' => in_array($role, [Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaAnggaran], true) ? $actor->ptj_id : null,
                        'aktiviti_kewangan_id' => $activity->id,
                    ]);
                    $created[] = $profile->id;
                }

                return new PeristiwaAudit('access.role_test_profiles_created', AktivitiKewangan::class,
                    (string) $activity->id, [], ['profil_ujian_id' => $created], 'Sediakan profil ujian peranan.',
                    ptjId: $actor->ptj_id, aktivitiId: $activity->id);
            });
        });
    }
}
