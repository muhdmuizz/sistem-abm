<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\User;

/** Module entry authorization; existing PTJ/activity/OS data scopes remain mandatory. */
final class AksesModulLaporan
{
    public function roles(string $module): array
    {
        $roles = [Peranan::Superadmin, Peranan::KetuaBidaan, Peranan::PenyeliaBidaan, Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan];
        return match ($module) {
            'analisis' => [...$roles, Peranan::PemantauBidaan],
            'laporan' => $roles,
            default => [],
        };
    }

    public function canUse(User $actor, string $module): bool
    {
        return $actor->is_active && $actor->ptj_id !== null
            && $actor->penugasanPeranan()->whereIn('peranan', array_map(fn ($role) => $role->value, $this->roles($module)))->exists();
    }
}
