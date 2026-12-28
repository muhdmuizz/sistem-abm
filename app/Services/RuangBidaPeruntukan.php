<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\User;
use Illuminate\Support\Collection;

/** Read/presentation eligibility only; mutations must use PengaktifanKewangan. */
class RuangBidaPeruntukan
{
    public const ROLES = [Peranan::Superadmin, Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran, Peranan::PemantauBidaan];
    public const STATUS = ['dalam_penyediaan' => 'Dalam Penyediaan', 'dalam_semakan' => 'Dalam Semakan',
        'dikembalikan' => 'Dikembalikan', 'muktamad' => 'Muktamad'];

    // Transient presentation memoisation only; never used by the mutation service.
    private array $admins = [];
    private array $eligibility = [];
    private array $windows = [];
    private array $osPermissions = [];
    private array $roleOverrides = [];

    public function __construct(private SkopPeranan $roles, private AksesPeruntukan $permissions, private PembukaanFasa $phases) {}

    public function canUse(User $actor): bool
    {
        return $actor->is_active && $actor->ptj_id !== null &&
            $actor->penugasanPeranan()->whereIn('peranan', array_map(fn ($r) => $r->value, self::ROLES))->exists();
    }

    public function admin(User $actor): bool
    {
        return $this->admins[$actor->id] ??= $actor->penugasanPeranan()->where('peranan', Peranan::Superadmin)->exists();
    }

    public function ptjs(User $actor): Collection
    {
        abort_unless($this->canUse($actor), 403);
        $assignments = $actor->penugasanPeranan()->get();
        if ($assignments->contains('peranan', Peranan::Superadmin) ||
            $assignments->contains(fn ($a) => $a->peranan === Peranan::PemantauBidaan && $a->ptj_id === null)) {
            return Ptj::susunHierarki()->get();
        }
        $ids = $assignments->filter(fn ($a) =>
            in_array($a->peranan, [Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran, Peranan::PemantauBidaan], true) &&
            ($a->tempat_bertugas_id === null || $a->tempat_bertugas_id === $actor->tempat_bertugas_id))
            ->pluck('ptj_id')->filter()->unique();
        return Ptj::whereIn('id', $ids)->susunHierarki()->get();
    }

    private function assigned(User $actor, Peranan $role, int $ptj, int $activity): bool
    {
        $workplaceId = $this->admin($actor) ? null : $actor->tempat_bertugas_id;
        $key = implode('/', [$actor->id, $role->value, $ptj, $activity, $workplaceId]);
        return $this->eligibility[$key] ??= $this->roles->meliputi($actor->id, $role, $ptj, $activity, $workplaceId);
    }

    public function open(int $cycle, int $ptj, int $activity): bool
    {
        $key = $cycle.'/'.$ptj.'/'.$activity;
        return $this->windows[$key] ??= $this->phases->dibenarkan($cycle, $ptj, $activity);
    }

    private function osAllowed(int $ptj, int $activity, int $os): bool
    {
        $key = $ptj.'/'.$activity.'/'.$os;
        return $this->osPermissions[$key] ??= $this->permissions->bolehAksesOs($ptj, $activity, $os);
    }

    public function canView(User $actor, int $ptj, int $activity): bool
    {
        $scope = AktivitiKewangan::find($activity);
        if (!$scope || !$scope->membenarkanPtj($ptj) || !RujukanIpg::allowsActivity(Ptj::find($ptj), $scope) || ! $this->canUse($actor)) {
            return false;
        }
        if ($this->admin($actor)) {
            return true;
        }
        if (! $this->permissions->bolehAksesAktiviti($ptj, $activity)) {
            return false;
        }
        foreach ([Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran, Peranan::PemantauBidaan] as $role) {
            if ($this->assigned($actor, $role, $ptj, $activity)) {
                return true;
            }
        }
        return false;
    }

    public function activities(User $actor, Ptj $ptj): Collection
    {
        return AktivitiKewangan::orderBy('nama')->get()->filter(fn ($a) => $this->canView($actor, $ptj->id, $a->id))->values();
    }

    public function catalogue(User $actor, Bidaan $bid): Collection
    {
        abort_unless($this->canView($actor, $bid->ptj_id, $bid->aktiviti_kewangan_id), 403);
        $admin = $this->admin($actor);
        return RujukanOs::untukPelaksanaan()
            ->whereHas('pemetaan', fn ($q) => $q->where('aktiviti_kewangan_id', $bid->aktivitiKewangan->idPemetaan()))
            ->when($bid->aktivitiKewangan->skopTerhad(), fn ($q) => $q->whereIn('kod_objek', RujukanPusatKokurikulum::OBJECTS))
            ->when($bid->ptj->kategori === 'IPG', fn ($q) => RujukanIpg::filterCatalogue($q, $bid->aktivitiKewangan))
            ->orderBy('kod_objek')->orderBy('butiran_perbelanjaan')->get()
            ->filter(fn ($os) => $admin || $this->osAllowed($bid->ptj_id, $bid->aktiviti_kewangan_id, $os->id))->values();
    }

    public function roleOverride(User $actor, Peranan $role, int $ptj, int $activity, bool $wholeActivity = false): bool
    {
        $workplace = $wholeActivity ? null : $actor->tempat_bertugas_id;
        $key = implode('/', [$actor->id, $role->value, $ptj, $activity, $workplace]);
        return $this->roleOverrides[$key] ??= $this->admin($actor) && ! $this->roles->meliputi(
            $actor->id, $role, $ptj, $activity, $workplace, false,
        );
    }

    public function bidDeactivation(User $actor, Bidaan $bid): array
    {
        $admin = $this->admin($actor);
        $assigned = $this->assigned($actor, Peranan::PenyediaBidaan, $bid->ptj_id, $bid->aktiviti_kewangan_id);
        $central = $this->permissions->bolehAksesAktiviti($bid->ptj_id, $bid->aktiviti_kewangan_id);
        $open = $this->open($bid->kitaran_id, $bid->ptj_id, $bid->aktiviti_kewangan_id);
        $roleOverride = $this->roleOverride($actor, Peranan::PenyediaBidaan, $bid->ptj_id, $bid->aktiviti_kewangan_id);
        return [
            'allowed' => $bid->diaktifkan && $bid->status === StatusBidaan::DalamPenyediaan
                && $assigned && ($admin || ($central && $open)),
            'blocked' => $bid->anggaran()->where('diaktifkan', true)->exists(),
            'needs_reason' => $admin && (! $central || ! $open || $roleOverride),
            'role_override' => $roleOverride, 'central' => $central, 'open' => $open,
        ];
    }

    public function activation(User $actor, int $cycle, int $ptj, int $activity, ?Bidaan $bid, ?RujukanOs $os = null, ?Anggaran $estimate = null): array
    {
        $admin = $this->admin($actor);
        $role = $os ? Peranan::PenyediaAnggaran : Peranan::PenyediaBidaan;
        $assigned = $this->assigned($actor, $role, $ptj, $activity);
        $central = $os ? $this->osAllowed($ptj, $activity, $os->id) : $this->permissions->bolehAksesAktiviti($ptj, $activity);
        $open = $this->open($cycle, $ptj, $activity);
        $explanation = null;
        $linked=$os && app(PautanFotostat::class)->rental($os);
        $pairError=null;
        if($linked&&$bid){try{[, $meter]=app(PautanFotostat::class)->pair($bid);$central=$central&&$this->osAllowed($ptj,$activity,$meter->id);}catch(\Illuminate\Database\Eloquent\ModelNotFoundException){$pairError='Pemetaan pasangan Bacaan Meter belum tersedia.';}}
        if (! $bid && (! Ptj::whereKey($ptj)->whereNull('nyahaktif_pada')->exists()
            || ! AktivitiKewangan::whereKey($activity)->whereNull('nyahaktif_pada')->exists())) {
            $explanation = 'Rujukan PTJ atau Aktiviti Kewangan tidak aktif untuk Bidaan baharu.';
        } elseif ($os && app(PautanFotostat::class)->meter($os)) {
            $explanation='Diaktifkan bersama melalui OS24000 Sewaan Mesin Fotostat dan Riso.';
        } elseif($pairError){$explanation=$pairError;
        } elseif ($bid && $bid->status !== StatusBidaan::DalamPenyediaan && !($linked&&$bid->status===StatusBidaan::Dikembalikan)) {
            $explanation = 'Pengaktifan awal tidak tersedia untuk status Bidaan semasa.';
        } elseif ($os && ! $bid?->diaktifkan) {
            $explanation = 'Aktifkan Bidaan terlebih dahulu.';
        } elseif (($os && $estimate?->diaktifkan) || (! $os && $bid?->diaktifkan)) {
            $explanation = 'Rekod telah diaktifkan.';
        } elseif (($os && !$linked && $estimate && $estimate->butiran()->exists()) || (! $os && $bid && ($bid->anggaran()->where('diaktifkan', true)->exists() || ($bid->anggaran()->exists() && ! PengaktifanKewangan::previouslyDeactivated($bid))))) {
            $explanation = 'Rekod sedia ada memerlukan semakan sebelum pengaktifan.';
        } elseif (! $assigned) {
            $explanation = $os ? 'Pengaktifan oleh Penyedia Anggaran.' : 'Pengaktifan oleh Penyedia Bidaan.';
        } elseif (! $admin && ! $central) {
            $explanation = 'Kebenaran pusat tidak membenarkan pengaktifan.';
        } elseif (! $admin && ! $open) {
            $explanation = 'Fasa belum dibuka atau di luar tempoh pembukaan.';
        }
        return ['allowed' => $explanation === null, 'explanation' => $explanation,
            'open' => $open, 'needs_reason' => $admin && (! $central || ! $open || $this->roleOverride($actor, $role, $ptj, $activity)),
            'role_override' => $this->roleOverride($actor, $role, $ptj, $activity),
            'central' => $central, 'admin' => $admin];
    }
}
