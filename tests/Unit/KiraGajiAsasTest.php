<?php

namespace Tests\Unit;

use App\Services\KiraGajiAsas;
use App\Services\RujukanJawatan;
use Tests\TestCase;

class KiraGajiAsasTest extends TestCase
{
    public function test_vacancy_uses_lowest_reference_grade_for_three_months(): void
    {
        $calculator = new KiraGajiAsas(new RujukanJawatan);

        $this->assertSame('20040.00', $calculator->kira('AKAUNTAN', 'WA14', true, '1', '9999'));
        $this->assertNull($calculator->kira('UNKNOWN', null, true, null, null));
    }

    public function test_filled_post_applies_reference_kgt_and_tpg_month_split(): void
    {
        $calculator = new KiraGajiAsas(new RujukanJawatan);

        foreach (['1' => '62700.00', '4' => '62025.00', '7' => '61350.00', '10' => '60675.00'] as $tpg => $total) {
            $this->assertSame($total, $calculator->kira('AKAUNTAN', 'WA9', false, (string) $tpg, '5000'));
        }
        $this->assertNull($calculator->kira('AKAUNTAN', 'WA9', false, '2', '5000'));
        $this->assertNull($calculator->kira('AKAUNTAN', 'UNKNOWN', false, '1', '5000'));
    }

    public function test_vu7_uses_existing_kgt_boundaries(): void
    {
        $calculator = new KiraGajiAsas(new RujukanJawatan);
        $position = 'PENGARAH PENDIDIKAN NEGERI';

        $this->assertSame('130800.00', $calculator->kira($position, 'VU7', false, '1', '10000'));
        $this->assertSame('264480.00', $calculator->kira($position, 'VU7', false, '1', '21500'));
        $this->assertSame('269731.56', $calculator->kira($position, 'VU7', false, '1', '22040'));
    }
    public function test_vu7_typed_parameters_retain_the_approved_formula(): void
    {
        $job=RujukanJawatan::VU7_JOB;
        $data=[RujukanJawatan::rateKey('vu7_percent',$job,'VU7')=>'10.00',RujukanJawatan::rateKey('maximum',$job,'VU7')=>'23000.00',RujukanJawatan::rateKey('vu7_kgm',$job,'VU7')=>'450.00'];
        $calculator=new KiraGajiAsas(new RujukanJawatan,$data);
        $this->assertSame('132000.00',$calculator->kira($job,'VU7',false,'1','10000'));
        $this->assertSame('276000.00',$calculator->kira($job,'VU7',false,'1','21500'));
        $this->assertSame('281400.00',$calculator->kira($job,'VU7',false,'1','23000'));
    }

}
