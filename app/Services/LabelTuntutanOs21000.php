<?php

namespace App\Services;

final class LabelTuntutanOs21000
{
    public const LABELS = [
        DefinisiPerjalanan::MEALS => 'Elaun Makan',
        DefinisiPerjalanan::HOTEL => 'Bayaran Sewa Penginapan',
        'Bayaran Sewa Hotel/ Elaun Lojing' => 'Bayaran Sewa Penginapan',
        'Bayaran Tambang Kereta Api' => 'Tambang Pengangkutan Awam (Kereta Api)',
        DefinisiPerjalanan::TAXI => 'Tambang Pengangkutan Awam (Bas/ Teksi)',
        'Bayaran Tambang Kapal/ Bot' => 'Tambang Pengangkutan Awam (Kapal/ Bot)',
        'Bayaran Kapal Terbang' => 'Tambang Pengangkutan Awam (Kapal Terbang)',
    ];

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
