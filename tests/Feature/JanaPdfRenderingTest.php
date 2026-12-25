<?php

namespace Tests\Feature;

use App\Models\AktivitiKewangan;
use App\Models\Bidaan;
use App\Models\ButiranAnggaran;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\TempatBertugas;
use App\Services\DefinisiAnggaran;
use App\Services\DefinisiMystep;
use App\Services\DefinisiLebihMasa;
use App\Services\PenjanaPdf;
use App\Services\RumusanMystep;
use App\Services\RumusanLebihMasa;
use App\Services\RumusanPerbelanjaan;
use App\Services\RumusanSewaan;
use Tests\TestCase;

final class JanaPdfRenderingTest extends TestCase
{
    private function row(array $source): ButiranAnggaran
    {
        $row=(new ButiranAnggaran)->forceFill(['tempat_bertugas_id'=>11,'data_sumber'=>(object)$source]);
        $row->setRelation('tempatBertugas',(new TempatBertugas)->forceFill(['nama'=>'Sektor Sintetik']));
        return $row;
    }

    public function test_snapshot_grouping_reuses_every_available_summary_family_without_repricing(): void
    {
        $service=app(RumusanPerbelanjaan::class);
        $classes=['DefinisiPerhubunganUtiliti','DefinisiUtilitiSbk','DefinisiAnggaran','DefinisiMakananMinuman',
            'DefinisiBahanMentah','DefinisiAlatPejabat','DefinisiPenyelenggaraan','DefinisiTouchNgo','DefinisiFaedah',
            'DefinisiPerubatan','DefinisiTaska','DefinisiPerjalanan','DefinisiPertukaran','DefinisiPengangkutan',
            'DefinisiUmumBerkumpulan','DefinisiPakejBerkumpulan'];
        foreach($classes as $name) {
            // Official snapshot amounts require no constructor rate lookup.
            $def=(new \ReflectionClass('App\\Services\\'.$name))->newInstanceWithoutConstructor();
            $this->assertInstanceOf(DefinisiAnggaran::class,$def);
            $this->assertNotNull($service->specification($def));
            $row=$this->row(['kategori1'=>'Elaun Makan','kategori2'=>'Sintetik','kategori3'=>'Elaun Makan']);
            $result=$service->aggregate($def,[$row],fn()=>[['amaun'=>'123.45','data_output'=>[]]]);
            $this->assertSame('123.45',(string)$result['total'],$name);
            $this->assertCount(1,$result['rows'],$name);
        }
        foreach(['DefinisiSewaanUmum','DefinisiBacaanMeter','DefinisiSewaanFotostat'] as $name) {
            $def=(new \ReflectionClass('App\\Services\\'.$name))->newInstanceWithoutConstructor();
            $service=app(RumusanSewaan::class);
            $this->assertTrue($service->supports($def));
            $s=$service->aggregate($def,[$this->row(['kategori1'=>'Berwarna','kategori2'=>'Sintetik'])],fn()=>[['amaun'=>'246.80']]);
            $this->assertSame('246.80',(string)$s['total']);
        }
        $my=app(RumusanMystep::class)->aggregate(new DefinisiMystep(2028),[$this->row(
            ['kategori1'=>'MySTEP','kategori2'=>'SPM','bil_unit'=>'2','bil_bulan'=>'3'])],fn()=>[['amaun'=>'100.00']]);
        $this->assertSame('6',$my['person_months']);$this->assertSame('100.00',$my['total']);
        $def=(new \ReflectionClass(DefinisiLebihMasa::class))->newInstanceWithoutConstructor();
        $overtime=app(RumusanLebihMasa::class)->aggregate($def,[$this->row(['nama'=>'Nama Sintetik','jam'=>'2','bil_bulan'=>'3'])],
            fn()=>[['amaun'=>'345.67','data_output'=>['bil_hari_sebulan'=>'4']]]);
        $this->assertSame('24',$overtime['hours']);$this->assertSame('345.67',$overtime['total']);
    }

    public function test_a4_multi_section_and_large_grouped_pdf_uses_actual_layout_and_preserves_values(): void
    {
        $bid=new Bidaan;
        $bid->setRelation('ptj',(new Ptj)->forceFill(['nama'=>'JPNT Sintetik']));
        $bid->setRelation('aktivitiKewangan',(new AktivitiKewangan)->forceFill(['nama'=>'PPN Sintetik']));
        $cycle=(new Kitaran)->forceFill(['tahun'=>2028]);
        $sections=[
            ['title'=>'Gaji & Emolumen','kind'=>'payroll','codes'=>['11000','12000','13000'],'summary'=>[
                ['place'=>'Sektor Sintetik','counts'=>[2,1,1],'amounts'=>['os11000'=>'1000.00','os12000'=>'200.00','os13000'=>'50.00']]]],
            ['title'=>'OS14000 · Bayaran Lebih Masa','kind'=>'overtime','summary'=>['officers'=>1,'hours'=>'24','total'=>'345.67','incomplete'=>0]],
            ['title'=>'OS29000 · MySTEP','kind'=>'mystep','summary'=>['rows'=>[['category'=>'MySTEP','qualification'=>'SPM','person_months'=>'6','amount'=>'100.00']],
                'total'=>'100.00','person_months'=>'6','incomplete'=>0]],
            ['title'=>'OS27000 · Pakaian Seragam','kind'=>'uniform','summary'=>['rows'=>[['jawatan'=>'PEMBANTU OPERASI','kategori1'=>'Kasut','bil_unit'=>1,'kekerapan'=>2,'kadar'=>'50.00','amaun'=>'100.00']], 'total'=>'100.00']],
        ];
        $rows=[];for($i=1;$i<=220;$i++)$rows[]=['first'=>'Kod Sintetik '.$i.' · Tuntutan Perbelanjaan Pertukaran / Penempatan Baharu / Penempatan Semula','second'=>'Skop Ujian','count'=>1,'amount'=>'100.00'];
        $sections[]=['title'=>'OS22000 · Rumusan Berbilang Halaman','kind'=>'grouped','summary'=>['first_label'=>'Kategori Tuntutan','second_label'=>'Skop','count_label'=>'Bil. Komponen','rows'=>$rows,'total'=>'22000.00','complete'=>220,'incomplete'=>0]];
        $html=view('abm.pdf.rumusan',compact('bid','cycle','sections')+['perspective'=>'muktamad','place'=>null])->render();
        foreach(['1,250.00','345.67','Orang-Bulan','Bil. Pasang','Bil. Komponen','22,000.00','Kod Sintetik 220'] as $text)$this->assertStringContainsString($text,$html);
        $this->assertStringNotContainsString('Nama Sintetik',$html);
        $pdf=app(PenjanaPdf::class)->render($html);
        $this->assertStringStartsWith('%PDF-',$pdf);
        $this->assertGreaterThan(1,preg_match_all('~/Type\s*/Page\b~',$pdf));
        if(getenv('ABM_UI_CAPTURE')==='1'){
            $dir=storage_path('app/ui-qa');if(!is_dir($dir))mkdir($dir,0775,true);
            file_put_contents($dir.'/jana-multiple-os.pdf',$pdf);
        }
    }

    /** Check the rendered Dompdf frames, not merely the stylesheet or HTML text. */
    private function verifyNumericLayout(string $html, string $artifact): void
    {
        $options=new \Dompdf\Options;
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols(['data://']);
        $renderer=new \Dompdf\Dompdf($options);
        $renderer->setPaper('A4','landscape');
        $count=0;
        $renderer->setCallbacks([['event'=>'end_frame','f'=>function($frame,$canvas)use(&$count){
            $node=$frame->get_node();
            if(!$node instanceof \DOMElement||$node->nodeName!=='td'||!in_array('numeric',explode(' ',$node->getAttribute('class')),true))return;
            $count++;
            $lines=array_values(array_filter($frame->get_line_boxes(),fn($line)=>$line->w>0.01));
            $this->assertCount(1,$lines,'Numeric value wrapped: '.$node->textContent);
            $box=$frame->get_content_box();
            $this->assertLessThanOrEqual($box['w']+0.2,$lines[0]->w,'Numeric value exceeds cell: '.$node->textContent);
            $this->assertGreaterThanOrEqual(30.0,$box['x'],'Cell off left page edge');
            $this->assertLessThanOrEqual($canvas->get_width()-30.0,$box['x']+$box['w'],'Cell off right page edge');
            $frames=$lines[0]->get_frames();
            $right=0;
            foreach($frames as $textFrame){
                $right=max($right,$textFrame->get_position()['x']+$textFrame->get_margin_width());
            }
            $this->assertEqualsWithDelta($box['x']+$box['w'],$right,0.5,'Numeric value not right aligned: '.$node->textContent);
        }]]);
        $renderer->loadHtml($html,'UTF-8');
        $renderer->render();
        $this->assertGreaterThan(10,$count);
        $pdf=app(PenjanaPdf::class)->render($html);
        $this->assertStringStartsWith('%PDF-',$pdf);
        if(getenv('ABM_UI_CAPTURE')==='1'){
            $dir=storage_path('app/ui-qa');if(!is_dir($dir))mkdir($dir,0775,true);
            file_put_contents($dir.'/'.$artifact,$pdf);
        }
    }

    public function test_rendered_analysis_large_amounts_and_signed_differences_never_wrap_or_cross_columns(): void
    {
        $cycle=(new Kitaran)->forceFill(['tahun'=>2028]);
        $years=[2024,2025,2026];
        $num=fn(string $n)=>\Brick\Math\BigDecimal::of($n);
        $data=['history'=>[2024=>$num('1234567890.12'),2025=>$num('2345678901.23'),2026=>$num('3456789012.34')],
            'selected'=>$num('2987654321.98'),'difference'=>$num('809261007.31'),'percent'=>$num('37.2'),'partial'=>true];
        $detail=$data+['label'=>'010801 - Tuntutan Perbelanjaan Pertukaran / Penempatan Baharu / Penempatan Semula'];
        $detail['difference']=$num('-3456789012.34');$detail['percent']=$num('-100.0');
        $row=$data+['code'=>'22000','detailRows'=>[$detail]];
        $total=$data;
        $total['history']=[2024=>$num('9876543210.98'),2025=>$num('8765432109.87'),2026=>$num('7654321098.76')];
        $total['selected']=$num('9999999999.99');$total['difference']=$num('-9876543210.98');$total['percent']=$num('1234567.8');
        $report=['current'=>$total['selected'],'final'=>null,'rows'=>[$row],'total'=>$total,'incomplete'=>true,'unavailable'=>[]];
        $html=view('abm.pdf.analisis',compact('cycle','years','report')+[
            'phase'=>null,'filters'=>[],'activities'=>collect(),'ptjs'=>collect(),'compare'=>2026,'perspective'=>'semasa','expanded'=>['22000'],
        ])->render();
        $this->assertStringContainsString('<strong>Aktiviti Kewangan:</strong> Semua Aktiviti Kewangan',$html);
        $this->assertStringContainsString('<strong>PTJ:</strong> Semua PTJ',$html);
        $this->verifyNumericLayout($html,'jana-analisis-wide-amounts.pdf');
    }

    public function test_full_analysis_summary_keeps_total_and_legend_with_the_last_object_on_two_pages(): void
    {
        $cycle=(new Kitaran)->forceFill(['tahun'=>2028]);
        $years=[2024,2025,2026];
        $num=fn(string $n)=>\Brick\Math\BigDecimal::of($n);
        $data=['history'=>[2024=>$num('1234567890.12'),2025=>$num('2345678901.23'),2026=>$num('3456789012.34')],
            'selected'=>$num('123450.00'),'difference'=>$num('-3456665562.34'),'percent'=>$num('-100.0'),'partial'=>true];
        $codes=['11000','12000','13000','14000','15000','21000','22000','23000','24000','25000','26000','27000','28000','29000','42000'];
        $rows=array_map(fn($code)=>$data+['code'=>$code,'detailRows'=>[]],$codes);
        $report=['current'=>$data['selected'],'final'=>null,'rows'=>$rows,'total'=>$data,'incomplete'=>true,'unavailable'=>[]];
        $html=view('abm.pdf.analisis',compact('cycle','years','report')+[
            'phase'=>null,'filters'=>[],'activities'=>collect(),'ptjs'=>collect(),'compare'=>2026,'perspective'=>'semasa','expanded'=>[],
        ])->render();
        $this->verifyNumericLayout($html,'jana-analisis-full-summary.pdf');
        $pdf=app(PenjanaPdf::class)->render($html);
        $this->assertSame(2,preg_match_all('~/Type\s*/Page\b~',$pdf));
    }
    public function test_rendered_rumusan_all_numeric_families_fit_large_amounts(): void
    {
        $bid=new Bidaan;
        $bid->setRelation('ptj',(new Ptj)->forceFill(['nama'=>'JPNT Sintetik']));
        $bid->setRelation('aktivitiKewangan',(new AktivitiKewangan)->forceFill(['nama'=>'PPN Sintetik']));
        $cycle=(new Kitaran)->forceFill(['tahun'=>2028]);
        $large='9876543210.98';$negative='-9876543210.98';
        $sections=[
            ['title'=>'Gaji & Emolumen','kind'=>'payroll','codes'=>['11000','12000','13000'],'summary'=>[
                ['place'=>'Tempat Bertugas dengan Nama Panjang Sintetik','counts'=>[123456,100000,23456],'amounts'=>['os11000'=>$large,'os12000'=>$large,'os13000'=>$large]]]],
            ['title'=>'OS14000','kind'=>'overtime','summary'=>['officers'=>12345,'hours'=>'987654','total'=>$large,'incomplete'=>0]],
            ['title'=>'OS29000 MySTEP','kind'=>'mystep','summary'=>['rows'=>[['category'=>'MySTEP','qualification'=>'SPM','person_months'=>'123456','amount'=>$large]],'total'=>$large,'person_months'=>'123456','incomplete'=>0]],
            ['title'=>'OS27000 Pakaian Seragam','kind'=>'uniform','summary'=>['rows'=>[['jawatan'=>'PEMBANTU OPERASI','kategori1'=>'Kasut','bil_unit'=>12345,'kekerapan'=>2,'kadar'=>'500.00','amaun'=>$large]],'total'=>$large]],
            ['title'=>'OS22000 Rumusan','kind'=>'grouped','summary'=>['first_label'=>'Kategori Tuntutan','second_label'=>'Skop','count_label'=>'Bil. Komponen',
                'rows'=>[['first'=>'Tuntutan Perbelanjaan Pertukaran / Penempatan Baharu / Penempatan Semula','second'=>'Skop Sintetik Panjang','count'=>12345,'amount'=>$negative]],
                'total'=>$negative,'complete'=>12345,'incomplete'=>0]],
        ];
        $html=view('abm.pdf.rumusan',compact('bid','cycle','sections')+['perspective'=>'semasa','place'=>null])->render();
        $this->assertStringContainsString('<strong>Aktiviti Kewangan:</strong> PPN Sintetik',$html);
        $this->assertStringContainsString('<strong>PTJ:</strong> JPNT Sintetik',$html);
        $this->verifyNumericLayout($html,'jana-rumusan-wide-amounts.pdf');
    }

}
