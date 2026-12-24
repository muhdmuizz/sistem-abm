<?php

namespace Tests\Unit;

use App\Services\DefinisiAlatPejabat;
use App\Services\DefinisiBacaanMeter;
use App\Services\DefinisiBahanMentah;
use App\Services\DefinisiMakananMinuman;
use App\Services\DefinisiPakaianSeragam;
use App\Services\DefinisiPakej;
use App\Services\DefinisiPerhubunganUtiliti;
use App\Services\DefinisiPerjalanan;
use App\Services\DefinisiPertukaran;
use App\Services\DefinisiSewaanFotostat;
use App\Services\DefinisiSewaanUmum;
use App\Services\DefinisiTouchNgo;
use App\Services\DefinisiUtilitiSbk;
use App\Services\PerbelanjaanColumns;
use App\Services\TuntutanPerjalananBerkumpulan;
use Brick\Math\BigDecimal;
use Tests\TestCase;

final class PerbelanjaanExportMappingTest extends TestCase
{
    private function row(string $code,array $source,string $amount,?object $definition=null,array $output=[]): array
    {
        $row=(new PerbelanjaanColumns)->rows($code,'JPNT','Tempat Ujian',$source,[['amaun'=>$amount,'data_output'=>$output]],$definition)[0];
        $this->assertCount(30,$row);$this->assertSame($code,$row[0]);$this->assertTrue(BigDecimal::of($row[26])->isEqualTo($amount));
        return $row;
    }
    public function test_scalar_transfer_claim_and_legacy_grouped_travel_are_not_component_envelopes():void
    {
        $transfer=['definition'=>DefinisiPertukaran::VERSION,'tujuan'=>'Pertukaran','kategori1'=>'Tidak Berpindah Rumah',
            'kategori2'=>'Bujang','kategori3'=>'Elaun Perjalanan Kenderaan/ Tambang Pengangkutan Awam','komponen'=>'Elaun Perjalanan Kenderaan',
            'padanan'=>'Padanan ujian','nama'=>'Pegawai Ujian','jawatan'=>'Jurutera','gred'=>'J9','kadar'=>'0.85','jarak'=>'100'];
        $r=$this->row('21000',$transfer,'85');
        $this->assertSame('100',$r[21]);$this->assertSame('0.85',$r[20]);$this->assertNull($r[7]);
        $travel=['definition'=>TuntutanPerjalananBerkumpulan::VERSION,'claim'=>DefinisiPerjalanan::COMBINED.'|'.DefinisiPerjalanan::VEHICLE,
            'group_label'=>'Peserta Gred 9','grade'=>'9','headcount'=>13,'eligible'=>13,'tujuan'=>'Program Ujian',
            'tarikh_mula'=>'2028-01-01','tarikh_tamat'=>'2028-01-02','lokasi'=>'Semenanjung','jarak'=>'50','kadar'=>'1','quantity'=>null];
        $r=$this->row('21000',$travel,'650');
        $this->assertEquals(13,$r[18]);$this->assertSame('Orang',$r[16]);$this->assertSame('50',$r[21]);$this->assertSame('Peserta Gred 9',$r[29]);
    }
    public function test_only_linked_contract_variants_populate_overall_date_fields_and_preserve_independent_months():void
    {
        $source=['kategori1'=>'Hitam dan Putih','nama'=>'Syarikat Ujian','tarikh_mula'=>'2028-01-01','tarikh_tamat'=>'2028-08-31',
            'tarikh_mula_kontrak'=>'2027-10-01','tarikh_tamat_kontrak'=>'2029-09-30','bil_unit'=>'2','lokasi'=>'Ujian','kadar'=>'100','bil_bulan'=>'8'];
        $row=$this->row('24000',['definition'=>DefinisiSewaanFotostat::VERSION]+$source,'1600');
        $this->assertSame('8 bulan',$row[6]);$this->assertSame('2027-10-01',$row[7]);$this->assertSame('2 tahun',$row[9]);$this->assertSame('8',$row[25]);
        $meter=$this->row('29000',['definition'=>DefinisiBacaanMeter::VERSION]+array_replace($source,['bil_unit'=>'1000','kadar'=>'0.10','bil_bulan'=>'6']),'600');
        $this->assertSame('6',$meter[25]);$this->assertSame('2029-09-30',$meter[8]);
        $ordinary=$this->row('24000',['definition'=>DefinisiSewaanUmum::VERSION,'kategori1'=>'Tidak Berkontrak']+$source,'200');
        foreach([7,8,9,25] as $index)$this->assertNull($ordinary[$index]);
    }
    public function test_reference_prices_for_current_supply_paths_and_blank_legacy_rate():void
    {
        $food=new DefinisiMakananMinuman;
        $key=array_key_first($food->references());
        $s=$food->source(['kategori1'=>$key,'bil_unit'=>'2']);$r=$this->row('25000',(array)$s,$food->preview($s),$food);
        $this->assertSame($food->references()[$key]['kadar'],$r[20]);$this->assertSame($food->references()[$key]['unit'],$r[16]);
        $legacy=$this->row('25000',(array)$s,$food->preview($s));$this->assertNull($legacy[20]);
        $raw=new DefinisiBahanMentah(2028,['Bukan Pukal','Pukal'],null,[],false);
        $refs=$raw->references();$c1='Bukan Pukal';$c2=array_key_first($refs[$c1]);$c3=array_key_first($refs[$c1][$c2]);
        $s=$raw->source(['kategori1'=>$c1,'kategori2'=>$c2,'kategori3'=>$c3,'bil_unit'=>'2']);
        $r=$this->row('26000',(array)$s,$raw->preview($s,$refs),$raw);
        $this->assertSame($refs[$c1][$c2][$c3]['kadar'],$r[20]);$this->assertSame($refs[$c1][$c2][$c3]['unit'],$r[16]);
        $office=new DefinisiAlatPejabat(null,[],false);$refs=$office->references();$c1=array_key_first($refs);$c2=array_key_first($refs[$c1]);
        $s=$office->source(['kategori1'=>$c1,'kategori2'=>$c2,'bil_unit'=>'2']);$r=$this->row('27000',(array)$s,$office->preview($s,$refs),$office);
        $this->assertSame($refs[$c1][$c2]['kadar'],$r[20]);
    }
    public function test_fixed_month_paths_and_manual_pakej_charge_days_do_not_double_count():void
    {
        $pukal=new DefinisiPerhubunganUtiliti;$s=$pukal->source(['kategori1'=>'Pukal','kategori2'=>'Air','kadar'=>'100']);
        $r=$this->row('23000',(array)$s,'1200',$pukal);$this->assertSame('12',$r[25]);
        $s=$pukal->source(['kategori1'=>'Bukan Pukal','kategori2'=>'Air','kadar'=>'25','bil_bulan'=>6]);
        $r=$this->row('23000',(array)$s,'150',$pukal);$this->assertSame('6',$r[25]);
        $sbk=new DefinisiUtilitiSbk;$s=$sbk->source(['kategori2'=>'Air','kadar'=>'75.50']);
        $r=$this->row('42000',(array)$s,'906');$this->assertSame('12',$r[25]);$this->assertSame('Pukal',$r[13]);
        $pakej=new DefinisiPakej(2028);$s=$pakej->source(['kategori1'=>'Makan Minum','tujuan'=>'Ujian','tarikh_mula'=>'2028-01-01','tarikh_tamat'=>'2028-01-03','bil_unit'=>'12','kadar'=>'20','bil_hari'=>'2']);
        $r=$this->row('29000',(array)$s,$pakej->preview($s),$pakej);$this->assertSame('3 hari',$r[6]);$this->assertSame('2',$r[24]);$this->assertNull($r[25]);
        $touch=new DefinisiTouchNgo;$s=$touch->source(['tujuan'=>'Ujian','bil_unit'=>'2','kadar'=>'25','bil_bulan'=>'3']);
        $r=$this->row('27000',(array)$s,$touch->preview($s),$touch);$this->assertSame('3',$r[25]);
    }
}
