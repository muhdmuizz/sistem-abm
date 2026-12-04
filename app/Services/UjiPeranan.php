<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UjiPeranan
{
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

        return User::query()->whereIn('email', $emails)->where('is_active', true)
            ->whereNotNull('ptj_id')->whereNotNull('google_subject')->where('google_subject', '<>', '')
            ->with(['ptj', 'tempatBertugas', 'penugasanPeranan.aktivitiKewangan'])
            ->orderBy('name')->get()->filter(function (User $profile) {
                $roles = $profile->penugasanPeranan->pluck('peranan')->unique();
                return $roles->count() === 1 && ! $roles->contains(Peranan::Superadmin);
            });
    }
}
