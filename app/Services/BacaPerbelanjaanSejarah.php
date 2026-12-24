<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

/** Streams the selected annual worksheet, never evaluates formulas or loads other sheets' records. */
final class BacaPerbelanjaanSejarah
{
    public const HEADERS = [
        'Program', 'Kod PTJ', 'PTJ', 'Aktiviti', 'Objek', 'Butiran Perbelanjaan',
        'Bulan', 'Peruntukan Kemaskini', 'Baki Sebenar', 'Belanja Bersih', 'Belanja Bulanan',
    ];

    public function baca(string $path, int $year, ?string $requestedSheet, callable $consume): string
    {
        $this->semakZip($path);
        $reader = new Reader(new \OpenSpout\Reader\XLSX\Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
        try {
            $reader->open($path);
            $names = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $names[] = $sheet->getName();
            }
            $name = trim((string) $requestedSheet);
            if ($name === '') {
                $name = in_array((string) $year, $names, true)
                    ? (string) $year : (count($names) === 1 ? $names[0] : '');
            }
            if (!in_array($name, $names, true)) {
                $this->gagal('Pilih nama helaian sumber yang tepat. Helaian: '.implode(', ', array_slice($names, 0, 15)));
            }
            if (preg_match('/^\d{4}$/D', $name) && $name !== (string) $year) {
                $this->gagal('Tahun import tidak sepadan dengan nama helaian.');
            }
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() !== $name) {
                    continue;
                }
                $headerRead = false;
                $count = 0;
                foreach ($sheet->getRowIterator() as $number => $row) {
                    if (++$count > 40000 || $number > 40000) {
                        $this->gagal('Helaian melebihi had 40,000 baris. Gunakan satu helaian tahun sahaja.');
                    }
                    $values = [];
                    $max = $row->getNumCells();
                    if ($max > 12) {
                        $this->gagal('Lajur tambahan ditemui selepas format sumber yang diluluskan.');
                    }
                    for ($index = 0; $index < $max; $index++) {
                        $cell = $row->cells[$index] ?? null;
                        $values[] = $cell instanceof \OpenSpout\Common\Entity\Cell\FormulaCell
                            ? ($cell->getComputedValue() ?? ['tiada_nilai_formula'])
                            : $cell?->getValue();
                    }
                    if (!$headerRead) {
                        $header = array_map(fn ($value) => is_string($value) ? trim($value) : '', $values);
                        while ($header !== [] && end($header) === '') {
                            array_pop($header);
                        }
                        if ($header !== self::HEADERS && $header !== [...self::HEADERS, 'Permohonan']) {
                            $this->gagal('Tajuk lajur tidak sepadan dengan format sumber AD-010.');
                        }
                        $headerRead = true;
                        continue;
                    }
                    if (count($values) > 12) {
                        $this->gagal('Lajur tambahan ditemui selepas format sumber yang diluluskan.');
                    }
                    $values = array_pad(array_slice($values, 0, 11), 11, null);
                    if (count(array_filter($values, fn ($value) => $value !== '' && $value !== null)) === 0) {
                        continue;
                    }
                    $consume((int) $number, $values);
                }
                if (!$headerRead) {
                    $this->gagal('Helaian sumber kosong.');
                }
                return $name;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
            // Do not log workbook contents or user-controlled parser messages.
            $this->gagal('Fail Excel tidak dapat dibaca. Semak format dan simpan semula sebagai fail .xlsx.');
        } finally {
            $reader->close();
        }
        $this->gagal('Helaian sumber tidak ditemui.');
    }

    private function semakZip(string $path): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->gagal('Fail bukan buku kerja XLSX yang sah.');
        }
        try {
            $total = 0;
            if ($zip->numFiles > 500 || $zip->locateName('xl/workbook.xml') === false) {
                $this->gagal('Struktur buku kerja tidak disokong.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'];
                $total += $entry['size'];
                if ($total > 100 * 1024 * 1024 || str_contains($name, '../')
                    || str_contains($name, '\\') || str_starts_with($name, '/')
                    || str_starts_with($name, 'xl/externalLinks/') || str_contains(strtolower($name), 'vbaproject')) {
                    $this->gagal('Fail melebihi had keselamatan atau mengandungi pautan luaran/makro.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function gagal(string $message): never
    {
        throw ValidationException::withMessages(['fail' => $message]);
    }
}
