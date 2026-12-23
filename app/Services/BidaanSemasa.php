<?php

namespace App\Services;

use App\Models\Bidaan;

/** Read-side projections. The original submission is always preserved. */
final class BidaanSemasa
{
    public function __construct(
        private PenerbitanKadarOs21000 $travel,
        private PenerbitanKadarUmum $umum,
        private PenerbitanKadarBerkongsi $shared,
    ) {}

    public function project(Bidaan $bid, object $submission, array $snapshot): array
    {
        $pinned = $submission->penerbitan_kadar_os21000_id ?? null;
        $current = $this->travel->currentSnapshot($bid, $pinned === null ? null : (int) $pinned, $snapshot);

        return app(RujukanStrukturBerkitaran::class)->currentSnapshot($bid, app(PenerbitanKadarPersonel::class)->currentSnapshot($bid, $this->shared->currentSnapshot($bid, $this->umum->currentSnapshot($bid, $current))));
    }
}
