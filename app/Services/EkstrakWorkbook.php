<?php

namespace App\Services;

use App\Models\Bidaan;
use Brick\Math\BigDecimal;
use DomainException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Comment\Comment;
use OpenSpout\Common\Entity\Comment\TextRun;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/** Streaming workbook with the four owner-approved worksheets; no user data becomes a formula. */
final class EkstrakWorkbook
{
    public const SUMMARY='Rumusan Gaji & Emolumen';
    public const PAYROLL='Gaji & Emolumen Terperinci';
    public const PROGRAMMES='Senarai Program & Aktiviti';
    public const EXPENSES='Senarai Butiran Anggaran';
    private const CONTEXT=['Kitaran ABM','Aktiviti Kewangan','Kod PTJ','PTJ','Bidaan','Versi/Sumber'];
    private const LIMIT=50000;
    private array $sheets=[]; private array $counts=[];
    private Writer $writer;

    public function write(string $path,iterable $bundles,bool $payroll=true,bool $expenses=true): array
    {
        $this->counts=[];$this->sheets=[];
        $this->writer=new Writer(new Options(SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY:false,tempFolder:storage_path('app/private')));
        $this->writer->openToFile($path);
        try {
            if($payroll) {
                $this->sheet(self::SUMMARY,[...self::CONTEXT,'Tempat Bertugas','Bil. Perjawatan','Bil. Pengisian','Bil. Kekosongan',
                    'OS11000 (RM)','OS12000 (RM)','OS13000 (RM)','Jumlah (RM)','Catatan']);
                $this->sheet(self::PAYROLL,[...self::CONTEXT,'Tempat Bertugas','Jawatan','Nama','Gred','Status','TPG',
                    'Gaji Asal (RM)','Bil. Bulan (Gaji Asal)','Jumlah Kecil Gaji Asal (RM)','KGT (RM)','Gaji Baharu (RM)',
                    'Bil. Bulan (Gaji Baharu)','Jumlah Kecil Gaji Baharu (RM)','Jumlah OS11000 (RM)',
                    'ITJU/Bulan','ITJU/Tahun','ITK/ITKA/Bulan','ITK/ITKA/Tahun','ITP/BIPW','ITP/BIPW/Bulan','ITP/BIPW/Tahun',
                    'BISH/BIW','BISH/BIW/Bulan','BISH/BIW/Tahun','Elaun Lain/Bulan','Elaun Lain/Tahun','Jumlah OS12000 (RM)',
                    'OS13000/Bulan','OS13000/Tahun','Jumlah Setahun (RM)','Catatan']);
            }
            if($expenses) {
                $this->sheet(self::PROGRAMMES,[...self::CONTEXT,'ID Program','Tempat Bertugas','Nama Program/ Aktiviti',
                    'Teras Strategik','Strategi','Prakarsa','Jenis','Kategori','Peringkat','Kaedah',
                    'Tarikh Mula','Tarikh Tamat','Bil. Jemputan/ Urus Setia','Bil. Peserta','Jumlah Anggaran Sah (RM)','Catatan']);
                $this->sheet(self::EXPENSES,PerbelanjaanColumns::HEADERS);
            }
            foreach($bundles as $bundle) {
                $this->writeBundle($bundle['bid'],$bundle['data'],$bundle['refs'],$bundle['wholeBid']);
            }
        } finally {
            $this->writer->close();
        }
        return $this->counts;
    }

    private function sheet(string $name,array $headers): void
    {
        $sheet=$this->sheets===[]?$this->writer->getCurrentSheet():$this->writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name)->setSheetView(new SheetView(freezeRow:1,showGridLines:false));
        $sheet->setColumnWidthForRange(18,1,count($headers));
        if($name===self::EXPENSES) {
            $sheet->setColumnWidth(32,2,3,4,11,12,14,15,16,20);
        } else {
            $sheet->setColumnWidth(30,2,4,6,7);
        }
        $this->sheets[$name]=$sheet;$this->counts[$name]=0;
        $style=new Style(fontBold:true,fontSize:11,fontColor:'283647',backgroundColor:'E4EDF6',shouldWrapText:true);
        $cells=[];
        foreach($headers as $i=>$header) {
            $note=$name===self::EXPENSES&&$i===0?'Maklumat konteks Kitaran, Aktiviti Kewangan, versi dan identiti sumber pada catatan sel OS. Amaun kosong bukan sifar. Medan snapshot lama yang tiada tidak direka.':null;
            $cells[]=Cell::fromValue($header,$style,$note?$this->comment($note):null,detectFormulas:false);
        }
        $this->writer->addRow(new Row($cells,height:38));
    }

    private function writeBundle(Bidaan $bid,array $data,array $refs,bool $wholeBid): void
    {
        $context=[$bid->kitaran->tahun,$data['activity'],$data['kod_ptj'],$data['ptj'],(string)$bid->id,$data['version']];
        $selected=array_map('strval',$data['selectedPayroll']??[]);
        $pay=$data['payroll']??[];
        if(isset($this->sheets[self::SUMMARY])&&$selected!==[]) {
            $note=implode(' ',array_filter([$pay['note']??null,(empty($data['notes'])?null:'Semak '.count($data['notes']).' catatan hasil/sumber dalam skop ini.')]));
            foreach($pay['summary']??[] as $row) {
                $amounts=$this->selectedAmounts($row['amounts']??[],$selected);
                if(($row['aggregate']??false)&&array_filter($amounts,fn($x)=>$x!==null)===[])continue;
                $this->append(self::SUMMARY,[...$context,$row['place'],...$row['counts'],...$amounts,$this->sumSelected($amounts,$selected),$note?:null],range(7,13));
            }
            foreach($pay['detail']??[] as $row) {
                $gaji=in_array('11000',$selected,true)?($row['gaji']??[]):[];
                $elaun=in_array('12000',$selected,true)?($row['elaun']??[]):[];
                $amounts=$this->selectedAmounts($row['amounts']??[],$selected);
                $pair=fn($key)=>[$elaun[$key]['bulan']??null,$elaun[$key]['tahun']??null];
                $this->append(self::PAYROLL,[...$context,$row['place'],$row['jawatan'],$row['nama'],$row['gred'],$row['status'],
                    in_array('11000',$selected,true)?$row['tpg']:null,
                    $gaji['asal']??null,$gaji['bulan_asal']??null,$gaji['kecil_asal']??null,$gaji['kgt']??null,
                    $gaji['baharu']??null,$gaji['bulan_baharu']??null,$gaji['kecil_baharu']??null,$amounts[0],
                    ...$pair('executive'),...$pair('service'),in_array('12000',$selected,true)?$row['housing']:null,...$pair('housing'),
                    in_array('12000',$selected,true)?$row['living']:null,...$pair('living'),...$pair('other'),$amounts[1],
                    in_array('13000',$selected,true)?$row['sumbangan_bulan']:null,$amounts[2],
                    $this->sumSelected($amounts,$selected),$note?:null],
                    [12,13,14,15,16,17,18,19,20,21,22,23,25,26,28,29,30,31,32,33,34,35]);
            }
        }

        if(!isset($this->sheets[self::EXPENSES]))return;
        $programmeTotals=[];$programmeRefs=[];$programmePartial=[];
        foreach($data['rows'] as $estimate=>$rows) {
            foreach($rows as $row) {
                if(!in_array((int)$row['ref_id'],$refs,true)) continue;
                $programId=$row['program_id'];
                if($programId!==null) {
                    $programmeRefs[$programId][(int)$row['ref_id']]=true;
                    if($row['cells'][26]===null)$programmePartial[$programId]=true;
                    else $programmeTotals[$programId]=($programmeTotals[$programId]??BigDecimal::zero())->plus($row['cells'][26]);
                }
                $comment='Kitaran '.$context[0].' | '.$context[1].' | PTJ '.$context[2].' | Bidaan #'.$context[4].' | '.$context[5]
                    .' | Anggaran #'.$estimate.' | '.$row['variant'].' | Butiran '.($row['source_id']??'JIK');
                if($programId!==null)$comment.=' | Program #'.$programId;
                if(!empty($row['note']))$comment.=' | '.$row['note'];
                $this->append(self::EXPENSES,$row['cells'],PerbelanjaanColumns::NUMERIC,$comment);
            }
        }
        foreach($data['programmes']??[] as $p) {
            $linked=array_unique(array_merge(array_map('intval',$p['refs']??[]),array_keys($programmeRefs[$p['id']]??[])));
            if(!$wholeBid&&array_intersect($linked,$refs)===[])continue;
            if($linked!==[]&&array_intersect($linked,$refs)===[])continue;
            $total=$programmeTotals[$p['id']]??null;
            $note=trim(($p['note']??'').' '.(isset($programmePartial[$p['id']])?'Sebahagian butiran belum lengkap.':''));
            $this->append(self::PROGRAMMES,[...$context,(string)$p['id'],$p['place']??null,$p['nama']??null,
                $p['teras']??null,$p['strategi']??null,$p['prakarsa']??null,$p['jenis']??null,$p['kategori']??null,$p['peringkat']??null,$p['kaedah']??null,
                $p['mula']??null,$p['tamat']??null,$p['jemputan']??null,$p['peserta']??null,$total===null?null:(string)$total,$note?:null],[18,19,20]);
        }
    }

    private function selectedAmounts(array $values,array $selected): array
    {
        return array_map(fn($code)=>in_array($code,$selected,true)?($values['os'.$code]??null):null,EkstrakGaji::CODES);
    }

    private function sumSelected(array $amounts,array $selected): ?string
    {
        $total=BigDecimal::zero();$any=false;
        foreach(EkstrakGaji::CODES as $index=>$code) {
            if(!in_array($code,$selected,true))continue;
            if($amounts[$index]===null)return null;
            $total=$total->plus($amounts[$index]);$any=true;
        }
        return $any?(string)$total:null;
    }

    private function append(string $name,array $fields,array $numeric,?string $note=null): void
    {
        if(++$this->counts[$name]>self::LIMIT)throw new DomainException('Had 50,000 baris setiap helaian. Pilih Bidaan atau OS yang lebih kecil.');
        $this->writer->setCurrentSheet($this->sheets[$name]);$cells=[];
        foreach(array_values($fields) as $index=>$value) {
            if(!is_scalar($value)&&$value!==null)throw new DomainException('Medan eksport tidak sah.');
            if(in_array($index,$numeric,true)&&$value!==null&&$value!=='') $value=$this->decimal((string)$value);
            elseif($value!==null)$value=(string)$value;
            $style=in_array($index,$numeric,true)&&is_float($value)?new Style(format:'#,##0.00############'):null;
            $cells[]=Cell::fromValue($value,$style,$index===0&&$note!==null?$this->comment($note):null,detectFormulas:false);
        }
        $this->writer->addRow(new Row($cells));
    }

    /** Excel numeric cells carry at most 15 significant decimal digits. Never silently truncate. */
    private function decimal(string $value): float|string
    {
        $decimal=BigDecimal::of($value);
        $digits=ltrim(str_replace(['.','-'],'',(string)$decimal),'0');
        if(strlen(rtrim($digits,'0'))<=15) {
            $number=(float)(string)$decimal;
            if(is_finite($number)&&BigDecimal::of((string)$number)->isEqualTo($decimal))return $number;
        }
        return (string)$decimal;
    }

    private function comment(string $note): Comment
    {
        return new Comment(height:'90pt',width:'320pt',textRuns:[new TextRun(mb_substr($note,0,2000))]);
    }
}
