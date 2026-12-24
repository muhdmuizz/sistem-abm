<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class RujukanKadarPerjalanan
{
    public function rows(?int $cycle = null, ?int $through = null): array
    {
        $rows = $this->sourceRows();
        if ($cycle === null) {
            return $rows;
        }

        $published = $cycle === RujukanKadarGlobal::VIRTUAL_CYCLE
            ? app(RujukanKadarGlobal::class)->familyRows('travel')
            : DB::table('penerbitan_kadar_os21000')->where('kitaran_id', $cycle)
            ->when($through !== null, fn ($query) => $query->where('id', '<=', $through))
            ->selectRaw('distinct on (padanan) padanan, kadar, id')
            ->orderBy('padanan')->orderByDesc('id')->get()->keyBy('padanan');

        return array_map(function (array $row) use ($published) {
            $override = $published->get(self::key($row));
            if ($override && self::publishable($row)) {
                $row[3] = $override->kadar;
                $row[4] = (int) $override->id;
            }

            return $row;
        }, $rows);
    }

    /**
     * Keep the submitted baseline except for explicitly published active-cycle changes.
     * Publications made under the former draft-only rule must not reprice older submissions.
     */
    public function forSubmitted(int $cycleId, ?int $pinned, ?array $proposed = null): array
    {
        $rows = $this->rows($pinned === null ? null : $cycleId, $pinned);
        $published = DB::table('penerbitan_kadar_os21000')->where('kitaran_id', $cycleId)
            ->where('kemas_kini_bidaan', true)->where('id', '>', $pinned ?? 0)
            ->selectRaw('distinct on (padanan) padanan, kadar, id')
            ->orderBy('padanan')->orderByDesc('id')->get()->keyBy('padanan');
        $ids = $published->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($rows as &$row) {
            $key = self::key($row);
            if ($proposed !== null && $proposed['key'] === $key) {
                $row[3] = $proposed['amount'];
                $row[4] = -1; // Preview only; never a persisted publication ID.
            } elseif ($revision = $published->get($key)) {
                $row[3] = $revision->kadar;
                $row[4] = (int) $revision->id;
            }
        }
        unset($row);

        return [$rows, $proposed === null ? $ids : [...$ids, -1]];
    }

    public function active(int $cycleId): bool
    {
        return app(PembukaanFasa::class)->kitaranAktif($cycleId);
    }

    public static function key(array $row): string
    {
        return implode('|', array_slice($row, 0, 3));
    }

    public static function publishable(array $row): bool
    {
        return $row[3] !== ''; // C remains an unmapped source grade, not an entitlement.
    }

    private function sourceRows(): array
    {
        $h=fopen(base_path('docs/references/OS21000-perjalanan-sara-hidup-revised-kadar.csv'),'rb');
        if(!$h)throw new RuntimeException('Rujukan kadar OS21000 tidak tersedia.');
        try {
            if(fgetcsv($h,0,',','"','')!==['Gred (Source)','Kategori Tuntutan','Lokasi Urusan Rasmi','Kadar (Source)'])throw new RuntimeException('Struktur kadar OS21000 tidak sah.');
            $rows=[];$seen=[];
            while(($r=fgetcsv($h,0,',','"',''))!==false){
                if(count($r)!==4 || ($r[3]!==''&&!preg_match('/^\d+\.\d{2}$/D',$r[3])))throw new RuntimeException('Kadar OS21000 tidak sah.');
                $key=implode('|',array_slice($r,0,3));if(isset($seen[$key]))throw new RuntimeException('Padanan kadar berulang.');$seen[$key]=true;$rows[]=$r;
            }
            if(count($rows)!==83)throw new RuntimeException('Rujukan kadar OS21000 tidak lengkap.');
            return $rows;
        } finally { fclose($h); }
    }
}
