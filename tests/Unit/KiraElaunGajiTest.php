<?php

namespace Tests\Unit;

use App\Services\KiraElaunGaji;
use Tests\TestCase;

class KiraElaunGajiTest extends TestCase
{
    public function test_vacant_post_uses_itp_and_bish_at_the_district_rate(): void
    {
        $calculator = new KiraElaunGaji;
        $this->assertSame('2550.00', $calculator->os12000('N9', 'Kemaman', true, 'BIPW', 'BIW', []));
        $this->assertSame('2250.00', $calculator->os12000('N9', 'Besut', true, null, null, []));
        $this->assertNull($calculator->os12000('N9', '', true, null, null, []));
    }

    public function test_filled_post_uses_selected_rates_and_named_other_allowances(): void
    {
        $calculator = new KiraElaunGaji;
        $this->assertSame('10803.00', $calculator->os12000('N9', 'Kemaman', false, 'BIPW', 'BIW', [['Lain', '10.25']]));
        $this->assertSame('78000.00', $calculator->os12000('VU5', '', false, null, null, []));
        $this->assertNull($calculator->os12000('N11', '', false, null, null, []));
        $this->assertNull($calculator->os12000('N9', '', false, null, null, [['', '10']]));
    }

    public function test_contributions_distinguish_blank_zero_and_invalid_amounts(): void
    {
        $calculator = new KiraElaunGaji;
        $this->assertSame('1200.60', $calculator->os13000('100.05', false));
        $this->assertSame('300.15', $calculator->os13000('100.05', true));
        $this->assertSame('0.00', $calculator->os13000('0', true));
        $this->assertNull($calculator->os13000('', true));
        $this->assertNull($calculator->os13000('12.345', false));
    }
}
