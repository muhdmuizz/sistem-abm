<?php

namespace Tests\Unit;

use App\Services\BacaPerbelanjaanSejarah;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

final class HistoricalWorkbookReaderTest extends TestCase
{
    public function test_reads_only_requested_year_and_preserves_physical_rows_and_optional_column(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'abm-sejarah-');
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('2024');
        $writer->addRow(Row::fromValues(BacaPerbelanjaanSejarah::HEADERS));
        $writer->addRow(Row::fromValues(['PPN','41620101','JPNT',10801,11000,'Gaji',12,200,100,100,20]));
        $writer->addNewSheetAndMakeItCurrent()->setName('2025');
        $writer->addRow(Row::fromValues([...BacaPerbelanjaanSejarah::HEADERS, ' Permohonan ']));
        $writer->addRow(Row::fromValues(['PPN','41620101','JPNT','010801','11000','Gaji',11,400,100,300,20,'IGNORE']));
        $writer->addRow(Row::fromValues(['PPN','41620101','JPNT','010801','11000','Gaji',12,500,100,400,100,'IGNORE']));
        $writer->close();
        try {
            $rows = [];
            $sheet = (new BacaPerbelanjaanSejarah())->baca($path, 2025, null, function ($number, $values) use (&$rows) {
                $rows[$number] = $values;
            });
            $this->assertSame('2025', $sheet);
            $this->assertCount(2, $rows);
            $this->assertCount(11, $rows[3]);
            $this->assertSame(400, $rows[3][9]);
            $this->assertSame('010801', $rows[3][3]);
            $this->expectException(ValidationException::class);
            (new BacaPerbelanjaanSejarah())->baca($path, 2025, '2024', fn () => null);
        } finally {
            unlink($path);
        }
    }

    public function test_archive_security_preflight_rejects_unsafe_member_names_and_entry_count(): void
    {
        $cases=[
            ['../synthetic-outside.txt','Fail melebihi had keselamatan atau mengandungi pautan luaran/makro.'],
            ['/synthetic-absolute.txt','Fail melebihi had keselamatan atau mengandungi pautan luaran/makro.'],
            ['xl\\synthetic.txt','Fail melebihi had keselamatan atau mengandungi pautan luaran/makro.'],
            ['xl/externalLinks/externalLink1.xml','Fail melebihi had keselamatan atau mengandungi pautan luaran/makro.'],
            ['xl/vbaProject.bin','Fail melebihi had keselamatan atau mengandungi pautan luaran/makro.'],
            [null,'Struktur buku kerja tidak disokong.'],
        ];
        foreach($cases as [$member,$expected]) {
            $path=tempnam(sys_get_temp_dir(),'abm-zip-probe-');
            try {
                $zip=new \\ZipArchive;
                $this->assertTrue($zip->open($path,\\ZipArchive::CREATE|\\ZipArchive::OVERWRITE));
                $zip->addFromString('xl/workbook.xml','<workbook/>');
                if($member!==null) {
                    $zip->addFromString($member,'synthetic inert fixture');
                } else {
                    // Exceed entry count with small inert members, no large payload.
                    for($i=0;$i<500;$i++)$zip->addFromString('xl/probe-'.$i.'.txt','x');
                }
                $zip->close();
                $consumeCount=0;
                try {
                    (new BacaPerbelanjaanSejarah)->baca($path,2025,null,function()use(&$consumeCount){$consumeCount++;});
                    $this->fail('Unsafe synthetic archive reached the reader.');
                } catch(ValidationException $e) {
                    $this->assertSame([$expected],$e->errors()['fail']);
                }
                $this->assertSame(0,$consumeCount);
            } finally { @unlink($path); }
        }
    }

    public function test_streams_representative_annual_workbook_under_existing_memory_limit(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'abm-sejarah-');
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('2025');
        $writer->addRow(Row::fromValues(BacaPerbelanjaanSejarah::HEADERS));
        for ($i = 0; $i < 20000; $i++) {
            $writer->addRow(Row::fromValues(['PPN','41620101','JPNT','010801','11000','Gaji', ($i % 12) + 1, 12345.67, 2345.67, 10000, 800]));
        }
        $writer->close();
        try {
            $count = 0;
            (new BacaPerbelanjaanSejarah())->baca($path, 2025, null, function () use (&$count) { $count++; });
            $this->assertSame(20000, $count);
        } finally {
            unlink($path);
        }
    }
}
