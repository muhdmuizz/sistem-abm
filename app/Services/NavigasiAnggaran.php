<?php

namespace App\Services;

use App\Models\Bidaan;
use App\Models\User;
use Illuminate\Support\Collection;

/** Read-only, permission-scoped OS navigation shared by all estimate summary views. */
class NavigasiAnggaran
{
    public function __construct(private RuangBidaPeruntukan $workspace) {}

    public function forBid(User $actor, Bidaan $bid): Collection
    {
        $catalogue = $this->workspace->catalogue($actor, $bid);
        $estimates = $bid->anggaran()->whereIn('rujukan_os_id', $catalogue->pluck('id'))->get()->keyBy('rujukan_os_id');
        $myStepIds = app(\App\Services\RuangMystep::class)->options($actor, $bid)->pluck('os.id');
        $myStepUrl = route('mystep.show', $bid->id);

        return $catalogue->map(function ($os) use ($actor, $bid, $estimates, $myStepIds, $myStepUrl) {
            $estimate = $estimates->get($os->id);
            $active = (bool) $estimate?->diaktifkan;
            if ($active) {
                $url = route('estimates.show', [$bid->id, $estimate->id]);
            } else {
                $activation = $this->workspace->activation($actor, $bid->kitaran_id, $bid->ptj_id,
                    $bid->aktiviti_kewangan_id, $bid, $os, $estimate);
                $url = $activation['allowed'] ? route('bids.os-form', [$bid->id, $os->id])
                    : route('bids.show', $bid->id).'#os-'.$os->id;
            }
            $isMystep = $myStepIds->contains($os->id);
            return ['os' => $os, 'active' => $active, 'url' => $isMystep ? $myStepUrl : $url,
                'displayLabel' => $isMystep ? 'MySTEP' : $os->butiran_perbelanjaan];
        })->values();
    }

    /** Group identical destinations while preserving catalogue order and any-active family state. */
    public function forPage(Collection $items, string $currentUrl): array
    {
        $navigation = $items->groupBy('url')->map(function (Collection $group) {
            return array_replace($group->first(), ['active' => $group->contains('active', true)]);
        })->values();
        $index = $navigation->search(fn ($item) => $item['url'] === $currentUrl);
        abort_if($index === false, 404);

        return [
            'navigation' => $navigation,
            'currentNavigationOsId' => $navigation[$index]['os']->id,
            'previous' => $index > 0 ? $navigation[$index - 1] : null,
            'next' => $navigation->get($index + 1),
        ];
    }
}
