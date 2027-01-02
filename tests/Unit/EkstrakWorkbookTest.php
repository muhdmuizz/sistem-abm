<?php

namespace Tests\Unit;

use App\Models\AktivitiKewangan;
use App\Models\Bidaan;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Services\DefinisiPerhubunganUtiliti;
use App\Services\EkstrakWorkbook;
use App\Services\KiraElaunGaji;
use App\Services\KiraGajiAsas;
use App\Services\PerbelanjaanColumns;
use App\Services\RujukanJawatan;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

final class EkstrakWorkbookTest extends TestCase
{
    public function test_payroll_breakdown_reconciles_to_existing_calculation(): void
    {
        $gaji=new KiraGajiAsas(new RujukanJawatan);
        $detail=$gaji->perincian('AKAUNTAN','WA9',false,'4','5000');
        $this->assertSame('62025.00',$detail['jumlah']);
        $this->assertSame('15000.00',$detail['kecil_asal']);
        $this->assertSame('47025.00',$detail['kecil_baharu']);
        $this->assertSame(3,$detail['bulan_asal']);
        $vacant=$gaji->perincian('AKAUNTAN','WA14',true,'1','9999');
        $this->assertSame('20040.00',$vacant['jumlah']);
        $this->assertSame(3,$vacant['bulan_asal']);
        $this->assertNull($vacant['baharu']);
        $elaun=new KiraElaunGaji;
        $allowance=$elaun->perincianOs12000('N9','Kemaman',false,'BIPW','BIW',[['Lain','10.25']]);
        $this->assertSame('10803.00',$allowance['jumlah']);
        $this->assertSame('123.00',$allowance['other']['tahun']);
        $this->assertSame($elaun->os12000('N9','Kemaman',false,'BIPW','BIW',[['Lain','10.25']]),$allowance['jumlah']);
    }

    public function test_writer_preserves_canonical_columns_and_literal_text_and_scopes(): void
    {
        $bid=(new Bidaan)->forceFill(['id'=>1]);$bid->setRelation('kitaran',new Kitaran(['tahun'=>2028]));
        $bid->setRelation('ptj',new Ptj(['nama'=>'JPNT Ujian','kod_ptj'=>'41620101','kategori'=>'JPNT']));
        $bid->setRelation('aktivitiKewangan',new AktivitiKewangan(['nama'=>'PPN','singkatan'=>'PPN']));
        $columns=new PerbelanjaanColumns;
        $source=(array)(new DefinisiPerhubunganUtiliti)->source(['kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>'100']);
        $row=$columns->rows('23000','=SUM(1,2)','Sektor Ujian',$source,[['amaun'=>'1200','data_output'=>[]]],new DefinisiPerhubunganUtiliti)[0];
        $this->assertCount(30,$row);$this->assertSame('1200',$row[26]);$this->assertSame('12',$row[25]);
        foreach([7,8,9] as $i)$this->assertNull($row[$i]);
        $data=['activity'=>'PPN','ptj'=>'JPNT','kod_ptj'=>'41620101','version'=>'Draf 1','selectedPayroll'=>[11000],
            'payroll'=>['summary'=>[['place'=>'Pejabat JPNT','counts'=>[1,1,0],'amounts'=>['os11000'=>'62025.00']]]],'programmes'=>[['id'=>5,'nama'=>'Program Ujian','jenis'=>'Kokurikulum','kategori'=>'Mesyuarat','refs'=>[8],'mula'=>'2028-01-01','tamat'=>'2028-01-02','jemputan'=>'2','peserta'=>'3']],
            'rows'=>[1=>[['cells'=>$row,'ref_id'=>8,'variant'=>'Utiliti','source_id'=>3,'program_id'=>5,'note'=>'Nota automatik yang tidak diperlukan']]],'notes'=>['Nota automatik']];
        $path=tempnam(storage_path('app/private'),'xlsx-test-');
        try{
            $counts=(new EkstrakWorkbook)->write($path,[['bid'=>$bid,'data'=>$data,'refs'=>[8],'wholeBid'=>true]]);
            $this->assertSame([EkstrakWorkbook::SUMMARY,EkstrakWorkbook::PAYROLL,EkstrakWorkbook::PROGRAMMES,EkstrakWorkbook::EXPENSES],array_keys($counts));
            $reader=new Reader;$reader->open($path);$sheets=[];
            foreach($reader->getSheetIterator() as $sheet){$rows=[];foreach($sheet->getRowIterator() as $record)$rows[]=$record->toArray();$sheets[$sheet->getName()]=$rows;}
            $reader->close();
            $this->assertEquals(62025,$sheets[EkstrakWorkbook::SUMMARY][1][10]);
            $this->assertSame(PerbelanjaanColumns::HEADERS,$sheets[EkstrakWorkbook::EXPENSES][0]);
            $this->assertSame('=SUM(1,2)',$sheets[EkstrakWorkbook::EXPENSES][1][1]);
            $this->assertEquals(1200,$sheets[EkstrakWorkbook::EXPENSES][1][26]);
            $this->assertSame('PPN',$sheets[EkstrakWorkbook::EXPENSES][1][27]);
            $this->assertSame('Kokurikulum',$sheets[EkstrakWorkbook::EXPENSES][1][28]);
            foreach($sheets as $rows)$this->assertNotContains('Catatan',$rows[0]);
            $zip=new \ZipArchive;
            $this->assertTrue($zip->open($path));
            try {
                // OpenSpout always emits an empty commentList and VML shape template per sheet.
                // Check for actual cell notes, not for the optional container parts.
                for($i=0;$i<$zip->numFiles;$i++) {
                    $name=$zip->getNameIndex($i);
                    if(preg_match('~^xl/comments[0-9]+\.xml$~',$name)) {
                        $xml=new \DOMDocument;
                        $this->assertTrue($xml->loadXML($zip->getFromIndex($i)));
                        $this->assertCount(0,(new \DOMXPath($xml))->query('//*[local-name()="comment"]'),$name);
                    } elseif(preg_match('~^xl/drawings/vmlDrawing[0-9]+\.vml$~',$name)) {
                        $this->assertStringNotContainsString('ObjectType="Note"',$zip->getFromIndex($i));
                    }
                    if(str_ends_with($name,'.xml'))$this->assertStringNotContainsString('Nota automatik',$zip->getFromIndex($i));
                }
            } finally {$zip->close();}
            $this->assertEquals(1200,$sheets[EkstrakWorkbook::PROGRAMMES][1][20]);
            $this->assertSame('2028-01-02',$sheets[EkstrakWorkbook::PROGRAMMES][1][17]);
            $counts=(new EkstrakWorkbook)->write($path,[['bid'=>$bid,'data'=>$data,'refs'=>[8],'wholeBid'=>true]],false,false,true);
            $this->assertSame([EkstrakWorkbook::PROGRAMMES=>1],$counts);
        } finally { @unlink($path); }
    }

    public function test_all_four_ooxml_sheets_keep_formula_like_payloads_inert(): void
    {
        $bid=(new Bidaan)->forceFill(['id'=>1]);
        $bid->setRelation('kitaran',new Kitaran(['tahun'=>2028]));
        $payloads=['=SUM(1,2)','+1+2','-1+2','@SUM(1,2)',"\t=1+2",
            '=HYPERLINK("https://example.invalid","Synthetic")'];
        $bundles=[];
        foreach($payloads as $payload) {
            $cells=array_fill(0,30,null);
            $cells[1]=$payload;
            $cells[26]='1200';
            $bundles[]=['bid'=>$bid,'refs'=>[8],'wholeBid'=>true,'data'=>[
                'activity'=>$payload,'ptj'=>$payload,'kod_ptj'=>'41620101','version'=>$payload,
                'selectedPayroll'=>[11000],
                'payroll'=>[
                    'summary'=>[['place'=>$payload,'counts'=>[1,1,0],'amounts'=>['os11000'=>'1200.00']]],
                    'detail'=>[['place'=>$payload,'jawatan'=>$payload,'nama'=>$payload,'gred'=>'WA9',
                        'status'=>'Diisi','tpg'=>'1','gaji'=>[],'amounts'=>['os11000'=>'1200.00']]],
                ],
                'programmes'=>[['id'=>5,'name'=>$payload,'nama'=>$payload,'place'=>$payload,
                    'jenis'=>'Kokurikulum','refs'=>[8]]],
                'rows'=>[1=>[['cells'=>$cells,'ref_id'=>8,'program_id'=>5]]],
            ]];
        }
        $path=tempnam(storage_path('app/private'),'xlsx-formula-drill-');
        try {
            $counts=(new EkstrakWorkbook)->write($path,$bundles);
            $this->assertSame(array_fill_keys([EkstrakWorkbook::SUMMARY,EkstrakWorkbook::PAYROLL,
                EkstrakWorkbook::PROGRAMMES,EkstrakWorkbook::EXPENSES],count($payloads)),$counts);
            $reader=new Reader;
            $reader->open($path);
            try {
                $columns=[EkstrakWorkbook::SUMMARY=>6,EkstrakWorkbook::PAYROLL=>8,
                    EkstrakWorkbook::PROGRAMMES=>8,EkstrakWorkbook::EXPENSES=>1];
                foreach($reader->getSheetIterator() as $sheet) {
                    $rows=[];
                    foreach($sheet->getRowIterator() as $row)$rows[]=$row->toArray();
                    $this->assertCount(count($payloads)+1,$rows);
                    foreach($payloads as $index=>$payload) {
                        $this->assertSame($payload,$rows[$index+1][$columns[$sheet->getName()]]);
                    }
                }
            } finally { $reader->close(); }
            // Inspect the actual OOXML, not just reader-converted values. No formula
            // nodes, hyperlinks, external links or external relationship targets.
            $zip=new \\ZipArchive;
            $this->assertTrue($zip->open($path));
            try {
                $worksheets=0;
                for($i=0;$i<$zip->numFiles;$i++) {
                    $part=$zip->getNameIndex($i);
                    $this->assertFalse(str_starts_with($part,'xl/externalLinks/'));
                    if(preg_match('~^xl/worksheets/sheet[0-9]+\\.xml$~',$part)) {
                        $worksheets++;
                        $xml=new \\DOMDocument;
                        $this->assertTrue($xml->loadXML($zip->getFromIndex($i),LIBXML_NONET));
                        $xp=new \\DOMXPath($xml);
                        $this->assertCount(0,$xp->query('//*[local-name()="f" or local-name()="hyperlink"]'),$part);
                        $this->assertGreaterThanOrEqual(count($payloads),$xp->query('//*[local-name()="c"][@t="inlineStr" or @t="s"]')->length);
                    }
                    if(str_ends_with($part,'.rels')) {
                        $xml=new \\DOMDocument;
                        $this->assertTrue($xml->loadXML($zip->getFromIndex($i),LIBXML_NONET));
                        $this->assertCount(0,(new \\DOMXPath($xml))->query('//*[@TargetMode="External"]'),$part);
                    }
                }
                $this->assertSame(4,$worksheets);
            } finally { $zip->close(); }
        } finally { @unlink($path); }
    }

    public function test_grouped_component_ids_reconcile_without_repeating_totals(): void
    {
        $columns=new PerbelanjaanColumns;
        $s=['definition'=>'os29000.pakej.v2','tujuan'=>'Ujian','tarikh_mula'=>'2028-01-01','tarikh_tamat'=>'2028-01-02',
            'komponen'=>[['id'=>'a','kategori1'=>'Makan Minum','bil_unit'=>'3','kadar'=>'20','bil_hari'=>'2'],
                ['id'=>'b','kategori1'=>'Penginapan','bil_unit'=>'2','kadar'=>'50','bil_hari'=>'1']]];
        $rows=$columns->rows('29000','JPNT','Ujian',$s,[['amaun'=>'120','data_output'=>['komponen_id'=>'a']],['amaun'=>'100','data_output'=>['komponen_id'=>'b']]]);
        $this->assertCount(2,$rows);
        $this->assertSame('120',$rows[0][26]);$this->assertSame('100',$rows[1][26]);
        $this->assertSame('Makan Minum',$rows[0][13]);$this->assertSame('Penginapan',$rows[1][13]);
        $this->expectException(\DomainException::class);
        $columns->rows('29000','JPNT','Ujian',$s,[['amaun'=>'120','data_output'=>['komponen_id'=>'a']]]);
    }
}
