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
        'mystep-academic' => ['Taraf Akademik MySTEP', 'OS29000-mystep-taraf-akademik-kadar-source.csv', 0, null, false],
        'overtime-purpose' => ['Tujuan Bayaran Lebih Masa', 'OS14000-program-aktiviti-tujuan-options.md', 0, null, false],
    ];

    /** CSV hierarchy adapters; no rate, unit, or calculation metadata is changed by this registry. */
    private const TREES = [
        'benefit' => ['OS15000-faedah-faedah-kewangan-yang-lain-kategori.csv', ['kategori1'=>2,'kategori2'=>3,'kategori3'=>4]],
        'rental' => ['OS24000-sewaan-umum-kategori.csv', ['kategori1'=>0,'kategori2'=>1,'kategori3'=>2]],
        'food' => ['OS25000-bahan-makanan-minuman-kategori.csv', ['kategori1'=>0]],
        'raw' => ['OS26000-bahan-mentah-kategori-kadar.csv', ['kategori1'=>0,'kategori2'=>1,'kategori3'=>2]],
        'office' => ['OS27000-bekalan-alat-pejabat-kategori-kadar.csv', ['kategori1'=>0,'kategori2'=>1]],
        'uniform' => ['OS27000-pakaian-seragam-kadar.csv', ['kategori1'=>0]],
        'maintenance' => ['OS28000-penyelenggaraan-kategori-kadar.csv', ['kategori1'=>0,'kategori2'=>1]],
        'umum' => ['OS29000-umum-kategori-kadar.csv', ['kategori1'=>0,'kategori2'=>1]],
        'pakej' => ['OS29000-pakej-kategori.csv', ['kategori1'=>0]],
    ];

    private const DERIVED = [
        'travel'=>['kategori1','kategori2','lokasi'],
        'transfer'=>['kategori1','kategori2','kategori3','komponen','lokasi'],
        'transport'=>['kategori1','kategori2','kategori3','lokasi'],
    ];

    private array $treeGroups = [];
    private array $cachedRows = [];
    private array $sourceRows = [];

    public function __construct(private JejakAudit $audit, private KawalanPenyediaanKewangan $guard) {}

    public static function groupsFor(RujukanOs $os): array
    {
        if ($os->dikecualikan) { return []; }
        $identity = $os->kod_objek.'|'.$os->butiran_perbelanjaan;
        $simple = match ($identity) {
            '14000|Bayaran Lebih Masa' => ['overtime-purpose'],
            '15000|Bayaran Perubatan' => ['medical'],
            '24000|Sewaan Mesin Fotostat dan Riso', '29000|Bacaan Meter Mesin Fotostat' => ['print'],
            '23000|Perhubungan dan Utiliti' => ['utility-pukal', 'utility-bukan-pukal'],
            '42000|Bayaran Bil Utiliti Sekolah Bantuan Kerajaan (SBK)' => ['utility-pukal'],
            '29000|MySTEP', '29000|MySTEP - Guru Ganti', '29000|MySTEP - Pembantu Pengurusan Murid (PPM) Ganti' => ['mystep-category', 'mystep-purpose', 'mystep-academic'],
            default => [],
        };
        $tree = match ($identity) {
            '15000|Faedah-faedah Kewangan Yang Lain'=>'benefit',
            '21000|Perjalanan Sara Hidup (Umum)', '21000|Perjalanan Sara Hidup (Sukan)', '21000|Perjalanan Sara Hidup (Kokurikulum)'=>'travel',
            '21000|Tuntutan Perbelanjaan Pertukaran'=>'transfer',
            '22000|'.DefinisiPengangkutan::LABEL=>'transport',
            '24000|Sewaan'=>'rental',
            '25000|Bahan-bahan Makanan dan Minuman'=>'food',
            '26000|'.DefinisiBahanMentah::GENERAL=>'raw',
            '27000|Bekalan Alat Pejabat'=>'office',
            '27000|Pakaian Seragam'=>'uniform',
            '28000|Penyelenggaraan dan Pembaikan Kecil Yang Dibeli'=>'maintenance',
            '29000|Perkhidmatan Iktisas dan Perkhidmatan Lain Yang Dibeli dan Hospitaliti'=>'umum',
            '29000|Pakej (Mesyuarat/ Bengkel/ Kursus)'=>'pakej',
            default=>null,
        };
        return $tree === null ? $simple : array_keys(app(self::class)->treeGroups($tree));
    }

    private function treeKey(string $family, string $field, array $parents): string
    {
        return $family.'-'.substr(hash('sha256',json_encode([$field,$parents],JSON_THROW_ON_ERROR)),0,32);
    }

    /** Every nonblank level gets its own exact-parent group; duplicated names in different branches stay independent. */
    private function treeGroups(string $family): array
    {
        if (isset($this->treeGroups[$family])) { return $this->treeGroups[$family]; }
        if (isset(self::DERIVED[$family])) { return $this->treeGroups[$family]=$this->derivedGroups($family); }
        [$file,$fields] = self::TREES[$family];
        $handle = fopen(base_path('docs/references/'.$file),'rb');
        if (!$handle) { throw new \RuntimeException('Rujukan tidak tersedia.'); }
        $groups = [];
        try {
            fgetcsv($handle,0,',','"','');
            while (($row=fgetcsv($handle,0,',','"','')) !== false) {
                $parents=[];
                foreach ($fields as $field=>$column) {
                    $value=$row[$column] ?? '';
                    if ($value==='') { break; }
                    $key=$this->treeKey($family,$field,$parents);
                    if (!isset($groups[$key])) {
                        $level = count($parents)+1;
                        $label = 'Kategori '.$level.($parents ? ' · '.implode(' / ',$parents) : '');
                        $filters=[]; foreach ($parents as $parent=>$parentValue) { $filters[$fields[$parent]]=$parentValue; }
                        // New equipment types reuse the existing contract/noncontract and parent equipment rule.
                        $canAdd=$family==='rental' && $field==='kategori3' && ($parents['kategori2'] ?? '')!=='Tanah';
                        $groups[$key]=['info'=>[$label,$file,$column,$filters,$canAdd], 'field'=>$field,'parents'=>$parents,'values'=>[]];
                    }
                    $groups[$key]['values'][$value]=$value;
                    $parents[$field]=$value;
                }
            }
        } finally { fclose($handle); }
        return $this->treeGroups[$family]=$groups;
    }

    private function derivedGroups(string $family): array
    {
        $definition=match($family) {
            'travel'=>new DefinisiPerjalanan(2028),
            'transfer'=>new DefinisiPertukaran,
            'transport'=>new DefinisiPengangkutan,
        };
        $fields=self::DERIVED[$family]; $groups=[];
        $walk=function (array $branch,array $parents,int $level) use (&$walk,&$groups,$family,$fields) {
            if (!isset($fields[$level])) { return; }
            $field=$fields[$level]; $key=$this->treeKey($family,$field,$parents);
            foreach ($branch as $value=>$child) {
                $value=(string)$value;
                if ($value!=='') {
                    $parentLabel=implode(' / ',array_filter($parents,fn($v)=>$v!==''));
                    $label=match($field) {'lokasi'=>'Lokasi','komponen'=>'Komponen Tuntutan',default=>'Kategori '.($level+1)};
                    $groups[$key] ??= ['info'=>[$label.($parentLabel!==''?' · '.$parentLabel:''),'',0,[],false],'field'=>$field,'parents'=>$parents,'values'=>[]];
                    $groups[$key]['values'][$value]=$value;
                }
                if (is_array($child)) { $walk($child,$parents+[$field=>$value],$level+1); }
            }
        };
        $walk($definition->references(),[],0);
        return $groups;
    }

    public function groupInfo(string $group): array
    {
        if (isset(self::GROUPS[$group])) { return self::GROUPS[$group]; }
        $family=explode('-',$group,2)[0];
        abort_unless(isset(self::TREES[$family])||isset(self::DERIVED[$family]),404);
        return $this->treeGroups($family)[$group]['info'] ?? abort(404);
    }

    private function definitionTree(DefinisiAnggaran $definition): ?string
    {
        return match (true) {
            $definition instanceof DefinisiFaedah=>'benefit',
            $definition instanceof DefinisiPerjalanan=>'travel',
            $definition instanceof DefinisiPertukaran=>'transfer',
            $definition instanceof DefinisiPengangkutan=>'transport',
            $definition instanceof DefinisiSewaanUmum=>'rental',
            get_class($definition)===DefinisiAnggaran::class, $definition instanceof DefinisiMakananMinuman=>'food',
            $definition instanceof DefinisiBahanMentah=>'raw',
            $definition instanceof DefinisiAlatPejabat=>'office',
            $definition instanceof DefinisiPakaianSeragam=>'uniform',
            $definition instanceof DefinisiPenyelenggaraan=>'maintenance',
            $definition instanceof DefinisiUmum=>'umum',
            $definition instanceof DefinisiPakej=>'pakej',
            default=>null,
        };
    }

    private function payloadTree(stdClass $source): ?string
    {
        return match ($source->definition ?? null) {
            DefinisiFaedah::VERSION=>'benefit',
            DefinisiPerjalanan::VERSION,TuntutanPerjalananBerkumpulan::VERSION=>'travel',
            DefinisiPertukaran::VERSION=>'transfer',
            DefinisiPengangkutan::VERSION=>'transport',
            DefinisiSewaanUmum::VERSION,'os24000.sewaan-umum.v1'=>'rental',
            DefinisiAnggaran::VERSION=>'food',
            DefinisiBahanMentah::VERSION=>'raw',
            DefinisiAlatPejabat::VERSION=>'office',
            DefinisiPakaianSeragam::VERSION,'os27000.pakaian-seragam.v2'=>'uniform',
            DefinisiPenyelenggaraan::VERSION=>'maintenance',
            DefinisiUmum::VERSION,DefinisiUmumBerkumpulan::GROUP_VERSION=>'umum',
            DefinisiPakej::VERSION,DefinisiPakejBerkumpulan::GROUP_VERSION=>'pakej',
            default=>null,
        };
    }

    public function addTreeManual(string $family,array $base,array $prototype): array
    {
        foreach ($this->treeGroups($family) as $key=>$group) {
            if (!$group['info'][4]) { continue; }
            $branch=&$base;
            foreach ($group['parents'] as $parent) { $branch=&$branch[$parent]; }
            $branch=$this->addManual($key,$branch,$prototype);
            unset($branch);
        }
        return $base;
    }

    public function baseline(string $group): array
    {
        if (isset($this->sourceRows[$group])) { return $this->sourceRows[$group]; }
        if ($group==='overtime-purpose') { return $this->sourceRows[$group]=DefinisiLebihMasa::PURPOSES; }
        [, $file, $column, $filter] = $this->groupInfo($group);
        if (is_array($filter)) {
            $family=explode('-',$group,2)[0];
            return $this->sourceRows[$group]=array_values($this->treeGroups($family)[$group]['values']);
        }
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
            abort_unless($this->groupInfo($group)[4], 422);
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
            DefinisiMystep::VERSION,DefinisiMystep::LEGACY_VERSION => ['mystep-category'=>'kategori1','mystep-purpose'=>'tujuan','mystep-academic'=>'kategori2'],
            DefinisiLebihMasa::VERSION => str_starts_with((string)($source->tujuan ?? ''),'Program #') ? [] : ['overtime-purpose'=>'tujuan'],
            default => [],
        };
    }

    /** Runs inside the central source transaction, so no inactive addition races or deletions of used custom options. */
    public function validatePayload(stdClass $next, ?stdClass $old = null): void
    {
        $groups = $this->payloadGroups($next);
        $tree=$this->payloadTree($next);
        if (!$groups && $tree===null) { return; }
        DB::select('select pg_advisory_xact_lock_shared(41620101, 8080)');
        $prior = $old ? $this->payloadGroups($old) : [];
        foreach ($groups as $group=>$field) {
            $value = $next->{$field} ?? null;
            $retained = isset($prior[$group]) && $value === ($old->{$prior[$group]} ?? null);
            $this->validateChoice($group,$field,$value,$retained);
        }
        if ($tree===null) { return; }
        if (($next->definition ?? null)===TuntutanPerjalananBerkumpulan::VERSION) {
            $fields=static function(?stdClass $s): ?stdClass {
                if (!$s) return null;
                if (!isset($s->claim)) return $s;
                [$category,$component]=array_pad(explode('|',$s->claim,2),2,'');
                return (object)['kategori1'=>$category,'kategori2'=>$component,'lokasi'=>$s->lokasi ?? null];
            };
            $this->validateTree('travel',$fields($next),$fields($old)); return;
        }
        if (is_array($next->komponen ?? null)) {
            $oldComponents=[];
            if (is_array($old?->komponen ?? null)) {
                foreach ($old->komponen as $component) { $oldComponents[$component->id]=$component; }
            } elseif ($old) { $oldComponents['00000000-0000-4000-8000-000000000001']=$old; }
            foreach ($next->komponen as $component) {
                $this->validateTree($tree,$component,$oldComponents[$component->id] ?? null);
            }
        } else { $this->validateTree($tree,$next,$old); }
    }

    private function validateChoice(string $group,string $field,mixed $value,bool $retained,bool $proposalAllowed=false): void
    {
        if ($value===null || $value==='') { return; }
        // Proposed items retain their own approved/ownership/withdrawal validation in the typed editor.
        if ($proposalAllowed && is_string($value) && str_starts_with($value,'cadangan:')) { return; }
        $row=is_string($value) ? ($this->rows($group,true)[$value] ?? null) : null;
        if (!$row || (!$retained && $row->nyahaktif_pada !== null)) {
            throw ValidationException::withMessages(['rekod.'.$field=>'Pilih rujukan aktif untuk penggunaan baharu.']);
        }
        if (!$row->sumber_asal && $row->digunakan_pada===null) {
            DB::table(self::TABLE)->where('id',$row->id)->whereNull('digunakan_pada')->update(['digunakan_pada'=>now()]);
            unset($this->cachedRows[$group]);
        }
    }

    private function validateTree(string $family,stdClass $next,?stdClass $old): void
    {
        $parents=[];
        foreach (self::DERIVED[$family] ?? array_keys(self::TREES[$family][1]) as $field) {
            $value=$next->{$field} ?? '';
            if ($value==='') { $parents[$field]=''; continue; }
            $key=$this->treeKey($family,$field,$parents);
            $retained=$old!==null && ($old->{$field} ?? null)===$value;
            foreach ($parents as $parent=>$parentValue) { $retained=$retained && ($old->{$parent} ?? '')===$parentValue; }
            if (isset($this->treeGroups($family)[$key])) {
                $this->validateChoice($key,$field,$value,$retained,in_array($family,['office','raw'],true));
            }
            $parents[$field]=$value;
        }
    }

    public function travelChoices(array $choices, ?stdClass $retained): array
    {
        foreach ($choices as $claim=>&$choice) {
            [$category,$component]=array_pad(explode('|',$claim,2),2,'');
            $a=$this->programOption('travel','kategori1',[],$category);
            $b=$component!==''?$this->programOption('travel','kategori2',['kategori1'=>$category],$component):null;
            $choice['active']=$a?->nyahaktif_pada===null && $b?->nyahaktif_pada===null;
            $option=$b ?? $a;
            if ($option && $option->nama!==$option->kanonik) { $choice['label']=$option->nama; }
            $locations=[]; $labels=[];
            foreach ($choice['locations'] as $location) {
                $row=$this->programOption('travel','lokasi',['kategori1'=>$category,'kategori2'=>$component],$location);
                if ($row?->nyahaktif_pada===null || ($retained?->claim===$claim && $retained?->lokasi===$location)) { $locations[]=$location; }
                if ($row && $row->nama!==$row->kanonik) { $labels[$location]=$row->nama; }
            }
            $choice['locations']=$locations; $choice['locationLabels']=$labels;
        }
        unset($choice);
        return $choices;
    }

    public function programOption(string $family,string $field,array $parents,string $value): ?object
    {
        $group=$this->treeKey($family,$field,$parents);
        if (!isset($this->treeGroups($family)[$group])) { return null; }
        return $this->rows($group)[$value] ?? null;
    }

    /** A programme selection is a new use even before a financial component is generated. */
    public function validateProgramOptions(array $components,array $services,array $previousComponents,array $previousServices): void
    {
        if (in_array(PilihanOsProgram::LEGACY_FEE, $services, true)
            && !in_array(PilihanOsProgram::LEGACY_FEE, $previousServices, true)) {
            throw ValidationException::withMessages([
                'rekod.perkhidmatan_terpilih' => 'Bayaran Yuran hanya tersedia dalam Butiran Bebas atau pilihan Program/ Aktiviti sedia ada.',
            ]);
        }
        if (!$components && !$services) { return; }
        DB::select('select pg_advisory_xact_lock_shared(41620101, 8080)');
        $key=$this->treeKey('pakej','kategori1',[]);
        foreach ($components as $component) { $this->validateChoice($key,'komponen',$component,in_array($component,$previousComponents,true)); }
        foreach (PilihanOsProgram::services() as $category=>$choices) {
            foreach (array_intersect($services,$choices) as $service) {
                $retained=in_array($service,$previousServices,true);
                $this->validateChoice($this->treeKey('umum','kategori1',[]),'perkhidmatan_terpilih',$category,$retained);
                $this->validateChoice($this->treeKey('umum','kategori2',['kategori1'=>$category]),'perkhidmatan_terpilih',$service,$retained);
            }
        }
    }

    public function decorate(DefinisiAnggaran $definition, array $columns): array
    {
        $fields = match (true) {
            $definition instanceof DefinisiPerubatan => ['kategori1'=>'medical'],
            $definition instanceof DefinisiBacaanMeter => ['kategori1'=>'print'],
            $definition instanceof DefinisiUtilitiSbk => ['kategori2'=>'utility-pukal'],
            $definition instanceof DefinisiMystep => ['kategori1'=>'mystep-category','tujuan'=>'mystep-purpose','kategori2'=>'mystep-academic'],
            $definition instanceof DefinisiLebihMasa => ['tujuan'=>'overtime-purpose'],
            default => [],
        };
        $tree=$this->definitionTree($definition);
        foreach ($columns as &$column) {
            if ($tree!==null) {
                foreach ($this->treeGroups($tree) as $key=>$group) {
                    if ($column['key']!==$group['field']) { continue; }
                    $rows=$this->rows($key);
                    $column['referenceOptionSets'][]=[
                        'parents'=>$group['parents'],
                        'active'=>array_keys(array_filter($rows,fn($r)=>$r->nyahaktif_pada===null)),
                        'labels'=>array_map(fn($r)=>$r->nama,array_filter($rows,fn($r)=>$r->nama!==$r->kanonik)),
                        'proposals'=>in_array($tree,['office','raw'],true),
                    ];
                }
            }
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
                if ($definition instanceof DefinisiLebihMasa) {
                    $column['activeValues']=array_merge($column['activeValues'],array_filter(array_keys($definition->references()),fn($v)=>str_starts_with($v,'Program #')));
                }
            }
        }
        return $columns;
    }
}
