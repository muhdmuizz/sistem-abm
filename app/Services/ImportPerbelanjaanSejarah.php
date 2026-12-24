<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\KodAktiviti;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ImportPerbelanjaanSejarah
{
    public const IMPORT = 'import_perbelanjaan_sejarah';
    public const DETAIL = 'butiran_perbelanjaan_sejarah';

    public function __construct(private BacaPerbelanjaanSejarah $reader, private JejakAudit $audit) {}

    public function pratonton(User $actor, string $path, string $filename, int $year, ?string $sheet, string $source): int
    {
        $this->admin($actor);
        $this->tahun($year);
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            $this->gagal('fail', 'Fail sumber tidak dapat disahkan.');
        }
        $programs = [];
        $knownActivities = AktivitiKewangan::all()->keyBy('id');
        foreach ($knownActivities as $activity) {
            foreach ([$activity->nama, $activity->nama_kanonik, $activity->singkatan, $activity->singkatan_kanonik] as $name) {
                if (is_string($name) && trim($name) !== '') {
                    $programs[$this->nama($name)][$activity->id] = $activity->id;
                }
            }
        }
        $ptjs = Ptj::query()->get(['id','kod_ptj','kategori'])->keyBy('kod_ptj');
        $activities = KodAktiviti::query()->pluck('aktiviti_kewangan_id', 'kod_aktiviti')->all();
        $objects = array_fill_keys(RujukanOs::query()->distinct()->pluck('kod_objek')->all(), true);
        $rows = [];
        $seen = [];
        $errors = [];
        $errorCount = 0;
        $ignored = 0;
        $total = BigDecimal::zero();
        $recordError = function (int $row, string $message) use (&$errors, &$errorCount): void {
            $errorCount++;
            if (count($errors) < 100) {
                $errors[] = ['baris' => $row, 'mesej' => $message];
            }
        };
        $worksheet = $this->reader->baca($path, $year, $sheet, function (int $line, array $values) use (
            $programs, $ptjs, $activities, $objects, $knownActivities, &$rows, &$seen, &$ignored, &$total, $recordError
        ): void {
            try {
                [$program, $ptjCode, $ptjName, $activityCode, $objectCode, $description, $month,
                    $allocation, $balance, $annual, $monthly] = $values;
                if (!is_scalar($month) || !preg_match('/^(?:[1-9]|1[0-2])$/D', trim((string) $month))) {
                    throw new \InvalidArgumentException('Bulan mesti nombor 1 hingga 12.');
                }
                if ((int) $month !== 12) {
                    $ignored++;
                    return;
                }
                $program = $this->teks($program, 255, 'Program');
                $ptjCode = $this->kod($ptjCode, 8, 'Kod PTJ', true);
                $ptjName = $this->teks($ptjName, 255, 'PTJ');
                $activityCode = $this->kod($activityCode, 6, 'Aktiviti');
                $objectCode = $this->kod($objectCode, 5, 'Objek');
                $description = $this->teks($description, 512, 'Butiran Perbelanjaan');
                $matches = $programs[$this->nama($program)] ?? [];
                $activityId = count($matches) === 1 ? (int) reset($matches) : null;
                $mappedId = (int) ($activities[$activityCode] ?? 0);
                $mappedActivity = $knownActivities->get($mappedId);
                // DSA retains Program PPN. Resolve 010802 to the explicitly protected child
                // by its authoritative code, never by the parent label alone.
                if ($mappedActivity?->skopTerhad() && $activityCode === RujukanPusatKokurikulum::CODE
                    && $activityId === $mappedActivity->aktiviti_induk_id) {
                    $activityId = $mappedId;
                }
                if ($activityId === null || $mappedId !== $activityId) {
                    throw new \InvalidArgumentException("Program/Aktiviti tidak sepadan dengan rujukan ({$program}, {$activityCode}).");
                }
                if ($mappedActivity?->skopTerhad() && ($activityCode !== RujukanPusatKokurikulum::CODE || !in_array($objectCode,RujukanPusatKokurikulum::OBJECTS,true))) {
                    throw new \InvalidArgumentException('Kod Aktiviti atau Objek di luar skop Pusat Kokurikulum (010802).');
                }
                if (!isset($ptjs[$ptjCode])) {
                    throw new \InvalidArgumentException("Kod PTJ tidak ditemui ({$ptjCode}).");
                }
                if (!isset($objects[$objectCode])) {
                    throw new \InvalidArgumentException("Kod Objek tidak ditemui ({$objectCode}).");
                }
                $ptj = $ptjs->get($ptjCode);
                if ($ptj->kategori === 'IPG' && ($activityCode !== RujukanIpg::ACTIVITY_CODE || !in_array($objectCode,RujukanIpg::OBJECTS,true))) {
                    throw new \InvalidArgumentException('Kod Aktiviti atau Objek di luar skop IPG (030101).');
                }
                $ptjId = (int) $ptj->id;
                $key = implode('|', [$activityId, $ptjId, $activityCode, $objectCode]);
                if (isset($seen[$key])) {
                    throw new \InvalidArgumentException("Rekod Disember bertindih dengan baris {$seen[$key]} (Program/PTJ/Aktiviti/Objek).");
                }
                $record = [
                    'aktiviti_kewangan_id' => $activityId, 'ptj_id' => $ptjId,
                    'program_asal' => $program, 'kod_ptj_asal' => $ptjCode,
                    'nama_ptj_asal' => $ptjName, 'kod_aktiviti_asal' => $activityCode,
                    'kod_objek' => $objectCode, 'butiran_asal' => $description,
                    'baris_sumber' => $line,
                    'peruntukan_kemaskini' => $this->wang($allocation, 'Peruntukan Kemaskini'),
                    'baki_sebenar' => $this->wang($balance, 'Baki Sebenar'),
                    'belanja_bersih' => $this->wang($annual, 'Belanja Bersih', true),
                    'belanja_bulanan' => $this->wang($monthly, 'Belanja Bulanan'),
                ];
                $seen[$key] = $line;
                $rows[$key] = $record;
                $total = $total->plus($record['belanja_bersih']);
            } catch (\InvalidArgumentException $exception) {
                $recordError($line, $exception->getMessage());
            }
        });
        if ($rows === []) {
            $recordError(0, 'Tiada rekod Disember yang sah untuk tahun ini.');
        }
        if ($total->abs()->isGreaterThanOrEqualTo('1000000000000000000')) {
            $this->gagal('fail', 'Jumlah Belanja Bersih melebihi had amaun yang disokong.');
        }
        ksort($rows, SORT_STRING);
        // Digest is independent of source row ordering and ignores the excluded Permohonan column.
        $digest = hash('sha256', json_encode(array_map(function ($row) {
            unset($row['baris_sumber']);
            return $row;
        }, $rows), JSON_THROW_ON_ERROR));
        $importId = null;
        $this->audit->jalankan(Peranan::Superadmin, function () use (
            $actor, $year, $filename, $worksheet, $hash, $source, $digest, $rows, $errors, $errorCount,
            $ignored, $total, &$importId
        ) {
            $this->admin($actor);
            $this->lockYear($year);
            $previous = $this->current($year);
            if ($previous && $previous->cap_data === $digest && $errorCount === 0) {
                $this->gagal('fail', 'Data Disember ini telah disahkan untuk tahun tersebut; import pendua tidak dibenarkan.');
            }
            $pending = DB::table(self::IMPORT)->where('tahun', $year)->where('sha256', $hash)
                ->where('cap_data', $digest)->where('status', 'draf')->where('bil_ralat', $errorCount)
                ->where('menggantikan_id', $previous?->id)->exists();
            if ($pending) {
                $this->gagal('fail', 'Fail dan pratonton yang sama telah diimport. Buka rekod draf sedia ada.');
            }
            KitarHayatRujukanOrganisasi::rekodSumber('ptjs', array_values(array_unique(array_column($rows, 'ptj_id'))));
            KitarHayatRujukanOrganisasi::rekodSumber('aktiviti_kewangans', array_values(array_unique(array_column($rows, 'aktiviti_kewangan_id'))));
            $importId = DB::table(self::IMPORT)->insertGetId([
                'tahun' => $year, 'nama_fail' => $filename, 'helaian' => $worksheet, 'sha256' => $hash,
                'cap_data' => $digest, 'status' => 'draf', 'bil_baris' => count($rows),
                'bil_bukan_disember' => $ignored, 'bil_ralat' => $errorCount, 'ralat' => json_encode($errors, JSON_THROW_ON_ERROR),
                'jumlah_belanja' => (string) $total->toScale(2), 'diimport_oleh' => $actor->id,
                'menggantikan_id' => $previous?->id, 'catatan_sumber' => $source,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_chunk($rows, 300) as $chunk) {
                DB::table(self::DETAIL)->insert(array_map(fn ($row) => ['import_id' => $importId] + $row, $chunk));
            }
            return new PeristiwaAudit('perbelanjaan_sejarah.diimport', self::IMPORT, (string) $importId,
                selepas: ['tahun' => $year, 'sha256' => $hash, 'bil_baris' => count($rows), 'bil_ralat' => $errorCount,
                    'jumlah_belanja' => (string) $total->toScale(2)]);
        });
        return $importId;
    }

    public function sahkan(User $actor, int $id, string $reason): void
    {
        $this->admin($actor);
        $this->audit->jalankan(Peranan::Superadmin, function () use ($actor, $id, $reason) {
            $this->admin($actor);
            $draft = DB::table(self::IMPORT)->where('id', $id)->first();
            abort_if($draft === null, 404);
            $this->tahun((int) $draft->tahun);
            if ((int) $draft->tahun >= now('Asia/Kuala_Lumpur')->year) {
                $this->gagal('pengesahan', 'Tahun kewangan belum berakhir; hanya tahun yang telah selesai boleh disahkan.');
            }
            $this->lockYear((int) $draft->tahun);
            $draft = DB::table(self::IMPORT)->where('id', $id)->lockForUpdate()->first();
            $previous = $this->current((int) $draft->tahun);
            if ($draft->status !== 'draf' || (int) $draft->bil_ralat !== 0 || (int) $draft->bil_baris === 0) {
                $this->gagal('pengesahan', 'Hanya pratonton Disember yang sah dan tanpa ralat boleh disahkan.');
            }
            if ($draft->menggantikan_id !== $previous?->id) {
                $this->gagal('pengesahan', 'Versi tahun ini telah berubah. Muat naik semula untuk pratonton pembetulan.');
            }
            if ($previous && $previous->cap_data === $draft->cap_data) {
                $this->gagal('pengesahan', 'Data yang sama sudah disahkan.');
            }
            // Completeness is attested by the Superadmin; the source lacks an authoritative roster of zero-spend PTJs.
            if ($previous) {
                DB::table(self::IMPORT)->where('id', $previous->id)->update(['status' => 'diganti', 'updated_at' => now()]);
            }
            DB::table(self::IMPORT)->where('id', $id)->update([
                'status' => 'disahkan', 'disahkan_oleh' => $actor->id, 'disahkan_pada' => now(),
                'alasan_pengesahan' => $reason, 'updated_at' => now(),
            ]);
            return new PeristiwaAudit('perbelanjaan_sejarah.disahkan', self::IMPORT, (string) $id,
                sebelum: ['import_id' => $previous?->id, 'jumlah_belanja' => $previous?->jumlah_belanja],
                selepas: ['tahun' => $draft->tahun, 'jumlah_belanja' => $draft->jumlah_belanja, 'bil_baris' => $draft->bil_baris],
                alasan: $reason, wajibAlasan: true);
        });
    }

    public function disahkan(): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::DETAIL.' as detail')->join(self::IMPORT.' as sumber', 'sumber.id', '=', 'detail.import_id')
            ->where('sumber.status', 'disahkan');
    }

    private function current(int $year): ?object
    {
        return DB::table(self::IMPORT)->where('tahun', $year)->where('status', 'disahkan')->first();
    }

    private function lockYear(int $year): void
    {
        DB::select('SELECT pg_advisory_xact_lock(149010, ?)', [$year]);
    }

    private function admin(User $actor): void
    {
        abort_unless((int) auth()->id() === $actor->id && $actor->is_active &&
            $actor->penugasanPeranan()->where('peranan', Peranan::Superadmin->value)->exists(), 403);
    }

    private function tahun(int $year): void
    {
        if ($year < 1900 || $year > now('Asia/Kuala_Lumpur')->year) {
            $this->gagal('tahun', 'Tahun kewangan mesti sah dan bukan tahun hadapan.');
        }
    }

    private function nama(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));
    }

    private function teks(mixed $value, int $max, string $label): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $max || str_starts_with(trim($value), '#')) {
            throw new \InvalidArgumentException("{$label} tidak sah atau kosong.");
        }
        return trim($value);
    }

    private function kod(mixed $value, int $width, string $label, bool $alpha = false): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException("{$label} tidak sah.");
        }
        $code = strtoupper(trim((string) $value));
        if (ctype_digit($code) && strlen($code) <= $width) {
            $code = str_pad($code, $width, '0', STR_PAD_LEFT);
        }
        if (strlen($code) !== $width || !preg_match($alpha ? '/^[A-Z0-9]+$/D' : '/^[0-9]+$/D', $code)) {
            throw new \InvalidArgumentException("{$label} tidak sah.");
        }
        return $code;
    }

    private function wang(mixed $value, string $label, bool $required = false): ?string
    {
        if ($value === null || $value === '') {
            if (!$required) return null;
            throw new \InvalidArgumentException("{$label} mesti diisi; kosong bukan sifar.");
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException("{$label} bukan amaun yang sah.");
        }
        $value = trim((string) $value);
        if (!preg_match('/^-?(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]+)?$/D', $value)) {
            throw new \InvalidArgumentException("{$label} bukan amaun yang sah.");
        }
        try {
            // Money is stored exactly at sen precision; do not silently round malformed inputs.
            $amount = BigDecimal::of(str_replace(',', '', $value))->toScale(2, RoundingMode::Unnecessary);
            if ($amount->abs()->isGreaterThanOrEqualTo('1000000000000000000')) {
                throw new \InvalidArgumentException("{$label} melebihi had.");
            }
            return (string) $amount;
        } catch (\Brick\Math\Exception\MathException) {
            throw new \InvalidArgumentException("{$label} mesti dalam ketepatan sen.");
        }
    }

    private function gagal(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
