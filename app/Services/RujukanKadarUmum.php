<?php

namespace App\Services;

use App\Models\Fasa;
use App\Models\RujukanOs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RujukanKadarUmum
{
    public const TABLE = 'penerbitan_kadar_os29000_umum';

    public static function supports(RujukanOs $os): bool
    {
        return ! $os->dikecualikan && $os->kod_objek === '29000'
            && $os->butiran_perbelanjaan === PilihanOsProgram::IKTISAS;
    }

    public function active(int $cycleId): bool
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();

        return Fasa::where('kitaran_id', $cycleId)->where('dibuka', true)
            ->where('tarikh_mula', '<=', $today)->where('tarikh_tamat', '>=', $today)
            ->whereHas('skop')->exists();
    }

    public static function key(string $category, string $service, ?string $grade = null): string
    {
        return hash('sha256', json_encode([$category, $service, $grade], JSON_THROW_ON_ERROR));
    }

    public function rows(?int $cycleId = null): array
    {
        $rows = [];
        $refs = (new DefinisiUmum(0))->references();
        $versions = $cycleId === null ? collect() : DB::table(self::TABLE)
            ->where('kitaran_id', $cycleId)->orderBy('id')->get()->keyBy('padanan');
        foreach ($refs as $category => $services) {
            foreach ($services as $service => $ref) {
                $grades = $ref['speaker_rates'] ?? ['' => $ref['kadar']];
                $serviceLabel = $service;
                $last = 0;
                foreach ($grades as $grade => $base) {
                    $key = self::key($category, $service, $grade === '' ? null : $grade);
                    $revision = $versions->get($key);
                    if ($revision && $revision->id > $last) {
                        $serviceLabel = $revision->label;
                        $last = $revision->id;
                    }
                    $rows[$key] = [
                        'key' => $key, 'category' => $category, 'service' => $service,
                        'grade' => $grade === '' ? null : $grade, 'amount' => $revision->kadar ?? $base,
                        'revision' => $revision->id ?? null, 'unit' => str_replace('RM ', '', $ref['basis']),
                    ];
                }
                foreach ($grades as $grade => $_) {
                    $rows[self::key($category, $service, $grade === '' ? null : $grade)]['label'] = $serviceLabel;
                }
            }
        }

        return $rows;
    }
}
