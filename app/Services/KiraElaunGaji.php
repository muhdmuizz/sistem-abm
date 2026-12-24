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

    public function __construct(private array $overrides = []) {}

    public static function rateKey(string $type, string $grade, string $location): string
    {
        return RujukanKadarBerkongsi::pathKey($type, $grade, $location);
    }

    /** @param list<array{?string, ?string}> $lain Named monthly allowances. */
    public function os12000(string $gred, string $daerah, bool $kosong, ?string $perumahan, ?string $saraHidup, array $lain): ?string
    {
        return $this->perincianOs12000($gred, $daerah, $kosong, $perumahan, $saraHidup, $lain)['jumlah'] ?? null;
    }

    /** Expose the exact resolved allowance components used by os12000. */
    public function perincianOs12000(string $gred, string $daerah, bool $kosong, ?string $perumahan, ?string $saraHidup, array $lain): ?array
    {
        $paths = $this->referencePaths($gred, $daerah, $kosong, $perumahan, $saraHidup);
        if ($paths === null) { return null; }
        $rates = $this->rates();
        $monthly = array_map(fn ($path) => $path === null ? null : ($rates[$path[0]][$path[1]][$path[2]] ?? null), $paths);
        if ((trim(($kosong ? 'ITP' : $perumahan) ?? '') !== '' && $monthly['housing'] === null)
            || (trim(($kosong ? 'BISH' : $saraHidup) ?? '') !== '' && $monthly['living'] === null)) {
            return null;
        }

        $other = null;
        foreach ($lain as [$name, $amount]) {
            if (trim($name ?? '') === '' && trim($amount ?? '') === '') {
                continue;
            }
            if (trim($name ?? '') === '' || $this->amount($amount) === null) {
                return null;
            }
            $monthly[] = $amount;
            $other = ($other ?? BigDecimal::zero())->plus($amount);
        }

        $total = null;
        foreach ($monthly as $amount) {
            if (($value = $this->amount($amount)) !== null) {
                $total = ($total ?? BigDecimal::zero())->plus($value);
            }
        }

        $result = [];
        foreach (['executive','service','housing','living'] as $component) {
            $value = $this->amount($monthly[$component] ?? null);
            $result[$component] = ['bulan'=>$value === null ? null : (string)$value->toScale(2), 'tahun'=>$this->annual($value, $kosong)];
        }
        $result['other'] = ['bulan'=>$other === null ? null : (string)$other->toScale(2),'tahun'=>$this->annual($other,$kosong)];
        $result['jumlah'] = $this->annual($total, $kosong);
        return $result;
    }

    /** Exact REF-08 rate determinants. No new grade, district or eligibility assumptions. */
    private function referencePaths(string $gred, string $daerah, bool $kosong, ?string $perumahan, ?string $saraHidup): ?array
    {
        $executive = preg_match('/^(?:VU|VK)([567])$/D', $gred, $match) === 1;
        if (! $executive && ! preg_match('/^[A-Z]+(\d+)$/D', $gred, $match)) { return null; }
        $group = $executive ? ['5' => 'A', '6' => 'B', '7' => 'C'][$match[1]] : $match[1];
        $daerah = trim($daerah);
        $bipw = in_array($daerah, ['Kuala Terengganu', 'Dungun'], true) ? $daerah
            : (in_array($daerah, ['Kemaman', ...self::DISTRICTS_OTHER], true) ? 'Kawasan lain' : null);
        $bish = in_array($daerah, ['Kuala Terengganu', 'Dungun', 'Kemaman'], true) ? $daerah
            : (in_array($daerah, self::DISTRICTS_OTHER, true) ? 'Kawasan lain' : null);
        $perumahan = $kosong ? 'ITP' : $perumahan;
        $saraHidup = $kosong ? 'BISH' : $saraHidup;
        $rates = $this->rates();
        $paths = [
            'executive' => $executive ? [self::ITJU, $gred, 'Tidak berkenaan'] : null,
            'service' => $group === '11' ? null : (isset($rates[self::ITK][$group]['Tidak berkenaan'])
                ? [self::ITK, $group, 'Tidak berkenaan'] : [self::ITKA, $group, 'Tidak berkenaan']),
            'housing' => match ($perumahan) {
                'ITP' => [self::ITP, $group, 'Tidak berkenaan'],
                'BIPW' => $bipw === null ? null : [self::BIPW, $group, $bipw],
                default => null,
            },
            'living' => match ($saraHidup) {
                'BISH' => $bish === null ? null : [self::BISH, $group, $bish],
                'BIW' => [self::BIW, $group, 'Tidak berkenaan'],
                default => null,
            },
        ];
        return $paths;
    }

    public function referenceKeys(string $gred, string $daerah, bool $kosong, ?string $perumahan, ?string $saraHidup): array
    {
        $rates = $this->rates();
        $keys = [];
        foreach ($this->referencePaths($gred, $daerah, $kosong, $perumahan, $saraHidup) ?? [] as $path) {
            if ($path !== null && isset($rates[$path[0]][$path[1]][$path[2]])) {
                $keys[] = self::rateKey(...$path);
            }
        }
        return $keys;
    }

    /** Only currently matched fixed-rate source rows, not manual Elaun Lain or unmapped policy entries. */
    public function managedRows(bool $includeUnmapped = false): array
    {
        $rates = $this->rates();
        $codes = array_unique(array_merge(...array_values(app(RujukanJawatan::class)->grades())));
        $groups = [];
        foreach ($codes as $code) {
            $groups[] = $code === 'VU7' ? 'C' : RujukanJawatan::sourceGrade($code);
        }
        $rows = [];
        foreach ($rates as $type => $grades) {
            foreach ($grades as $grade => $locations) {
                $grade = (string) $grade;
                $mapped = $type === self::ITJU ? in_array($grade, $codes, true) : (in_array($grade, $groups, true) && !($type === self::ITK && $grade === '11'));
                if (!$mapped && !$includeUnmapped) { continue; }
                foreach ($locations as $location => $amount) {
                    $key = self::rateKey($type, $grade, $location);
                    $token = hash('sha256', $key);
                    $rows[$token] = ['key'=>$token, 'sourceKey'=>$key, 'label'=>$type.' / '.$grade.' / '.$location,
                        'category'=>$type, 'grade'=>null, 'mapped'=>$mapped, 'amount'=>(string)BigDecimal::of($amount)->toScale(2), 'unit'=>'sebulan'];
                }
            }
        }
        if ($includeUnmapped) {
            // Retain complete owner-supplied numeric reference inventory, including the condition column.
            // These rows have no approved payroll resolver; overrides must not manufacture eligibility.
            foreach (file(base_path('docs/references/REF-08-kadar-elaun-imbuhan-tetap.md'),FILE_IGNORE_NEW_LINES) as $line) {
                if (!str_starts_with($line,'| ')) { continue; }
                $cells=array_map('trim',explode('|',trim($line,'| ')));
                if (count($cells)!==5 || isset($rates[$cells[0]]) || $this->amount($amount=str_replace(',','',$cells[4]))===null) { continue; }
                [$type,$grade,$location,$condition]=$cells;
                $key=RujukanKadarBerkongsi::pathKey('unmapped',$type,$grade,$location,$condition);
                $token=hash('sha256',$key);
                $rows[$token]=['key'=>$token,'sourceKey'=>$key,'label'=>implode(' / ',array_filter([$type,$grade,$location,$condition],fn($v)=>$v!=='')),
                    'category'=>$type,'grade'=>null,'mapped'=>false,'amount'=>(string)BigDecimal::of($this->overrides[$key] ?? $amount)->toScale(2),'unit'=>'sebulan'];
            }
        }
        return $rows;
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
            $result[$type][$grade][$district] = $this->overrides[self::rateKey($type, $grade, $district)] ?? $amount;
        }
        if (count($result) !== 7) {
            throw new RuntimeException('Rujukan elaun REF-08 tidak lengkap.');
        }

        return $this->rates = $result;
    }
}
