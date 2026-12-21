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
use App\Services\RujukanKadarBulanan;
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
        ];
    }

    #[DataProvider('families')]
    public function test_shared_monthly_rate_updates_current_values_only_in_the_active_cycle(
        string $family, string $key, string $revised, string $original, string $new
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
        $os = RujukanOs::create(['kod_objek' => RujukanKadarBulanan::CODES[$family],
            'butiran_perbelanjaan' => RujukanKadarBulanan::TITLES[$family][0]]);
        $otherVariant = $family === 'mystep'
            ? RujukanOs::create(['kod_objek' => '29000', 'butiran_perbelanjaan' => RujukanKadarBulanan::TITLES[$family][1]]) : $os;
        $reference = app(RujukanKadarBulanan::class);
        $record = $reference->definition($family, $cycle->tahun);
        $source = $record->source($family === 'mystep' ? [
            'kategori1' => $record->categories()[0], 'tujuan' => $record->purposes()[0], 'kategori2' => $key,
            'tarikh_mula' => '2028-01-01', 'tarikh_tamat' => '2028-02-29', 'bil_unit' => '1',
        ] : ['nama' => 'Ibu Ujian', 'bil_unit' => '1', 'bil_bulan' => '2']);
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

        $key = hash('sha256', $key);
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
        $this->post($route('preview', $other), $input)->assertConflict();
        $prospect = $this->post($route('preview'), $input)->assertOk();
        $this->assertCount(3, $prospect->viewData('result')['changes']);
        $records[0][1]->increment('semakan');
        $this->post($route('publish'), ['confirmation' => $prospect->viewData('confirmation')])->assertConflict();
        $prospect = $this->post($route('preview'), $input)->assertOk();
        $this->post($route('publish'), ['confirmation' => $prospect->viewData('confirmation')])->assertRedirect();
        $this->assertDatabaseCount(RujukanKadarBulanan::TABLE, 1);
        $this->assertSame($new, $reference->forCycle($family, 2028, $cycle->id)->preview($source));
        $this->assertSame($record->preview($source), $reference->forCycle($family, 2029, $other->id)->preview($source));
        foreach ([1, 2] as $i) {
            [$bid, , $encrypted] = $records[$i];
            $this->get(route('reviews.show', $bid))->assertOk()->assertViewHas('currentTotal', $new)
                ->assertViewHas('total', $original);
            $this->assertSame($encrypted, DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->value('snapshot'));
        }
        $this->assertSame('Kadar ujian', RekodAudit::where('tindakan', 'monthly.rate.published')->sole()->alasan);
    }
}
