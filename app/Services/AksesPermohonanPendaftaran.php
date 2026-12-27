<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\User;

/** Nomination authority only. Approval and account mutation remain Superadmin-only. */
final class AksesPermohonanPendaftaran
{
    public function __construct(private SkopPeranan $roles, private AksesPeruntukan $permissions) {}

    public function perananPemohon(User $actor, int $ptjId, int $activityId): ?Peranan
    {
        $actor = $actor->fresh();
        if (!$actor || !$actor->is_active || $actor->ptj_id !== $ptjId || !$this->permissions->bolehAksesAktiviti($ptjId, $activityId)) {
            return null;
        }
        foreach ([Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan] as $role) {
            if ($this->roles->meliputi($actor->id, $role, $ptjId, $activityId, null, false)) {
                return $role;
            }
        }
        return null;
    }
}
