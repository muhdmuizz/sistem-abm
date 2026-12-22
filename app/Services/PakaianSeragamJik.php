<?php

namespace App\Services;

use App\Enums\Peranan;
use App\Models\Bidaan;
use App\Models\RujukanOs;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class PakaianSeragamJik
{
    public function __construct(
        private DefinisiPakaianSeragam $uniform,
        private SkopPeranan $roles,
        private KatalogDefinisiAnggaran $catalogue,
    ) {}

    public function applies(Bidaan $bid, RujukanOs $os): bool
    {
        return $this->uniform->supports($os) && $bid->ptj->kategori === 'JPNT'
            && $this->catalogue->untuk($os, $bid) instanceof DefinisiPakaianSeragam;
    }

    public function canSeeHeadcount(User $actor, Bidaan $bid): bool
    {
        foreach ([Peranan::PenyediaAnggaran, Peranan::PenyediaBidaan, Peranan::PemantauBidaan] as $role) {
            if ($this->roles->meliputi($actor->id, $role, $bid->ptj_id, $bid->aktiviti_kewangan_id)) {
                return true;
            }
        }
        return false;
    }

    public function forBid(Bidaan $bid): array
    {
        return $this->fromDraft(DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->first(), $this->ratesFor($bid));
    }

    public function ratesFor(Bidaan $bid): array
    {
        return $bid->kitaran_id === null ? [] : app(RujukanKadarBerkongsi::class)->overrides('uniform', $bid->kitaran_id);
    }

    public function fromDraft(?object $draft, array $rates = []): array
    {
        $source = $draft ? json_decode(Crypt::decryptString($draft->payload), true, flags: JSON_THROW_ON_ERROR) : [];
        $jik = $source['default']['jik'] ?? [];
        $missing = ['issue' => 'Lengkapkan JIK dahulu.', 'rows' => [], 'total' => null];
        if ($jik === []) {
            return $missing;
        }

        $reference = $rates === [] ? $this->uniform : new DefinisiPakaianSeragam($rates);
        $counts = array_fill_keys($reference->applicableJobs(), 0);
        foreach ($jik as $position) {
            $job = strtoupper(trim($position[0] ?? ''));
            $posts = $position[1] ?? null;
            if ($job === '' || ! (is_int($posts) || is_string($posts)) || ! ctype_digit((string) $posts) || (int) $posts > 10000) {
                return $missing;
            }
            if (array_key_exists($job, $counts)) {
                $counts[$job] += (int) $posts;
            }
        }

        $references = $reference->references();
        $total = BigDecimal::zero();
        $rows = [];
        foreach ($counts as $job => $posts) {
            if ($posts === 0) {
                continue;
            }
            foreach (['Pakaian Seragam' => 3, 'Kasut' => 2] as $kind => $pairs) {
                $rate = $references[$kind][$job]['kadar'];
                $amount = BigDecimal::of($rate)->multipliedBy($posts)->multipliedBy($pairs);
                $rows[] = [
                    'jawatan' => $job, 'kategori1' => $kind, 'unit' => 'Pasang', 'bil_unit' => $posts,
                    'kekerapan' => $pairs, 'kadar' => $rate, 'amaun' => (string) $amount,
                ];
                $total = $total->plus($amount);
            }
        }

        return $rows === []
            ? ['issue' => 'Tiada perjawatan layak dalam JIK. Semak JIK atau pengaktifan OS.', 'rows' => [], 'total' => null]
            : ['issue' => null, 'rows' => $rows, 'total' => (string) $total];
    }
}
