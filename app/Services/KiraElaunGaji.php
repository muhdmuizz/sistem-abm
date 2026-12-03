<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use RuntimeException;

/** Server-side annualisation of OS12000 and OS13000 payroll draft inputs. */
class KiraElaunGaji
{
    private const DISTRICTS_OTHER = ['Besut', 'Hulu Terengganu', 'Kuala Nerus', 'Marang', 'Setiu'];
    private const ITJU = 'Imbuhan Tetap Jawatan Utama dan Gred Khas (ITJU)';
    private const ITK = 'Imbuhan Tetap Keraian';
    private const ITKA = 'Imbuhan Tetap Khidmat Awam';
    private const ITP = 'Imbuhan Tetap Perumahan';
    private const BIPW = 'Bayaran Imbuhan Perumahan Wilayah';
    private const BISH = 'Bayaran Imbuhan Sara Hidup';
    private const BIW = 'Bayaran Imbuhan Wilayah';

    private ?array $rates = null;

    /** @param list<array{?string, ?string}> $lain Named monthly allowances. */
    public function os12000(string $gred, string $daerah, bool $kosong, ?string $perumahan, ?string $saraHidup, array $lain): ?string
    {
        $executive = preg_match('/^(?:VU|VK)([567])$/D', $gred, $match) === 1;
        if (! $executive && ! preg_match('/^[A-Z]+(\d+)$/D', $gred, $match)) {
            return null;
        }
        $group = $executive ? ['5' => 'A', '6' => 'B', '7' => 'C'][$match[1]] : $match[1];
        $daerah = trim($daerah);
        $bipw = in_array($daerah, ['Kuala Terengganu', 'Dungun'], true) ? $daerah
            : (in_array($daerah, ['Kemaman', ...self::DISTRICTS_OTHER], true) ? 'Kawasan lain' : null);
        $bish = in_array($daerah, ['Kuala Terengganu', 'Dungun', 'Kemaman'], true) ? $daerah
            : (in_array($daerah, self::DISTRICTS_OTHER, true) ? 'Kawasan lain' : null);

        $perumahan = $kosong ? 'ITP' : $perumahan;
        $saraHidup = $kosong ? 'BISH' : $saraHidup;
        $rates = $this->rates();
        $housing = match ($perumahan) {
            'ITP' => $rates[self::ITP][$group]['Tidak berkenaan'] ?? null,
            'BIPW' => $rates[self::BIPW][$group][$bipw] ?? null,
            default => null,
        };
        $living = match ($saraHidup) {
            'BISH' => $rates[self::BISH][$group][$bish] ?? null,
            'BIW' => $rates[self::BIW][$group]['Tidak berkenaan'] ?? null,
            default => null,
        };
        if ((trim($perumahan ?? '') !== '' && $housing === null)
            || (trim($saraHidup ?? '') !== '' && $living === null)) {
            return null;
        }

        $monthly = [
            $executive ? ($rates[self::ITJU][$gred]['Tidak berkenaan'] ?? null) : null,
            $group === '11' ? null : ($rates[self::ITK][$group]['Tidak berkenaan']
                ?? $rates[self::ITKA][$group]['Tidak berkenaan'] ?? null),
            $housing,
            $living,
        ];
        foreach ($lain as [$name, $amount]) {
            if (trim($name ?? '') === '' && trim($amount ?? '') === '') {
                continue;
            }
            if (trim($name ?? '') === '' || $this->amount($amount) === null) {
                return null;
            }
            $monthly[] = $amount;
        }

        $total = null;
        foreach ($monthly as $amount) {
            if (($value = $this->amount($amount)) !== null) {
                $total = ($total ?? BigDecimal::zero())->plus($value);
            }
        }

        return $this->annual($total, $kosong);
    }

    public function os13000(?string $monthly, bool $kosong): ?string
    {
        return $this->annual($this->amount($monthly), $kosong);
    }

    private function amount(?string $input): ?BigDecimal
    {
        $amount = trim($input ?? '');

        return preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount) ? BigDecimal::of($amount) : null;
    }

    private function annual(?BigDecimal $monthly, bool $kosong): ?string
    {
        return $monthly === null ? null : (string) $monthly->multipliedBy($kosong ? 3 : 12)->toScale(2);
    }

    private function rates(): array
    {
        if ($this->rates !== null) {
            return $this->rates;
        }

        $path = base_path('docs/references/REF-08-kadar-elaun-imbuhan-tetap.md');
        $lines = is_readable($path) ? file($path, FILE_IGNORE_NEW_LINES) : false;
        if ($lines === false) {
            throw new RuntimeException('Rujukan elaun REF-08 tidak tersedia.');
        }

        $result = [];
        foreach ($lines as $line) {
            if (! str_starts_with($line, '| ')) {
                continue;
            }
            $cells = array_map('trim', explode('|', trim($line, '| ')));
            if (! in_array($cells[0], [self::ITJU, self::ITK, self::ITKA, self::ITP, self::BIPW, self::BISH, self::BIW], true)) {
                continue;
            }
            if (count($cells) !== 5 || $this->amount($amount = str_replace(',', '', $cells[4])) === null) {
                throw new RuntimeException('Kadar elaun REF-08 tidak sah.');
            }
            [$type, $grade, $district] = $cells;
            $result[$type][$grade][$district] = $amount;
        }
        if (count($result) !== 7) {
            throw new RuntimeException('Rujukan elaun REF-08 tidak lengkap.');
        }

        return $this->rates = $result;
    }
}
