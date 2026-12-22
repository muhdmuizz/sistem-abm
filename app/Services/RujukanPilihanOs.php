<?php

namespace App\Services;

use App\Audit\PeristiwaAudit;
use App\Enums\Peranan;
use App\Models\RujukanOs;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Effective manual selections; source files and canonical calculation keys never change. */
final class RujukanPilihanOs
{
    public const TABLE = 'rujukan_pilihan_os';
    public const GROUPS = [
        'medical' => ['Jenis Kemudahan Perubatan', 'OS15000-bayaran-perubatan-kategori.csv', 3, null, true],
        'print' => ['Jenis Cetakan', 'OS24000-sewaan-mesin-fotostat-kategori.csv', 0, null, true],
        'utility-pukal' => ['Jenis Bil — Pukal', 'OS23000-perhubungan-utiliti-kategori.csv', 1, 'Pukal', true],
        'utility-bukan-pukal' => ['Jenis Bil — Bukan Pukal', 'OS23000-perhubungan-utiliti-kategori.csv', 1, 'Bukan Pukal', true],
        'mystep-category' => ['Kategori MySTEP', 'OS29000-mystep-kategori1-source.csv', 1, null, false],
        'mystep-purpose' => ['Tujuan Lantikan MySTEP', 'OS29000-mystep-tujuan-source.csv', 1, null, true],
    ];

    private array $cachedRows = [];
    private array $sourceRows = [];

    public function __construct(private JejakAudit $audit, private KawalanPenyediaanKewangan $guard) {}

    public static function groupsFor(RujukanOs $os): array
    {
        if ($os->dikecualikan) { return []; }
        return match ($os->kod_objek.'|'.$os->butiran_perbelanjaan) {
            '15000|Bayaran Perubatan' => ['medical'],
            '24000|Sewaan Mesin Fotostat dan Riso', '29000|Bacaan Meter Mesin Fotostat' => ['print'],
            '23000|Perhubungan dan Utiliti' => ['utility-pukal', 'utility-bukan-pukal'],
            '42000|Bayaran Bil Utiliti Sekolah Bantuan Kerajaan (SBK)' => ['utility-pukal'],
            '29000|MySTEP', '29000|MySTEP - Guru Ganti', '29000|MySTEP - Pembantu Pengurusan Murid (PPM) Ganti' => ['mystep-category', 'mystep-purpose'],
            default => [],
        };
    }

    public function baseline(string $group): array
    {
        abort_unless(isset(self::GROUPS[$group]), 404);
        if (isset($this->sourceRows[$group])) { return $this->sourceRows[$group]; }
        [, $file, $column, $filter] = self::GROUPS[$group];
        $handle = fopen(base_path('docs/references/'.$file), 'rb');
        if (!$handle) { throw new \RuntimeException('Rujukan tidak tersedia.'); }
        try {
            fgetcsv($handle, 0, ',', '"', '');
            $values = [];
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($filter !== null && $row[0] !== $filter) { continue; }
                $value = $row[$column] ?? '';
                if ($value === '') { throw new \RuntimeException('Rujukan pilihan tidak sah.'); }
                $values[$value] = $value;
            }
            return $this->sourceRows[$group] = array_values($values);
        } finally { fclose($handle); }
    }

    /** Source rows are virtual until amended; avoid duplicating the immutable file. */
    public function rows(string $group, bool $fresh = false): array
    {
        if (!$fresh && isset($this->cachedRows[$group])) { return $this->cachedRows[$group]; }
        $rows = [];
        foreach ($this->baseline($group) as $value) {
            $rows[$value] = (object) ['id'=>null, 'kumpulan'=>$group, 'kanonik'=>$value, 'nama'=>$value,
                'sumber_asal'=>true, 'rujukan_kelulusan'=>null, 'nyahaktif_pada'=>null, 'digunakan_pada'=>null, 'semakan'=>0];
        }
        foreach (DB::table(self::TABLE)->where('kumpulan', $group)->orderBy('id')->get() as $row) {
            $rows[$row->kanonik] = $row;
        }
        return $this->cachedRows[$group] = $rows;
    }

    public function choices(string $group, array $source): array
    {
        foreach ($this->rows($group) as $key => $row) {
            if (!$row->sumber_asal) { $source[] = $key; }
        }
        return $source;
    }

    public function addManual(string $group, array $base, array $prototype): array
    {
        foreach ($this->rows($group) as $key => $row) {
            if (!$row->sumber_asal) { $base[$key] = $prototype; }
        }
        return $base;
    }

    public function row(string $group, string $key): object
    {
        foreach ($this->rows($group) as $row) {
            if (hash_equals($this->key($row->kanonik), $key)) { return $row; }
        }
        abort(404);
    }

    public function key(string $canonical): string { return hash('sha256', $canonical); }
    public function revision(object $row): string { return hash('sha256', json_encode([$row->kumpulan,$row->kanonik,$row->id,(int)$row->semakan,$row->digunakan_pada], JSON_THROW_ON_ERROR)); }

    private function lock(): void
    {
        abort_unless($this->guard->actor()->penugasanPeranan->contains('peranan', Peranan::Superadmin), 403);
        DB::select('select pg_advisory_xact_lock(41620101, 8080)');
        $this->cachedRows = [];
    }

    private function ensureUnique(string $group, string $label, ?string $except = null): void
    {
        foreach ($this->rows($group) as $row) {
            if ($row->kanonik !== $except && (mb_strtolower($row->nama) === mb_strtolower($label)
                || mb_strtolower($row->kanonik) === mb_strtolower($label))) {
                throw ValidationException::withMessages(['nama'=>'Nama rujukan ini sudah digunakan.']);
            }
        }
    }

    public function create(string $group, string $label, string $approval, string $reason): void
    {
        DB::transaction(function () use ($group,$label,$approval,$reason) {
            $this->lock();
            $this->audit->jalankan(Peranan::Superadmin, function () use ($group,$label,$approval,$reason) {
            abort_unless(self::GROUPS[$group][4] ?? false, 422);
            $label = trim($label);
            if ($label === '' || preg_match('/^[0-9]+$/D', $label)) { throw ValidationException::withMessages(['nama'=>'Masukkan nama rujukan yang sah.']); }
            $this->ensureUnique($group, $label);
            $row = ['kumpulan'=>$group,'kanonik'=>$label,'nama'=>$label,'sumber_asal'=>false,'rujukan_kelulusan'=>$approval];
            $id = DB::table(self::TABLE)->insertGetId($row);
            return new PeristiwaAudit('os.option.created', self::TABLE, (string)$id, [], $row, $reason, true);
            });
        });
        $this->cachedRows = [];
    }

    public function change(string $group, string $key, string $revision, string $action, ?string $label, string $reason): void
    {
        DB::transaction(function () use ($group,$key,$revision,$action,$label,$reason) {
            $this->lock();
            $this->audit->jalankan(Peranan::Superadmin, function () use ($group,$key,$revision,$action,$label,$reason) {
            $row = $this->row($group,$key);
            abort_unless(hash_equals($this->revision($row), $revision),409,'Rujukan telah berubah. Muat semula.');
            $before = ['nama'=>$row->nama,'nyahaktif_pada'=>$row->nyahaktif_pada];
            if ($action === 'pinda') {
                $label = trim((string)$label);
                if ($label === '') { throw ValidationException::withMessages(['nama'=>'Masukkan nama rujukan yang sah.']); }
                $this->ensureUnique($group,$label,$row->kanonik);
                $after = ['nama'=>$label];
            } elseif ($action === 'padam') {
                abort_if($row->sumber_asal || $row->digunakan_pada !== null,409,'Rujukan asal atau yang pernah digunakan tidak boleh dipadam.');
                DB::table(self::TABLE)->where('id',$row->id)->delete();
                return new PeristiwaAudit('os.option.deleted',self::TABLE,(string)$row->id,(array)$row,[],$reason,true);
            } else {
                abort_unless($action === ($row->nyahaktif_pada === null ? 'nyahaktifkan' : 'aktifkan-semula'),409);
                $after = ['nyahaktif_pada'=>$row->nyahaktif_pada === null ? now()->toIso8601String() : null];
            }
            $values = array_replace($before,$after,['semakan'=>(int)$row->semakan+1]);
            if ($row->id === null) {
                $id = DB::table(self::TABLE)->insertGetId(['kumpulan'=>$group,'kanonik'=>$row->kanonik,'sumber_asal'=>true] + $values);
            } else {
                $id = $row->id; DB::table(self::TABLE)->where('id',$id)->update($values);
            }
            return new PeristiwaAudit('os.option.'.$action,self::TABLE,(string)$id,$before,$after,$reason,true);
            });
        });
        $this->cachedRows = [];
    }

    private function payloadGroups(stdClass $source): array
    {
        return match ($source->definition ?? null) {
            DefinisiPerubatan::VERSION => ['medical'=>'kategori1'],
            DefinisiBacaanMeter::VERSION,DefinisiSewaanFotostat::VERSION => ['print'=>'kategori1'],
            DefinisiUtilitiSbk::VERSION => ['utility-pukal'=>'kategori2'],
            DefinisiPerhubunganUtiliti::VERSION => match ($source->kategori1 ?? null) {
                'Pukal'=>['utility-pukal'=>'kategori2'],'Bukan Pukal'=>['utility-bukan-pukal'=>'kategori2'],default=>[],
            },
            DefinisiMystep::VERSION,DefinisiMystep::LEGACY_VERSION => ['mystep-category'=>'kategori1','mystep-purpose'=>'tujuan'],
            default => [],
        };
    }

    /** Runs inside the central source transaction, so no inactive addition races or deletions of used custom options. */
    public function validatePayload(stdClass $next, ?stdClass $old = null): void
    {
        $groups = $this->payloadGroups($next);
        if (!$groups) { return; }
        DB::select('select pg_advisory_xact_lock_shared(41620101, 8080)');
        $prior = $old ? $this->payloadGroups($old) : [];
        foreach ($groups as $group=>$field) {
            $value = $next->{$field} ?? null;
            if ($value === null || $value === '') { continue; }
            $row = is_string($value) ? ($this->rows($group, true)[$value] ?? null) : null;
            $retained = isset($prior[$group]) && $value === ($old->{$prior[$group]} ?? null);
            if (!$row || (!$retained && $row->nyahaktif_pada !== null)) {
                throw ValidationException::withMessages(['rekod.'.$field=>'Pilih rujukan aktif untuk penggunaan baharu.']);
            }
            if (!$row->sumber_asal && $row->digunakan_pada === null) {
                DB::table(self::TABLE)->where('id',$row->id)->whereNull('digunakan_pada')->update(['digunakan_pada'=>now()]);
                unset($this->cachedRows[$group]);
            }
        }
    }

    public function decorate(DefinisiAnggaran $definition, array $columns): array
    {
        $fields = match (true) {
            $definition instanceof DefinisiPerubatan => ['kategori1'=>'medical'],
            $definition instanceof DefinisiBacaanMeter => ['kategori1'=>'print'],
            $definition instanceof DefinisiUtilitiSbk => ['kategori2'=>'utility-pukal'],
            $definition instanceof DefinisiMystep => ['kategori1'=>'mystep-category','tujuan'=>'mystep-purpose'],
            default => [],
        };
        foreach ($columns as &$column) {
            if ($definition instanceof DefinisiPerhubunganUtiliti && $column['key'] === 'kategori2') {
                foreach (['Pukal'=>'utility-pukal','Bukan Pukal'=>'utility-bukan-pukal'] as $parent=>$group) {
                    $rows = $this->rows($group);
                    $column['activeValuesByParent'][$parent] = array_keys(array_filter($rows,fn ($r)=>$r->nyahaktif_pada===null));
                    $column['optionLabelsByParent'][$parent] = array_map(fn ($r)=>$r->nama,$rows);
                }
            } elseif (isset($fields[$column['key']])) {
                $rows = $this->rows($fields[$column['key']]);
                $column['activeValues'] = array_keys(array_filter($rows,fn ($r)=>$r->nyahaktif_pada===null));
                $column['optionLabels'] = array_map(fn ($r)=>$r->nama,$rows);
            }
        }
        return $columns;
    }
}
