<?php

namespace App\Services;

use App\Models\RujukanOs;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use stdClass;

/** One approved monthly MySTEP source template across existing catalogue variants. */
class DefinisiMystep extends DefinisiAnggaran
{
    public const VERSION = 'os29000.mystep.v2';
    public const LEGACY_VERSION = 'os29000.mystep.v1';
    public const WHOLE_MONTH_MESSAGE = 'Tempoh MySTEP mesti meliputi bulan kalendar penuh. Tarikh Mula mesti hari pertama dan Tarikh Tamat mesti hari terakhir bulan.';
    private const FIELDS = ['kategori1','tujuan','kategori2','tarikh_mula','tarikh_tamat','bil_unit','bil_bulan'];
    public function __construct(private int $year, private array $publishedRates = []) {}
    public function supports(RujukanOs $os): bool
    {
        return $os->kod_objek==='29000' && !$os->dikecualikan && in_array($os->butiran_perbelanjaan,
            ['MySTEP','MySTEP - Guru Ganti','MySTEP - Pembantu Pengurusan Murid (PPM) Ganti'],true);
    }
    private function choices(string $file,string $label): array
    {
        $handle=fopen(base_path('docs/references/'.$file),'rb');if($handle===false)throw new RuntimeException('Rujukan MySTEP tidak tersedia.');
        try{
            if(fgetcsv($handle,0,',','"','')!==['Source Row',$label])throw new RuntimeException('Struktur rujukan MySTEP tidak sah.');
            $values=[];$count=0;
            while(($row=fgetcsv($handle,0,',','"',''))!==false){$count++;if(count($row)!==2||$row[0]!==strval($count)||$row[1]==='')throw new RuntimeException('Rekod MySTEP tidak sah.');$values[]=$row[1];}
            if($count!==11)throw new RuntimeException('Rujukan MySTEP tidak lengkap.');return array_values(array_unique($values));
        }finally{fclose($handle);}
    }
    public function categories(): array {return app(RujukanPilihanOs::class)->choices('mystep-category', $this->choices('OS29000-mystep-kategori1-source.csv','Kategori1'));}
    public function purposes(): array {return app(RujukanPilihanOs::class)->choices('mystep-purpose', $this->choices('OS29000-mystep-tujuan-source.csv','Tujuan Lantikan'));}
    public function selector(): string {return 'kategori2';}
    public function inputHelp(): string {return 'Semua tujuan lantikan tersedia bagi setiap kategori. Kadar bulanan menggunakan JUMLAH rujukan Taraf Akademik. Isi bilangan orang dan julat bulan kalendar penuh. Tempoh dikira daripada tarikh; bilangan bulan untuk rekod lama dikekalkan selagi tarikh tidak dipinda.';}
    public function columns(): array
    {
        $min=sprintf('%04d-01-01',$this->year);$max=sprintf('%04d-12-31',$this->year);
        return [
            ['key'=>'tempat_bertugas_id','context'=>true,'label'=>'Tempat Bertugas','type'=>'select','options'=>'places','width'=>230],
            ['key'=>'kategori1','label'=>'Kategori1 — MySTEP','type'=>'select','options'=>'values','values'=>$this->categories(),'width'=>230],
            ['key'=>'tujuan','label'=>'Tujuan Lantikan','type'=>'select','options'=>'values','values'=>$this->purposes(),'width'=>290],
            ['key'=>'kategori2','label'=>'Kategori2 — Taraf Akademik','type'=>'select','options'=>'references','width'=>340],
            ['key'=>'tarikh_mula','label'=>'Tarikh Mula','type'=>'date','min'=>$min,'max'=>$max,'width'=>160],
            ['key'=>'tarikh_tamat','label'=>'Tarikh Tamat','type'=>'date','min'=>$min,'max'=>$max,'width'=>160],
            ['key'=>'tempoh','label'=>'Tempoh','type'=>'output','formula'=>['operation'=>'mystepWholeMonths','inputs'=>['tarikh_mula','tarikh_tamat'],'partialMessage'=>self::WHOLE_MONTH_MESSAGE],'width'=>190],
            ['key'=>'bil_unit','label'=>'Bil. Unit','type'=>'decimal','width'=>120],
            ['key'=>'unit','label'=>'Unit','type'=>'output','value'=>'Orang','width'=>90],
            ['key'=>'kadar','label'=>'Kadar Bulanan (RM/ Orang)','type'=>'output','reference'=>'kadar','money'=>true,'numeric'=>true,'width'=>180],
            ['key'=>'preview','label'=>'Anggaran Setahun (RM) — Pratonton','type'=>'output','money'=>true,'numeric'=>true,'formula'=>['operation'=>'multiply','inputs'=>['bil_unit','kadar','bil_bulan']],'width'=>210],
        ];
    }
    public function references(): array
    {
        $handle=fopen(base_path('docs/references/OS29000-mystep-taraf-akademik-kadar-source.csv'),'rb');if($handle===false)throw new RuntimeException('Kadar MySTEP tidak tersedia.');
        try{
            if(fgetcsv($handle,0,',','"','')!==['Taraf Akademik','Upah Tetap (RM)','KWSP (RM)','PERKESO (RM)','JUMLAH / Kadar (RM)'])throw new RuntimeException('Struktur kadar MySTEP tidak sah.');
            $rows=[];while(($row=fgetcsv($handle,0,',','"',''))!==false){if(count($row)!==5||$row[0]===''||!preg_match('/^\d+\.\d{2}$/D',$row[4])||isset($rows[$row[0]]))throw new RuntimeException('Rekod kadar MySTEP tidak sah.');$rows[$row[0]]=['kadar'=>$this->publishedRates[$row[0]] ?? $row[4]];}
            if(count($rows)!==4)throw new RuntimeException('Kadar MySTEP tidak lengkap.');return $rows;
        }finally{fclose($handle);}
    }
    public function validate(array $rows, array $preserved = []): array
    {
        return $this->validateRows($rows, $preserved);
    }

    private function validateRows(array $rows, array $preserved = [], bool $stored = false): array
    {
        $fields = $stored ? self::FIELDS : array_diff(self::FIELDS, ['bil_bulan']);
        $decimal=['nullable','string','max:128','regex:/^-?\d+(?:\.\d+)?$/D'];
        $validator=Validator::make(['rekod'=>$rows],[
            'rekod'=>'present|array','rekod.*'=>'required|array:butiran_id,semakan_butiran,tempat_bertugas_id,'.implode(',', $fields),
            'rekod.*.butiran_id'=>'sometimes|required|integer|min:1|distinct','rekod.*.semakan_butiran'=>'sometimes|required|integer|min:0',
            'rekod.*.tempat_bertugas_id'=>'required|integer|min:1','rekod.*.kategori1'=>['nullable','string',Rule::in($this->categories())],
            'rekod.*.tujuan'=>['nullable','string',Rule::in($this->purposes())],'rekod.*.kategori2'=>['nullable','string',Rule::in(array_keys($this->references()))],
            'rekod.*.tarikh_mula'=>'bail|nullable|string|date_format:Y-m-d','rekod.*.tarikh_tamat'=>'bail|nullable|string|date_format:Y-m-d',
            'rekod.*.bil_unit'=>$decimal,'rekod.*.bil_bulan'=>$stored ? $decimal : 'missing',
        ],['in'=>'Pilih nilai rujukan yang sah.','date_format'=>'Gunakan tarikh yang sah.','regex'=>'Gunakan nombor perpuluhan biasa.','array'=>'Struktur baris tidak sah.']);
        $validator->after(function($validator) use($rows,$preserved){
            foreach($rows as $i=>$row){if(!is_array($row))continue;
                foreach(['tarikh_mula','tarikh_tamat'] as $field){$key='rekod.'.$i.'.'.$field;$value=$row[$field] ?? null;if(is_string($value)&&$value!==''&&!$validator->errors()->has($key)&&substr($value,0,4)!==sprintf('%04d',$this->year))$validator->errors()->add($key,'Tarikh mesti dalam tahun Kitaran.');}
                $start = $row['tarikh_mula'] ?? null;
                $end = $row['tarikh_tamat'] ?? null;
                $startKey = 'rekod.'.$i.'.tarikh_mula';
                $endKey = 'rekod.'.$i.'.tarikh_tamat';
                if ($validator->errors()->has($startKey) || $validator->errors()->has($endKey)) continue;
                if ($start && $end && $end < $start) {
                    $validator->errors()->add($endKey, 'Tarikh Tamat tidak boleh mendahului Tarikh Mula.');
                } elseif ($start && $end && !isset($preserved[$i]) && $this->wholeMonths($start, $end) === null) {
                    $validator->errors()->add(str_ends_with($start, '-01') ? $endKey : $startKey, self::WHOLE_MONTH_MESSAGE);
                }
            }
        });return $validator->validate()['rekod'];
    }
    public function preservesMonths(mixed $source, array $row): bool
    {
        if (!$source instanceof stdClass || ($source->definition ?? null) !== self::LEGACY_VERSION) return false;
        return ($source->tarikh_mula ?? null) === ($row['tarikh_mula'] ?? null)
            && ($source->tarikh_tamat ?? null) === ($row['tarikh_tamat'] ?? null);
    }

    private function wholeMonths(?string $start, ?string $end): ?string
    {
        if (!$start || !$end || !str_ends_with($start, '-01')) return null;
        $period = TempohKalendar::parts($start, $end);
        return $period && $period['days'] === 0 ? (string) ($period['years'] * 12 + $period['months']) : null;
    }

    public function source(array $row, ?stdClass $preserved = null): stdClass
    {
        $data = ['definition' => $preserved ? self::LEGACY_VERSION : self::VERSION];
        foreach (self::FIELDS as $key) $data[$key] = $row[$key] ?? null;
        $data['bil_bulan'] = $preserved ? $preserved->bil_bulan : $this->wholeMonths($data['tarikh_mula'], $data['tarikh_tamat']);
        return (object) $data;
    }
    public function readable(mixed $source): bool
    {
        $keys=['definition','kategori1','tujuan','kategori2','tarikh_mula','tarikh_tamat','bil_unit','bil_bulan'];
        if(!$source instanceof stdClass||!in_array($source->definition ?? null, [self::VERSION, self::LEGACY_VERSION], true)||array_diff($keys,array_keys(get_object_vars($source)))||array_diff(array_keys(get_object_vars($source)),$keys))return false;
        $row=get_object_vars($source);unset($row['definition']);$row['tempat_bertugas_id']=1;
        try {
            $this->validateRows([$row], $source->definition === self::LEGACY_VERSION ? [true] : [], stored: true);
        } catch (\Illuminate\Validation\ValidationException) {
            return false;
        }
        return $source->definition === self::LEGACY_VERSION
            || $source->bil_bulan === $this->wholeMonths($source->tarikh_mula, $source->tarikh_tamat);
    }
    public function duration(stdClass $source): ?int
    {
        $start=$source->tarikh_mula ?? null;$end=$source->tarikh_tamat ?? null;
        if(!is_string($start)||!is_string($end)||$start===''||$end==='')return null;
        $a=DateTimeImmutable::createFromFormat('!Y-m-d',$start);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$end);
        if(!$a||!$b||$a->format('Y-m-d')!==$start||$b->format('Y-m-d')!==$end||$b<$a)return null;
        return $a->diff($b)->days+1;
    }
    public function project(stdClass $source): array {return parent::project($source)+['tempoh'=>$this->duration($source),'bil_bulan'=>$source->bil_bulan];}
    public function preview(stdClass $source): ?string
    {
        $rate=$this->references()[$source->kategori2 ?? '']['kadar'] ?? null;$factors=[$source->bil_unit ?? null,$rate,$source->bil_bulan ?? null];
        if(in_array(null,$factors,true)||in_array('',$factors,true))return null;$value=BigDecimal::of('1');foreach($factors as $factor)$value=$value->multipliedBy($factor);
        $text=(string)$value;return str_contains($text,'.')?rtrim(rtrim($text,'0'),'.'):$text;
    }
}
