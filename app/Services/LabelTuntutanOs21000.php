<?php

namespace App\Services;

final class LabelTuntutanOs21000
{
    // Classification is independent from the stored rate/eligibility keys. A category's
    // presence here does not activate new claim paths or establish entitlement.
    public const CATEGORIES = [
        'Elaun Makan', 'Bayaran Sewa Penginapan', 'Elaun Perjalanan Kenderaan',
        'Tambang Pengangkutan Awam', 'Belanja Pelbagai',
    ];

    public const CATEGORY_BY_LEAF = [
        DefinisiPerjalanan::MEALS => 'Elaun Makan',
        'Elaun Makan' => 'Elaun Makan',
        DefinisiPerjalanan::HOTEL => 'Bayaran Sewa Penginapan',
        'Bayaran Sewa Hotel/ Elaun Lojing' => 'Bayaran Sewa Penginapan',
        'Bayaran Sewa Penginapan' => 'Bayaran Sewa Penginapan',
        DefinisiPerjalanan::VEHICLE => 'Elaun Perjalanan Kenderaan',
        DefinisiPerjalanan::TAXI => 'Tambang Pengangkutan Awam',
        'Bayaran Tambang Kereta Api' => 'Tambang Pengangkutan Awam',
        'Bayaran Tambang Kapal/ Bot' => 'Tambang Pengangkutan Awam',
        'Bayaran Kapal Terbang' => 'Tambang Pengangkutan Awam',
        'Tambang Pengangkutan Awam' => 'Tambang Pengangkutan Awam',
    ];

    public const LABELS = [
        DefinisiPerjalanan::MEALS => 'Elaun Makan',
        DefinisiPerjalanan::HOTEL => 'Bayaran Sewa Penginapan',
        'Bayaran Sewa Hotel/ Elaun Lojing' => 'Bayaran Sewa Penginapan',
        'Bayaran Tambang Kereta Api' => 'Tambang Pengangkutan Awam (Kereta Api)',
        DefinisiPerjalanan::TAXI => 'Tambang Pengangkutan Awam (Bas/ Teksi)',
        'Bayaran Tambang Kapal/ Bot' => 'Tambang Pengangkutan Awam (Kapal/ Bot)',
        'Bayaran Kapal Terbang' => 'Tambang Pengangkutan Awam (Kapal Terbang)',
    ];

    public static function category(string $category, string $component = ''): string
    {
        // Keep an unknown or incomplete historical leaf distinguishable, not a guessed category.
        $leaf = $component !== '' ? $component : $category;

        return self::CATEGORY_BY_LEAF[$leaf] ?? ($leaf !== '' ? $leaf : 'Belum dikategorikan');
    }

    public static function display(string $category, string $component = ''): string
    {
        $value = $component !== '' ? $component : $category;

        return self::LABELS[$value] ?? $value;
    }

    public static function savedField(string $field, mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        return match ($field) {
            'claim' => self::display(...explode('|', $value, 2)),
            'kategori1', 'kategori2', 'kategori3', 'komponen' => self::display($value),
            default => $value,
        };
    }
}
