<?php

namespace App\Services;

/** Existing OS25000 definition with active-cycle fixed reference prices. */
final class DefinisiMakananMinuman extends DefinisiAnggaran
{
    public function __construct(private array $rates = []) {}

    public function references(): array
    {
        $rows = parent::references();
        foreach ($rows as $item => &$row) {
            $row['kadar'] = $this->rates[$item] ?? $row['kadar'];
        }
        unset($row);
        return $rows;
    }
}
