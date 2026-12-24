<?php

namespace App\Services;

use App\Models\ButiranAnggaran;
use Brick\Math\BigDecimal;

/** Read-only groupings for the approved Rumusan Anggaran rollout. */
class RumusanPerbelanjaan
{
    public function __construct(private KelengkapanAnggaran $completeness) {}

    public function specification(?DefinisiAnggaran $definition): ?array
    {
        return match ($definition ? get_class($definition) : null) {
            DefinisiPerhubunganUtiliti::class => ['Jenis Bil', 'kategori2', 'Kaedah Bayaran', 'kategori1'],
            DefinisiUtilitiSbk::class => ['Jenis Bil', 'kategori2'],
            DefinisiAnggaran::class, DefinisiMakananMinuman::class => ['Jenis Bekalan', 'kategori1'],
            DefinisiBahanMentah::class => ['Subkategori Bekalan', 'kategori2', 'Kaedah Bekalan', 'kategori1'],
            DefinisiAlatPejabat::class => ['Kategori Bekalan', 'kategori1'],
            DefinisiPenyelenggaraan::class => ['Kategori Kerja', 'kategori1'],
            DefinisiTouchNgo::class => ['Kategori Bekalan', 'fixed_touchngo'],
            DefinisiFaedah::class => ['Jenis Faedah', 'kategori1'],
            DefinisiPerubatan::class => ['Jenis Rawatan', 'kategori1'],
            DefinisiTaska::class => ['Tempat Bertugas', 'workplace'],
            DefinisiPerjalanan::class => ['Kategori Tuntutan', 'travel_category'],
            DefinisiPertukaran::class => ['Kategori Tuntutan', 'kategori3'],
            DefinisiPengangkutan::class => ['Jenis Tuntutan', 'kategori1'],
            DefinisiUmumBerkumpulan::class => ['Jenis Perkhidmatan', 'kategori2', 'Skop', 'program'],
            DefinisiPakejBerkumpulan::class => ['Komponen Pakej', 'kategori1'],
            default => null,
        };
    }

    public function aggregate(DefinisiAnggaran $definition, iterable $sources): array
    {
        [$firstLabel, $firstKey, $secondLabel, $secondKey] = array_pad($this->specification($definition), 4, null);
        $componentTotals = $definition instanceof DefinisiUmumBerkumpulan || $definition instanceof DefinisiPakejBerkumpulan;
        $references = $definition->references();
        $groups = [];
        $total = BigDecimal::zero();
        $complete = 0;
        $incomplete = 0;

        foreach ($sources as $row) {
            $source = $row->data_sumber;
            [$amount, $issue] = $this->completeness->semak($definition, $source, $references);
            if ($issue !== null) {
                $incomplete++;
                continue;
            }
            $parts = $componentTotals ? $this->components($definition, $source, $amount) : [[$source, $amount]];
            if ($parts === []) {
                $incomplete++;
                continue;
            }
            foreach ($parts as [$part, $partAmount]) {
                $first = $this->label($firstKey, $part, $row);
                if ($definition instanceof DefinisiPertukaran) {
                    $first = LabelTuntutanOs21000::LABELS[$first] ?? $first;
                }
                if ($definition instanceof DefinisiUmumBerkumpulan) {
                    $first = $references[$part->kategori1 ?? ''][$part->kategori2 ?? '']['label'] ?? $first;
                }
                $second = $secondKey ? $this->label($secondKey, $part, $row) : null;
                $identity = match (true) {
                    $firstKey === 'workplace' => (string) $row->tempat_bertugas_id,
                    $definition instanceof DefinisiUmumBerkumpulan => $part->kategori2 ?? $first,
                    default => $first,
                };
                $key = json_encode([$identity, $second], JSON_THROW_ON_ERROR);
                $group = $groups[$key] ?? ['first' => $first, 'second' => $second, 'count' => 0, 'amount' => BigDecimal::zero()];
                $group['count']++;
                $group['amount'] = $group['amount']->plus($partAmount);
                $groups[$key] = $group;
                $complete++;
                $total = $total->plus($partAmount);
            }
        }

        $rows = array_values(array_map(static function ($group) {
            $group['amount'] = (string) $group['amount'];
            return $group;
        }, $groups));
        usort($rows, static fn ($a, $b) => strnatcasecmp($a['first'], $b['first'])
            ?: strnatcasecmp($a['second'] ?? '', $b['second'] ?? ''));

        return [
            'first_label' => $firstLabel, 'second_label' => $secondLabel,
            'count_label' => $componentTotals ? 'Bil. Komponen' : 'Bil. Butiran',
            'rows' => $rows, 'total' => (string) $total, 'complete' => $complete, 'incomplete' => $incomplete,
        ];
    }

    private function label(string $key, \stdClass $part, ButiranAnggaran $row): string
    {
        return match ($key) {
            'workplace' => $row->tempatBertugas?->nama ?? 'Tempat Bertugas tidak tersedia',
            'program' => $row->program_aktiviti_id === null ? 'Butiran Bebas' : 'Program/ Aktiviti',
            'fixed_touchngo' => 'Touch ’n Go',
            'travel_category' => $this->travelCategory($part),
            default => ($part->{$key} ?? '') !== '' ? $part->{$key} : 'Belum dikategorikan',
        };
    }

    private function travelCategory(\stdClass $source): string
    {
        [$category, $component] = ($source->definition ?? null) === TuntutanPerjalananBerkumpulan::VERSION
            ? array_pad(explode('|', $source->claim, 2), 2, '')
            : [$source->kategori1 ?? '', $source->kategori2 ?? ''];
        if ($category === DefinisiPerjalanan::COMBINED) {
            return $component === DefinisiPerjalanan::VEHICLE ? 'Elaun Perjalanan Kenderaan' : 'Tambang Pengangkutan Awam';
        }
        return LabelTuntutanOs21000::LABELS[$category] ?? $category;
    }

    /** Use the same exact component amounts as the existing financial projection; never split a total by row count. */
    private function components(DefinisiAnggaran $definition, \stdClass $source, string $amount): array
    {
        if (!isset($source->komponen)) {
            return [[$source, $amount]];
        }
        $byId = [];
        foreach ($source->komponen as $component) {
            $byId[$component->id] = $component;
        }
        $parts = [];
        $check = BigDecimal::zero();
        foreach ($definition->hasilRasmi($source, $amount) as $result) {
            $id = $result['data_output']['komponen_id'] ?? null;
            $value = $result['amaun'] ?? null;
            if ($id === null || !isset($byId[$id]) || $value === null) {
                return [];
            }
            $parts[] = [$byId[$id], $value];
            unset($byId[$id]);
            $check = $check->plus($value);
        }

        return $byId === [] && $check->isEqualTo($amount) ? $parts : [];
    }
}
