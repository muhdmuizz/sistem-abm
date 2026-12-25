<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use DomainException;

/** Exact existing official results; never reconstruct missing amounts or reprice a final snapshot. */
final class HasilRumusanSnapshot
{
    public static function amount(array $outputs): array
    {
        if ($outputs===[]) return [null,'Tiada hasil sah.'];
        $sum=BigDecimal::zero();
        foreach ($outputs as $output) {
            if (!isset($output['amaun'])) throw new DomainException('Hasil snapshot tidak dapat disahkan.');
            $sum=$sum->plus($output['amaun']);
        }
        return [(string)$sum,null];
    }
}