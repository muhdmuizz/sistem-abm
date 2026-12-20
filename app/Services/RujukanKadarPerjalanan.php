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

        $published = DB::table('penerbitan_kadar_os21000')->where('kitaran_id', $cycle)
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

    public static function key(array $row): string
    {
        return implode('|', array_slice($row, 0, 3));
    }

    public static function publishable(array $row): bool
    {
        return $row[3] !== '' && $row[0] !== 'C';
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
