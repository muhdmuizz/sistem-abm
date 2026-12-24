<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use DomainException;
use stdClass;

/** Canonical AD-008 field-identity mapping. The amount is supplied by the financial engine. */
final class PerbelanjaanColumns
{
    public const HEADERS = [
        'OBJEK SEBAGAI','JPNT/ PPD','SEKTOR/ SEKOLAH','NAMA PROGRAM/ AKTIVITI/ TUJUAN',
        'TARIKH MULA','TARIKH TAMAT','TEMPOH','TARIKH MULA KONTRAK KESELURUHAN',
        'TARIKH TAMAT KONTRAK KESELURUHAN','TEMPOH KONTRAK KESELURUHAN','NAMA','JAWATAN','GRED',
        'KATEGORI1','KATEGORI2','KATEGORI3','UNIT','GRED PENCERAMAH/ FASILITATOR','BIL. UNIT',
        'LOKASI URUSAN RASMI','KADAR','JARAK','KEKERAPAN','JAM','BILANGAN HARI','BILANGAN BULAN',
        'ANGGARAN JUMLAH SETAHUN','KATEGORI SUMBER PERUNTUKAN','KATEGORI PROGRAM','KATEGORI PESERTA',
    ];
    public const NUMERIC = [18,20,21,22,23,24,25,26];

    /** Output grain is an immutable calculation result, not a repeated total on every component. */
    public function rows(string $code,string $ptj,string $place,array $source,array $results,?DefinisiAnggaran $definition=null,?array $programme=null): array
    {
        $rows=[]; $parts=[];
        foreach (is_array($source['komponen']??null)?$source['komponen']:[] as $component) {
            $component=(array)$component;
            if(!isset($component['id'])||isset($parts[$component['id']])) throw new DomainException('Identiti komponen tidak sah.');
            $parts[$component['id']]=$component;
        }
        if ($parts!==[] && $results===[]) {
            foreach ($parts as $part) $rows[]=$this->row($code,$ptj,$place,array_replace($source,$part),[],null,null,$programme);
            return $rows;
        }
        if ($results===[]) return [$this->row($code,$ptj,$place,$source,[],null,null,$programme)];
        foreach ($results as $result) {
            $output=(array)($result['data_output']??[]);
            $part=$source;
            if ($parts!==[]) {
                $id=$output['komponen_id']??null;
                if ($id===null||!isset($parts[$id])) throw new DomainException('Hasil komponen tidak sepadan dengan sumber.');
                $part=array_replace($source,$parts[$id]);unset($parts[$id],$part['komponen']);
                $part['definition']=($definition instanceof DefinisiPakejBerkumpulan||($source['definition']??'')===DefinisiPakejBerkumpulan::GROUP_VERSION)
                    ?DefinisiPakej::VERSION:DefinisiUmum::VERSION;
            }
            if (!isset($result['amaun'])) throw new DomainException('Hasil kewangan tidak tersedia.');
            $rows[]=$this->row($code,$ptj,$place,$part,$output,(string)$result['amaun'],$definition,$programme);
        }
        if ($parts!==[]) throw new DomainException('Hasil komponen tidak lengkap.');
        return $rows;
    }

    public function uniform(string $ptj,string $place,array $result): array
    {
        return $this->row('27000',$ptj,$place,$result,[],(string)$result['amaun'],null,null);
    }

    private function row(string $code,string $ptj,string $place,array $s,array $output,?string $amount,?DefinisiAnggaran $definition,?array $programme): array
    {
        $version=$s['definition']??'';
        $project=[];
        if($definition && !isset($s['claim'])) {
            // Grouped source has already been split into its canonical component; use the
            // source directly, never call group projection for a single component.
            if(!($definition instanceof DefinisiPakejBerkumpulan||$definition instanceof DefinisiUmumBerkumpulan)) {
                $project=$definition->project((object)$s);
            }
        }
        $ref=$definition?$this->reference($definition,$s):[];
        $fields=array_replace($s,$project);
        // Reference rates/units are read only when a current authorised definition was supplied.
        // A sealed legacy result cannot be priced again from today's catalogue.
        $rate=$output['kadar_rujukan']??(($fields['kadar']??'')!==''?$fields['kadar']:($ref['kadar']??null));
        $unit=$fields['unit']??$ref['unit']??null;
        $category1=$fields['kategori1']??null; $category2=$fields['kategori2']??null; $category3=$fields['kategori3']??null;
        $quantity=$fields['bil_unit']??null;$days=$fields['bil_hari']??null;$months=$fields['bil_bulan']??null;
        $frequency=$fields['kekerapan']??null;
        $name=$fields['nama']??null;$grade=$fields['gred']??null;$participant=null;
        if($version===TuntutanPerjalananBerkumpulan::VERSION) {
            [$claim,$component]=array_pad(explode('|',$s['claim']??'',2),2,'');
            $category1=$claim===DefinisiPerjalanan::COMBINED
                ?($component===DefinisiPerjalanan::VEHICLE?'Elaun Perjalanan Kenderaan':'Tambang Pengangkutan Awam')
                :LabelTuntutanOs21000::display($claim);
            $category2=$component!==''?LabelTuntutanOs21000::display($component):null;
            $grade=$s['grade']??null;$participant=$s['group_label']??null;$name=null;
            $quantity=$component===DefinisiPerjalanan::VEHICLE?($s['headcount']??null):($s['eligible']??null);
            $unit='Orang';
            $kind=$definition instanceof DefinisiPerjalanan?(app(TuntutanPerjalananBerkumpulan::class)->choices($definition)[$s['claim']]['kind']??null):null;
            if(!$kind) $kind=match($claim){DefinisiPerjalanan::MEALS=>'meal',DefinisiPerjalanan::HOTEL=>'hotel',default=>null};
            if(in_array($kind,['meal','hotel'],true)) $days=app(TuntutanPerjalananBerkumpulan::class)->quantity((object)$s,$kind);
            if($definition instanceof DefinisiPerjalanan && $rate===null) {
                $travel=app(TuntutanPerjalananBerkumpulan::class)->rate((object)$s,$definition);
                if($travel&&!$travel['manual']) $rate=$travel['value'];
            }
        } elseif($code==='21000') {
            $category1=LabelTuntutanOs21000::savedField('kategori1',$category1);
            $category2=LabelTuntutanOs21000::savedField('kategori2',$category2);
            $category3=LabelTuntutanOs21000::savedField('kategori3',$category3);
        }
        if(isset($ref['label'])) {
            if(is_string($category3)&&str_starts_with($category3,'cadangan:'))$category3=$ref['label'];
            elseif(is_string($category2)&&str_starts_with($category2,'cadangan:'))$category2=$ref['label'];
        }
        if($version===DefinisiPerhubunganUtiliti::VERSION) {
            $months=$category1==='Pukal'?'12':(array_key_exists('bil_bulan',$s)?$s['bil_bulan']:'12');
        }
        if($version===DefinisiUtilitiSbk::VERSION) { $category1='Pukal';$months='12'; }
        if(str_starts_with($version,'os29000.mystep.')||$definition instanceof DefinisiMystep) $unit='Orang';
        if($version===DefinisiTaska::VERSION) $unit='Anak';
        if(str_starts_with($version,'os27000.pakaian-seragam.')) $unit='Pasang';
        if($version===DefinisiTouchNgo::VERSION) $category1='Touch n Go';
        if($version===DefinisiLebihMasa::VERSION) {
            // The approved monthly working-day factor takes precedence over obsolete separate inputs.
            $frequency=$output['bil_hari_sebulan']??$project['kekerapan']??$frequency;$days=null;
        }
        if($version===DefinisiSewaanUmum::VERSION && $category1==='Tidak Berkontrak') $months=null;
        $contract=in_array($version,[DefinisiBacaanMeter::VERSION,DefinisiSewaanFotostat::VERSION],true);
        $start=$fields['tarikh_mula']??null;$end=$fields['tarikh_tamat']??null;
        $overallStart=$contract?($fields['tarikh_mula_kontrak']??null):null;
        $overallEnd=$contract?($fields['tarikh_tamat_kontrak']??null):null;
        $duration=$this->duration($start,$end);$overallDuration=$contract?$this->duration($overallStart,$overallEnd):null;
        return [
            $code,$ptj,$place,$fields['tujuan']??$programme['nama']??null,$start,$end,$duration,
            $overallStart,$overallEnd,$overallDuration,$name,$fields['jawatan']??null,$grade,
            $category1,$category2,$category3,$unit,$project['payment_grade']??$ref['payment_grade']??null,$quantity,
            $fields['lokasi']??null,$rate,$fields['jarak']??null,$frequency,$fields['jam']??null,$days,$months,
            $amount,null,null,$participant,
        ];
    }

    private function reference(DefinisiAnggaran $definition,array $s): array
    {
        $fields=match(true) {
            get_class($definition)===DefinisiAnggaran::class || $definition instanceof DefinisiMakananMinuman => ['kategori1'],
            $definition instanceof DefinisiBahanMentah => ['kategori1','kategori2','kategori3'],
            $definition instanceof DefinisiAlatPejabat, $definition instanceof DefinisiPenyelenggaraan => ['kategori1','kategori2'],
            $definition instanceof DefinisiPakaianSeragam => ['kategori1','jawatan'],
            $definition instanceof DefinisiMystep, $definition instanceof DefinisiUtilitiSbk => ['kategori2'],
            $definition instanceof DefinisiBacaanMeter, $definition instanceof DefinisiPakej => ['kategori1'],
            default => [],
        };
        if($definition instanceof DefinisiTaska) return $definition->references()['TASKA']??[];
        if(method_exists($definition,'rowReference') && !isset($s['claim'])) {
            return $definition->rowReference($s)??[];
        }
        if($fields===[]) return [];
        $ref=$definition->references();
        foreach ($fields as $key) {
            $value=$s[$key]??'';
            if(!is_scalar($value)||!isset($ref[$value])||!is_array($ref[$value]))return [];
            $ref=$ref[$value];
        }
        return $ref;
    }

    private function duration(?string $start,?string $end): ?string
    {
        $parts=TempohKalendar::parts($start,$end);
        if (!$parts) return null;
        $labels=['years'=>'tahun','months'=>'bulan','days'=>'hari'];
        $result=[];
        foreach($labels as $key=>$label) if($parts[$key]!==0) $result[]=$parts[$key].' '.$label;
        return $result===[]?null:implode(', ',$result);
    }
}
