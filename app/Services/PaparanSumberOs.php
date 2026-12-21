<?php

namespace App\Services;

use Brick\Math\BigDecimal;

/** Presentation only: do not modify canonical CSV values or calculation inputs. */
final class PaparanSumberOs
{
    public static function tajuk(string $header): string
    {
        return match ($header) {
            'Kategori1' => 'Kategori 1',
            'Kategori2' => 'Kategori 2',
            'Kategori3' => 'Kategori 3',
            'Kadar Mode' => 'Kaedah Kadar',
            'Unit Mode' => 'Kaedah Unit',
            'Source Row', 'Source Row Retained' => 'Baris Sumber',
            'Gred (Source)' => 'Gred (Sumber)',
            'Kadar (RM; Source)', 'Kadar (RM; Reference)' => 'Kadar (RM)',
            'GAJI MINIMUM' => 'Gaji Minimum (RM)',
            'GAJI MAKSIMUM' => 'Gaji Maksimum (RM)',
            'GAJI MEDIAN' => 'Gaji Median (RM)',
            'KGT' => 'KGT (RM)',
            default => $header,
        };
    }

    public static function ialahWang(string $header): bool
    {
        return str_contains($header, '(RM') || in_array($header, ['GAJI MINIMUM', 'GAJI MAKSIMUM', 'GAJI MEDIAN', 'KGT'], true);
    }

    public static function nilai(string $header, ?string $cell): string
    {
        if ($cell === null || $cell === '') {
            return '—';
        }

        if (self::ialahWang($header) && preg_match('/^-?\d+(?:\.\d+)?$/D', trim($cell))) {
            $decimal = BigDecimal::of(trim($cell));
            [$integer, $fraction] = explode('.', (string) $decimal->toScale(max(2, $decimal->getScale())));

            return 'RM '.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $integer).'.'.$fraction;
        }

        if ($header === 'Kadar Mode' || $header === 'Unit Mode') {
            return match ($cell) {
                'USER_INPUT_KADAR' => 'Kadar diisi dalam Jadual Butiran',
                'USER_INPUT_DESCRIPTION_AND_KADAR' => 'Keterangan dan kadar diisi dalam Jadual Butiran',
                'AUTO_REFERENCE' => 'Rujukan automatik',
                'FIXED_RATE' => 'Kadar tetap',
                'FIXED_REFERENCE' => 'Rujukan tetap',
                'GRADE_RATE_LOOKUP' => 'Rujukan mengikut gred',
                'JAWATAN_REFERENCE_LOOKUP' => 'Rujukan mengikut jawatan',
                'KGT_REFERENCE' => 'Rujukan KGT',
                default => $cell,
            };
        }

        return $cell;
    }
}
