<?php

namespace App\Services;

use App\Models\RujukanOs;
use Illuminate\Validation\ValidationException;
use stdClass;

class DefinisiSewaanFotostat extends DefinisiBacaanMeter
{
    public const VERSION = 'os24000.fotostat.v1';

    public const WHOLE_MONTH_MESSAGE = 'Kontrak Semasa mesti meliputi bulan kalendar penuh. Semak Tarikh Mula dan Tarikh Tamat.';

    public function supports(RujukanOs $os): bool
    {
        return $os->kod_objek === '24000' && $os->butiran_perbelanjaan === 'Sewaan Mesin Fotostat dan Riso' && ! $os->dikecualikan;
    }

    public function columns(): array
    {
        $columns = array_filter(parent::columns(), fn (array $column) => $column['key'] !== 'bil_bulan');
        return array_map(static function (array $column): array {
            switch ($column['key']) {
                case 'bil_unit':
                    $column['label'] = 'Bil. Unit';
                    break;
                case 'kadar':
                    $column['label'] = 'Kadar (RM)';
                    break;
                case 'tempoh':
                    $column['formula']['operation'] = 'wholeCalendarMonths';
                    $column['width'] = 250;
                    break;
            }
            return $column;
        }, array_values($columns));
    }

    public function inputHelp(): string
    {
        return 'Catat “Kontrak Baharu” jika belum ada syarikat pembekal. Sewaan dikira daripada Bil. Unit × Kadar × bulan penuh Kontrak Semasa. Bilangan bulan Bacaan Meter mengikut Tempoh Kontrak Semasa yang sama.';
    }

    public function validate(array $rows): array
    {
        $rows = $this->validateRows($rows, inputMonths: false);
        $errors = [];
        foreach ($rows as $index => $row) {
            $duration = TempohKalendar::parts($row['tarikh_mula'] ?? null, $row['tarikh_tamat'] ?? null);
            if (($duration['days'] ?? 0) > 0) {
                $errors['rekod.'.$index.'.tarikh_tamat'] = self::WHOLE_MONTH_MESSAGE;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        return $rows;
    }

    public function source(array $row): stdClass
    {
        $source = parent::source($row);
        $source->definition = self::VERSION;
        // Keep the saved factor in the existing source field for calculation and export consumers.
        $source->bil_bulan = $this->wholeMonths(TempohKalendar::parts($source->tarikh_mula, $source->tarikh_tamat));
        return $source;
    }

    public function project(stdClass $source): array
    {
        return parent::project($source) + ['rental_months' => $source->bil_bulan];
    }

    public function readable(mixed $source): bool
    {
        if (! $source instanceof stdClass || ($source->definition ?? null) !== self::VERSION) {
            return false;
        }
        $copy = clone $source;
        $copy->definition = parent::VERSION;
        return parent::readable($copy);
    }

    public function hasDerivedMonths(stdClass $source): bool
    {
        $duration = TempohKalendar::parts($source->tarikh_mula ?? null, $source->tarikh_tamat ?? null);
        return ($duration['days'] ?? 0) === 0 && ($source->bil_bulan ?? null) === $this->wholeMonths($duration);
    }

    protected function wholeMonths(?array $duration): ?string
    {
        return $duration && $duration['days'] === 0 ? (string) ($duration['years'] * 12 + $duration['months']) : null;
    }
}
