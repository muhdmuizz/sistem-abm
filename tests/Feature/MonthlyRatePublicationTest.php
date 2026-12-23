<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Services\RujukanKadarBerkongsi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonthlyRatePublicationTest extends TestCase
{
    use RefreshDatabase;

    public static function families(): array
    {
        return [
            'MySTEP across variants' => ['mystep', 'Setaraf Ijazah Sarjana Muda', '2639.00', '5276.70', '5278'],
            'TASKA' => ['taska', 'TASKA', '181.00', '360.00', '362'],
            'OS26000 loose supplies' => ['raw', ['Bukan Pukal', 'Alat Ganti Elektrik', 'Alat Ganti Kipas'], '26.00', '50', '52'],
            'OS26000 bulk fuel' => ['raw', ['Pukal', 'Petrol (RON95)', 'Kereta'], '4.50', '16', '18'],
            'OS27000 office supplies' => ['office', ['Dakwat/ Toner Mesin Pencetak', 'Canon (Black)'], '141.00', '280', '282'],
            'OS15000 direct benefit rate' => ['benefit', ['grade', 'Bantuan Baju Kot', '9'], '525.00', '500', '525'],
            'OS15000 HPA' => ['benefit', ['hpa', 'Hadiah Pengiktirafan Akademik (HPA)', 'Ijazah Sarjana (Master)'], '1025.00', '1000', '1025'],
            'OS22000 grade-specific transfer' => ['transport', ['Semenanjung', 'Bujang', '9', 'Pemberian Pindahan'], '375.00', '350', '375'],
            'OS28000 fixed maintenance' => ['maintenance', ['Tebang Pokok', ''], '1501.00', '3000', '3002'],
        ];
    }

    #[DataProvider('families')]
    public function test_shared_rate_updates_current_values_only_in_the_active_cycle(
        string $family, string|array $key, string $revised, string $original, string $new
    ): void {
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00', 'Asia/Kuala_Lumpur'));
        $cycle = Kitaran::create(['tahun' => 2028]);
        $other = Kitaran::create(['tahun' => 2029]);
        $phase = Fasa::forceCreate(['kitaran_id' => $cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2027-06-01', 'tarikh_tamat' => '2027-07-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $phase->skop()->create(['jenis_skop' => 'global']);
        $activity = AktivitiKewangan::create(['nama' => 'Pengurusan Pentadbiran Negeri', 'singkatan' => 'PPN']);
        $ptj = Ptj::create(['kod_ptj' => 'MON-HQ01', 'nama' => 'JPNT Ujian', 'kategori' => 'JPNT']);
        $operator = User::factory()->create(['is_active' => true, 'ptj_id' => $ptj->id, 'google_subject' => 'monthly-fixture']);
        $operator->penugasanPeranan()->create(['peranan' => Peranan::PenyediaBidaan,
            'ptj_id' => $ptj->id, 'aktiviti_kewangan_id' => $activity->id]);
        $os = RujukanOs::create(['kod_objek' => RujukanKadarBerkongsi::CODES[$family],
            'butiran_perbelanjaan' => RujukanKadarBerkongsi::TITLES[$family][0]]);
        $otherVariant = $family === 'mystep'
            ? RujukanOs::create(['kod_objek' => '29000', 'butiran_perbelanjaan' => RujukanKadarBerkongsi::TITLES[$family][1]]) : $os;
        $reference = app(RujukanKadarBerkongsi::class);
        $record = $reference->definition($family, $cycle->tahun);
        $payload = match ($family) {
            'benefit' => ['kategori1' => $key[1], 'kategori2' => $key[0] === 'hpa' ? $key[2] : null,
                'nama' => 'Pegawai Ujian',
                'jawatan' => array_key_first(array_filter(app(\App\Services\RujukanJawatan::class)->grades(), fn ($grades) => in_array('DG9', $grades, true))),
                'gred' => 'DG9'],
            'transport' => ['kategori1' => \App\Services\DefinisiPengangkutan::TRANSFER, 'lokasi' => $key[0],
                'kategori2' => $key[1], 'kategori3' => $key[3], 'nama' => 'Pegawai Ujian',
                'jawatan' => array_key_first(array_filter(app(\App\Services\RujukanJawatan::class)->grades(), fn ($grades) => in_array('DG9', $grades, true))),
                'gred' => 'DG9'],
            'raw' => ['kategori1' => $key[0], 'kategori2' => $key[1], 'kategori3' => $key[2], 'bil_unit' => '2']
                + ($key[0] === 'Pukal' ? ['kekerapan' => '1', 'bil_bulan' => '2'] : []),
            'office' => ['kategori1' => $key[0], 'kategori2' => $key[1], 'bil_unit' => '2'],
            'maintenance' => ['kategori1' => $key[0], 'kategori2' => $key[1], 'bil_unit' => '2',
                'kekerapan' => '1', 'bil_bulan' => '1'],
            'taska' => ['nama' => 'Ibu Ujian', 'bil_unit' => '1', 'bil_bulan' => '2'],
            'mystep' => [
            'kategori1' => $record->categories()[0], 'tujuan' => $record->purposes()[0], 'kategori2' => $key,
            'tarikh_mula' => '2028-01-01', 'tarikh_tamat' => '2028-02-29', 'bil_unit' => '1',
            ],
        };
        $source = $record->source($payload);
        $this->assertTrue($record->readable($source));
        $records = [];
        foreach ([StatusBidaan::DalamPenyediaan, StatusBidaan::DalamSemakan, StatusBidaan::Muktamad, StatusBidaan::DalamPenyediaan] as $i => $status) {
            $owner = Ptj::create(['kod_ptj' => 'MON-0'.$i, 'nama' => 'PTJ Ujian '.$i, 'kategori' => 'JPNT']);
            $place = TempatBertugas::create(['ptj_id' => $owner->id, 'nama' => 'Pejabat', 'jenis' => 'sektor']);
            $bid = Bidaan::forceCreate(['kitaran_id' => $i === 3 ? $other->id : $cycle->id, 'ptj_id' => $owner->id,
                'aktiviti_kewangan_id' => $activity->id, 'diaktifkan' => true, 'semakan' => 1, 'status' => $status]);
            $chosen = $i === 2 ? $otherVariant : $os;
            $estimate = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $owner->id,
                'rujukan_os_id' => $chosen->id, 'diaktifkan' => true, 'semakan' => 1]);
            $row = $estimate->butiran()->forceCreate(['ptj_id' => $owner->id, 'tempat_bertugas_id' => $place->id,
                'data_sumber' => $source, 'semakan' => 1]);
            $encrypted = null;
            if ($i === 1 || $i === 2) {
                $encrypted = Crypt::encryptString(json_encode(['gaji' => null, 'anggaran' => [[
                    'id' => $estimate->id, 'rujukan_os_id' => $chosen->id, 'kod_os' => $chosen->kod_objek,
                    'tajuk_os' => $chosen->butiran_perbelanjaan, 'amaun_gaji' => null,
                    'butiran' => [['id' => $row->id, 'tempat_bertugas_id' => $place->id, 'program_aktiviti_id' => null,
                        'semakan' => 1, 'data_sumber' => $source,
                        'hasil' => [['turutan' => 1, 'amaun' => $original, 'data_output' => []]]]],
                ]]], JSON_THROW_ON_ERROR));
                DB::table('penghantaran_bidaan')->insert(['bidaan_id' => $bid->id, 'penghantar_id' => $operator->id,
                    'versi' => 1, 'dihantar_pada' => now(), 'snapshot' => $encrypted]);
            }
            $records[] = [$bid, $estimate, $encrypted];
        }

        $key = hash('sha256', is_array($key) ? RujukanKadarBerkongsi::pathKey(...$key) : $key);
        $session = ['abm_access_revision' => $operator->fresh()->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp];
        $this->actingAs($operator)->withSession($session);
        $route = fn ($action, ?Kitaran $k = null, array $extra = []) => route('os-rates.'.$action, ['os' => $os->id]
            + ['kitaran' => $k ?? $cycle] + $extra);
        $input = ['padanan' => $key, 'kadar' => $revised, 'alasan' => 'Kadar ujian'];
        $this->post($route('preview'), $input)->assertForbidden();
        $operator->penugasanPeranan()->create(['peranan' => Peranan::Superadmin]);
        $this->actingAs($operator->fresh())->withSession(['abm_access_revision' => $operator->fresh()->access_revision] + $session);
        $this->get(route('os-rates.index', ['os' => $os->id, 'kitaran' => $cycle->id]))->assertOk()->assertSee('Pinda rujukan');
        $this->get($route('edit', null, ['padanan' => $key]))->assertOk()->assertSee('Semak Impak');
        if ($family === 'maintenance') {
            $manual = hash('sha256', RujukanKadarBerkongsi::pathKey('Penyelenggaraan Kenderaan Jabatan', 'Sedan'));
            $this->post($route('preview'), array_replace($input, ['padanan' => $manual]))->assertNotFound();
            $this->assertCount(2, $reference->rows('maintenance', $cycle->id, 2028));
        } elseif ($family === 'office') {
            $this->assertCount(194, $reference->rows('office', $cycle->id, 2028));
            $this->get(route('os-rates.index', ['os' => $os->id, 'kitaran' => $cycle->id]))
                ->assertOk()->assertViewHas('records', fn ($pager) => $pager->perPage() === 25 && $pager->total() === 194);
            $this->get(route('os-rates.index', ['os' => $os->id, 'kitaran' => $cycle->id, 'q' => 'canon (black)']))
                ->assertOk()->assertSee('Canon (Black)')->assertDontSee('Canon (Cyan)')
                ->assertViewHas('records', fn ($pager) => $pager->total() === 1);
            $this->get(route('os-rates.index', ['os' => $os->id, 'kitaran' => $cycle->id, 'q' => 'no matching example']))
                ->assertOk()->assertSee('Tiada kadar sepadan dengan carian.');
        } elseif ($family === 'benefit') {
            $benefitRates=$reference->rows('benefit',$cycle->id,2028);
            $this->assertCount(128,$benefitRates);
            $this->assertCount(104,array_filter($benefitRates,fn($row)=>$row['mapped']));
            foreach (['Bayaran Balik Yuran', 'Bayaran Insentif Berasaskan Prestasi (BIPs)'] as $nonDirect) {
                $manual = hash('sha256', RujukanKadarBerkongsi::pathKey('grade', $nonDirect, '9'));
                $this->post($route('preview'), array_replace($input, ['padanan' => $manual]))->assertNotFound();
            }
        } elseif ($family === 'transport') {
            $transportRates=$reference->rows('transport',$cycle->id,2028);
            $this->assertCount(120,$transportRates);
            $this->assertCount(104,array_filter($transportRates,fn($row)=>$row['mapped']));
            $manual = hash('sha256', RujukanKadarBerkongsi::pathKey('Semenanjung', 'Bujang', '9', 'Tambang Pengangkutan Barang'));
            $this->post($route('preview'), array_replace($input, ['padanan' => $manual]))->assertNotFound();
            $unmatched = hash('sha256', RujukanKadarBerkongsi::pathKey('Semenanjung', 'Bujang', 'C', 'Pemberian Pindahan'));
            $unmatchedPreview=$this->post($route('preview'),array_replace($input,['padanan'=>$unmatched]))->assertOk();
            $this->assertSame([],$unmatchedPreview->viewData('result')['changes']);
        } elseif ($family === 'raw') {
            $this->assertCount(42, $reference->rows('raw', $cycle->id, 2028));
            $this->assertCount(37, $reference->rows('raw', $other->id, 2029));
        }
        $this->post($route('preview', $other), $input)->assertConflict();
        $prospect = $this->post($route('preview'), $input)->assertOk();
        $this->assertCount(3, $prospect->viewData('result')['changes']);
        $records[0][1]->increment('semakan');
        $this->post($route('publish'), ['confirmation' => $prospect->viewData('confirmation')])->assertConflict();
        $prospect = $this->post($route('preview'), $input)->assertOk();
        $this->post($route('publish'), ['confirmation' => $prospect->viewData('confirmation')])->assertRedirect();
        $this->assertDatabaseCount(RujukanKadarBerkongsi::TABLE, 1);
        $effective = $reference->forCycle($family, 2028, $cycle->id);
        $this->assertSame($new, $effective->preview($source));
        if ($family === 'maintenance') {
            $manualSource = $record->source(['kategori1' => 'Penyelenggaraan Kenderaan Jabatan', 'kategori2' => 'Sedan',
                'bil_unit' => '2', 'kadar' => '25.00', 'kekerapan' => '1', 'bil_bulan' => '1']);
            $this->assertSame('50', $effective->preview($manualSource));
        }
        if ($family === 'benefit') {
            $manual = $record->source(array_replace($payload, ['kategori1' => \App\Services\DefinisiFaedah::FEES,
                'kategori2' => null, 'tujuan' => 'Yuran Ujian', 'kadar' => '123.45']));
            $this->assertSame('123.45', $effective->preview($manual));
            $bips = $record->source(array_replace($payload, ['kategori1' => \App\Services\DefinisiFaedah::BIPS, 'kategori2' => null]));
            $this->assertSame($record->preview($bips), $effective->preview($bips));
            $anotherJob = array_key_first(array_filter(app(\App\Services\RujukanJawatan::class)->grades(), fn ($grades) => in_array('N9', $grades, true)));
            $sameGrade = $record->source(array_replace($payload, ['jawatan' => $anotherJob, 'gred' => 'N9']));
            $this->assertSame($new, $effective->preview($sameGrade));
        }
        if ($family === 'transport') {
            $manualSource = $record->source(['kategori1' => \App\Services\DefinisiPengangkutan::GOODS,
                'tujuan' => 'Angkut barang', 'kadar' => '123.45']);
            $this->assertSame('123.45', $effective->preview($manualSource));
            $anotherJob = array_key_first(array_filter(app(\App\Services\RujukanJawatan::class)->grades(), fn ($grades) => in_array('N9', $grades, true)));
            $sameGrade = $record->source(array_replace($payload, ['jawatan' => $anotherJob, 'gred' => 'N9']));
            $this->assertSame('375', $effective->preview($sameGrade));
            $otherStatus = $record->source(array_replace($payload, ['kategori2' => 'Keluarga']));
            $this->assertSame($record->preview($otherStatus), $effective->preview($otherStatus));
        }
        $unpublished = $reference->definition($family, 2029)->preview($source);
        $this->assertSame($unpublished, $reference->forCycle($family, 2029, $other->id)->preview($source));
        foreach ([1, 2] as $i) {
            [$bid, , $encrypted] = $records[$i];
            $this->get(route('reviews.show', $bid))->assertOk()->assertViewHas('currentTotal', $new)
                ->assertViewHas('total', $original);
            $this->assertSame($encrypted, DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->value('snapshot'));
        }
        $this->assertSame('Kadar ujian', RekodAudit::where('tindakan', 'shared.rate.published')->sole()->alasan);
    }
}
