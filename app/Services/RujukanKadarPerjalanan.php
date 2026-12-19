<?php

namespace App\Services;

use RuntimeException;

class RujukanKadarPerjalanan
{
    public function rows(): array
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
