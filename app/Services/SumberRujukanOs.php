<?php

namespace App\Services;

use App\Models\RujukanOs;

final class SumberRujukanOs
{
    /** Only canonical, source-controlled files. Never use request input as a path. */
    public function sourcesFor(RujukanOs $os): array
    {
        if ($os->dikecualikan || $os->adaKadarTerurus()) {
            return [];
        }

        $salary = ['gaji' => ['Jawatan, gred, gaji dan KGT', 'jawatan-gred-gaji-kgt.csv']];
        $print = ['cetakan' => ['Jenis Cetakan', 'OS24000-sewaan-mesin-fotostat-kategori.csv']];
        $bill = ['bil' => ['Jenis Bil dan Kaedah Bayaran', 'OS23000-perhubungan-utiliti-kategori.csv']];

        return match ($os->kod_objek.'|'.$os->butiran_perbelanjaan) {
            '11000|Gaji dan Upahan', '14000|Bayaran Lebih Masa' => $salary,
            '12000|Elaun/ Imbuhan Tetap' => [
                'elaun' => ['Kadar Elaun dan Imbuhan Tetap', 'REF-08-kadar-elaun-imbuhan-tetap.md'],
            ],
            '13000|Sumbangan Berkanun Untuk Kakitangan' => [
                'caruman' => ['Panduan Sumbangan Berkanun', 'gaji-emolumen-requirements.md'],
            ],
            '15000|Faedah-faedah Kewangan Yang Lain' => [
                'kategori' => ['Kategori Faedah', 'OS15000-faedah-faedah-kewangan-yang-lain-kategori.csv'],
                'kadar' => ['Kadar mengikut kemudahan dan gred', 'OS15000-kemudahan-gred-kadar.csv'],
            ] + $salary,
            '15000|Bayaran Perubatan' => [
                'kategori' => ['Kategori Perubatan', 'OS15000-bayaran-perubatan-kategori.csv'],
            ],
            '22000|Tuntutan Perbelanjaan Pertukaran/ Penempatan Baharu/ Penempatan Semula' => [
                'kadar' => ['Kadar Pengangkutan Barang', 'OS22000-pengangkutan-barang-kadar.csv'],
                'panduan' => ['Panduan Kategori', 'OS22000-unified-kategori-decisions.md'],
            ],
            '23000|Perhubungan dan Utiliti' => $bill,
            '24000|Sewaan' => ['kategori' => ['Kategori Sewaan', 'OS24000-sewaan-umum-kategori.csv']],
            '24000|Sewaan Mesin Fotostat dan Riso' => $print,
            '25000|Bahan-bahan Makanan dan Minuman' => [
                'kategori' => ['Kategori Bahan Makanan dan Minuman', 'OS25000-bahan-makanan-minuman-kategori.csv'],
            ],
            '26000|Bekalan Bahan Mentah dan Bahan-bahan Untuk Penyelenggaraan dan Pembaikan' => [
                'kadar' => ['Kategori dan Kadar', 'OS26000-bahan-mentah-kategori-kadar.csv'],
                'unit' => ['Unit', 'OS26000-bahan-mentah-unit.csv'],
            ],
            '27000|Bekalan Alat Pejabat' => [
                'kadar' => ['Kategori dan Kadar', 'OS27000-bekalan-alat-pejabat-kategori-kadar.csv'],
            ],
            '27000|Pakaian Seragam' => ['kadar' => ['Kadar Pakaian Seragam', 'OS27000-pakaian-seragam-kadar.csv']],
            '27000|Bekalan dan Bahan-bahan Lain' => [
                'panduan' => ['Panduan Touch ’n Go dan Kadar Manual', 'OS27000-bekalan-dan-bahan-lain-touch-n-go-reference.md'],
            ],
            '28000|Penyelenggaraan dan Pembaikan Kecil Yang Dibeli' => [
                'kadar' => ['Kategori dan Kadar', 'OS28000-penyelenggaraan-kategori-kadar.csv'],
            ],
            '29000|Perkhidmatan Iktisas dan Perkhidmatan Lain Yang Dibeli dan Hospitaliti' => [
                'kadar' => ['Kategori dan Kadar', 'OS29000-umum-kategori-kadar.csv'],
            ],
            '29000|Bacaan Meter Mesin Fotostat' => $print + [
                'panduan' => ['Panduan Bacaan Meter', 'OS29000-bacaan-meter-mesin-fotostat-reference.md'],
            ],
            '29000|Pakej (Mesyuarat/ Bengkel/ Kursus)' => [
                'kategori' => ['Komponen Pakej', 'OS29000-pakej-kategori.csv'],
            ],
            '29000|MySTEP', '29000|MySTEP - Guru Ganti', '29000|MySTEP - Pembantu Pengurusan Murid (PPM) Ganti' => [
                'kadar' => ['Taraf Akademik dan Kadar', 'OS29000-mystep-taraf-akademik-kadar-source.csv'],
                'kategori' => ['Kategori MySTEP', 'OS29000-mystep-kategori1-source.csv'],
                'tujuan' => ['Tujuan Lantikan', 'OS29000-mystep-tujuan-source.csv'],
            ],
            '42000|Bayaran Bil Utiliti Sekolah Bantuan Kerajaan (SBK)' => [
                'panduan' => ['Panduan Utiliti SBK (Pukal)', 'OS42000-utiliti-pendidikan-rendah-reference.md'],
            ],
            '42000|Subsidi Yuran TASKA' => ['kadar' => ['Kadar Yuran TASKA', 'OS42000-subsidi-yuran-taska-kadar.csv']],
            default => [],
        };
    }
}
