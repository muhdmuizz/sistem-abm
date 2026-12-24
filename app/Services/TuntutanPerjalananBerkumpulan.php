<?php

namespace App\Services;

use App\Models\ProgramAktiviti;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;

class TuntutanPerjalananBerkumpulan
{
    public const VERSION = 'os21000.perjalanan.v2';

    public function groups(ProgramAktiviti $program): Collection
    {
        return $program->bilangan->filter(fn ($line) => $line->bilangan > 0 && in_array($line->kategori, [
            'Pegawai', 'Guru', 'AKP', 'Jemputan — Pegawai', 'Jemputan — AKP', 'Urus Setia — Pegawai', 'Urus Setia — AKP',
        ], true))->groupBy(fn ($line) => implode('|', [$line->kumpulan, $line->kategori, $line->klasifikasi]))
            ->map(function (Collection $lines) {
                $line = $lines->first();

                return [
                    'label' => ($line->kumpulan === 'peserta' ? 'Peserta — ' : '').$line->kategori,
                    'grade' => $line->klasifikasi,
                    'count' => $lines->sum('bilangan'),
                ];
            });
    }

    public function choices(DefinisiPerjalanan $definition): array
    {
        $choices = [];
        foreach ($definition->references() as $category => $components) {
            foreach ($components as $component => $locations) {
                $choices[$category.'|'.$component] = [
                    'label' => LabelTuntutanOs21000::display($category, $component),
                    'category' => LabelTuntutanOs21000::category($category, $component),
                    'locations' => array_keys($locations),
                    'kind' => match (true) {
                        $component === DefinisiPerjalanan::VEHICLE => 'vehicle',
                        $category === DefinisiPerjalanan::MEALS => 'meal',
                        $category === DefinisiPerjalanan::HOTEL => 'hotel',
                        default => 'fare',
                    },
                ];
            }
        }

        return $choices;
    }

    public function slot(stdClass $source): string
    {
        return 'group:'.hash('sha256', $source->group."\n".$source->claim);
    }

    public function mileage(string $claim): bool
    {
        return $claim === DefinisiPerjalanan::COMBINED.'|'.DefinisiPerjalanan::VEHICLE;
    }

    public function source(array $input, ProgramAktiviti $program, DefinisiPerjalanan $definition, bool $sync = false): stdClass
    {
        $groups = $this->groups($program);
        $group = $groups->get($input['group']);
        if (!$group) {
            throw ValidationException::withMessages(['claim.group' => 'Pilih kumpulan yang masih tersedia dalam Seksyen D.']);
        }

        if ($this->mileage($input['claim']) && isset($input['eligible'])) {
            throw ValidationException::withMessages(['claim.eligible' => 'Bilangan peserta layak untuk perjalanan kenderaan ditentukan oleh Seksyen D.']);
        }
        $automatic = !isset($input['eligible']) || (!$sync && (int) $input['eligible'] === $group['count']);
        $source = (object) ([
            'automatic' => $automatic,
            'eligible' => $automatic ? $group['count'] : (int) $input['eligible'],
            'definition' => self::VERSION,
            'group_label' => $group['label'],
            'grade' => $group['grade'],
            'headcount' => $group['count'],
            'tujuan' => $program->nama,
            'tarikh_mula' => $program->tarikh_mula?->toDateString(),
            'tarikh_tamat' => $program->tarikh_tamat?->toDateString(),
        ] + array_replace(
            ['lokasi' => null, 'quantity' => null, 'vehicles' => null, 'jarak' => null, 'kadar' => null],
            $input,
        ));
        $source->kadar = SumberWang::normalise($source->kadar);
        $this->validate($source, $definition);

        return $source;
    }

    private function validate(stdClass $source, DefinisiPerjalanan $definition): void
    {
        $choice = $this->choices($definition)[$source->claim] ?? null;
        if (!$choice) {
            throw ValidationException::withMessages(['claim.claim' => 'Pilih kategori dan komponen tuntutan yang sah.']);
        }
        $kind = $choice['kind'];
        $decimal = 'nullable|string|max:128|regex:/^\d+(?:\.\d+)?$/D';
        $rate = $this->rate($source, $definition);
        Validator::make(['claim' => (array) $source], [
            'claim.lokasi' => ['nullable', 'in:'.implode(',', $choice['locations'])],
            'claim.eligible' => 'nullable|integer|min:0|max:'.$source->headcount,
            'claim.quantity' => in_array($kind, ['meal', 'hotel'], true) ? $decimal : 'prohibited',
            // Older mileage drafts may still carry their original vehicle count.
            'claim.vehicles' => $kind === 'vehicle' && $source->eligible === null ? 'nullable|integer|min:0' : 'prohibited',
            'claim.jarak' => $kind === 'vehicle' ? $decimal : 'prohibited',
            'claim.kadar' => ($rate['manual'] ?? false) ? $decimal : 'prohibited',
        ], [
            'claim.eligible.max' => 'Bilangan peserta layak tidak boleh melebihi bilangan dalam Seksyen D.',
            'prohibited' => ':attribute tidak terpakai bagi tuntutan ini.',
        ], [
            'claim.lokasi' => 'Lokasi Urusan Rasmi', 'claim.eligible' => 'Bilangan Peserta Layak',
            'claim.quantity' => 'Bilangan Hari/ Malam', 'claim.vehicles' => 'Bilangan Kenderaan',
            'claim.jarak' => 'Jarak Pergi Balik', 'claim.kadar' => 'Kadar',
        ])->validate();
    }

    public function readable(stdClass $source, DefinisiPerjalanan $definition): bool
    {
        $fields = ['definition', 'group', 'group_label', 'grade', 'headcount', 'tujuan', 'tarikh_mula', 'tarikh_tamat',
            'claim', 'lokasi', 'eligible', 'quantity', 'vehicles', 'jarak', 'kadar'];
        // Earlier grouped drafts have no automatic flag. Keep them readable until sync.
        if (property_exists($source, 'automatic')) {
            $fields[] = 'automatic';
            if (!is_bool($source->automatic)
                || ($source->automatic && ($source->eligible ?? null) !== ($source->headcount ?? null))
                || (!$source->automatic && is_string($source->claim ?? null) && $this->mileage($source->claim))) {
                return false;
            }
        }
        $values = (array) $source;
        if (array_diff($fields, array_keys($values)) || array_diff(array_keys($values), $fields)
            || !is_string($source->group) || !is_string($source->claim)
            || !is_int($source->headcount) || $source->headcount < 1 || !is_int($source->grade)) {
            return false;
        }
        try {
            $this->validate($source, $definition);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public function rate(stdClass $source, DefinisiPerjalanan $definition): ?array
    {
        [$category, $component] = array_pad(explode('|', $source->claim, 2), 2, '');
        foreach ($definition->rateRows() as $row) {
            [$grade, $rowCategory, $location, $rate] = $row;
            if ($rowCategory === $category && $location === $source->lokasi
                && ($grade === '' || $grade === (string) $source->grade)) {
                $manual = $component === DefinisiPerjalanan::TAXI || $rate === '';

                return ['manual' => $manual, 'value' => $rate]
                    + (!$manual && isset($row[4]) ? ['penerbitan' => $row[4]] : []);
            }
        }

        return null;
    }

    public function quantity(stdClass $source, string $kind): ?string
    {
        if ($source->quantity !== null) {
            return $source->quantity;
        }
        if (!$source->tarikh_mula || !$source->tarikh_tamat) {
            return null;
        }
        $nights = (new \DateTimeImmutable($source->tarikh_mula))->diff(new \DateTimeImmutable($source->tarikh_tamat))->days;

        return (string) ($kind === 'meal' ? $nights + 1 : $nights);
    }

    public function preview(stdClass $source, DefinisiPerjalanan $definition): ?string
    {
        $reference = $this->rate($source, $definition);
        if (!$reference || !$source->tarikh_mula || !$source->tarikh_tamat) {
            return null;
        }
        $kind = $this->choices($definition)[$source->claim]['kind'];
        $rate = $reference['manual'] ? $source->kadar : $reference['value'];
        $factors = match ($kind) {
            'vehicle' => [$source->headcount, $source->jarak],
            'meal', 'hotel' => [$source->eligible, $this->quantity($source, $kind)],
            default => [$source->eligible],
        };
        if ($rate === null || in_array(null, $factors, true) || in_array('', $factors, true)) {
            return null;
        }
        $total = BigDecimal::of($rate);
        foreach ($factors as $factor) {
            $total = $total->multipliedBy($factor);
        }

        $value = (string) $total;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
