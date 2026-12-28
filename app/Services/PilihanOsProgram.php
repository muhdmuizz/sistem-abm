<?php

namespace App\Services;

use App\Models\Bidaan;
use App\Models\RujukanOs;
use App\Models\User;
use Illuminate\Support\Collection;

class PilihanOsProgram
{
    public const LEGACY_FEE = 'Bayaran Yuran';

    /** Preserve the option for programmes which already selected it. */
    public static function availableServices(array $retained = []): array
    {
        return array_filter(array_map(
            fn (array $choices) => array_values(array_filter(
                $choices, fn (string $service) => $service !== self::LEGACY_FEE || in_array($service, $retained, true)
            )),
            self::services(),
        ));
    }

    public const PAKEJ = 'Pakej (Mesyuarat/ Bengkel/ Kursus)';
    public const IKTISAS = 'Perkhidmatan Iktisas dan Perkhidmatan Lain Yang Dibeli dan Hospitaliti';

    public static function services(): array
    {
        $definition = new DefinisiUmum((int) now()->year);
        return array_map(fn (array $services) => array_keys(array_diff_key($services, ['Dobi' => true])), $definition->references());
    }

    public const LABELS = [
        '14000' => ['Bayaran Lebih Masa'],
        '21000' => DefinisiPerjalanan::LABELS,
        '24000' => ['Sewaan'],
        '27000' => ['Bekalan Alat Pejabat'],
        '29000' => ['Perkhidmatan Iktisas dan Perkhidmatan Lain Yang Dibeli dan Hospitaliti', 'Pakej (Mesyuarat/ Bengkel/ Kursus)'],
    ];

    public static function supports(RujukanOs $os): bool
    {
        return ! $os->dikecualikan && in_array($os->butiran_perbelanjaan, self::LABELS[$os->kod_objek] ?? [], true);
    }

    public function choices(User $actor, Bidaan $bid, bool $forPreparation = false): Collection
    {
        $workspace = app(RuangBidaPeruntukan::class);
        $permissions = app(AksesPeruntukan::class);
        $place = $forPreparation ? $permissions->tempatSkopPenyedia($actor, $bid->ptj_id, $bid->aktiviti_kewangan_id) : null;
        return $workspace->catalogue($actor, $bid)
            ->filter(fn ($os) => self::supports($os) && app(KatalogDefinisiAnggaran::class)->untuk($os, $bid) !== null
                && ($place === null || $permissions->bolehAksesOs($bid->ptj_id, $bid->aktiviti_kewangan_id, $os->id, $place)))->values();
    }
}
