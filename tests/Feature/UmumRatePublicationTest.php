<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\KodAktiviti;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Services\DefinisiUmumBerkumpulan;
use App\Services\KatalogDefinisiAnggaran;
use App\Services\PilihanOsProgram;
use App\Services\RujukanKadarUmum;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UmumRatePublicationTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORY = 'Keraian, Hospitaliti, Honorarium dll.';
    private const MEAL = 'Makan Minum (Program)';

    private RujukanOs $os;
    private Kitaran $cycle;
    private Kitaran $other;
    private Fasa $phase;
    private User $user;
    private AktivitiKewangan $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-07-01 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->cycle = Kitaran::create(['tahun' => 2028]);
        $this->other = Kitaran::create(['tahun' => 2029]);
        $this->phase = Fasa::forceCreate(['kitaran_id' => $this->cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2027-06-01', 'tarikh_tamat' => '2027-07-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $this->phase->skop()->create(['jenis_skop' => 'global']);
        $this->os = RujukanOs::create(['kod_objek' => '29000', 'butiran_perbelanjaan' => PilihanOsProgram::IKTISAS]);
        $this->activity = AktivitiKewangan::create(['nama' => 'Pengurusan Pentadbiran Negeri', 'singkatan' => 'PPN']);
        $code = KodAktiviti::create(['aktiviti_kewangan_id' => $this->activity->id, 'kod_aktiviti' => '010801']);
        PemetaanOs::create(['aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $this->os->id,
            'kod_aktiviti_id' => $code->id, 'singkatan_sumber' => 'PPN', 'butiran_asal' => $this->os->butiran_perbelanjaan, 'status_sumber' => 'Aktif']);
        $ptj = Ptj::create(['kod_ptj' => 'UM-HQ', 'nama' => 'Test HQ', 'kategori' => 'JPNT']);
        $this->user = User::factory()->create(['name' => 'Umum Test']);
        $this->user->forceFill(['is_active' => true, 'ptj_id' => $ptj->id, 'google_subject' => 'umum-fixture'])->save();
        $this->user->penugasanPeranan()->create(['peranan' => Peranan::PenyediaBidaan,
            'ptj_id' => $ptj->id, 'aktiviti_kewangan_id' => $this->activity->id]);
        $this->signInFixture();
    }

    private function signInFixture(): void
    {
        $this->actingAs($this->user->fresh())->withSession(['abm_access_revision' => $this->user->fresh()->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp]);
    }

    private function routeFor(string $action, ?Kitaran $cycle = null, array $extra = []): string
    {
        $cycle ??= $this->cycle;
        return route('os-rates.'.$action, ['os' => $this->os->id] + $extra
            + ($action === 'index' ? ['kitaran' => $cycle->id] : ['kitaran' => $cycle]));
    }

    private function fixture(Kitaran $cycle, StatusBidaan $status, string $suffix, bool $grouped = false): array
    {
        $ptj = Ptj::create(['kod_ptj' => 'UM-'.$suffix, 'nama' => 'PTJ '.$suffix, 'kategori' => 'JPNT']);
        $place = TempatBertugas::create(['ptj_id' => $ptj->id, 'nama' => 'Pejabat', 'jenis' => 'sektor']);
        $bid = Bidaan::forceCreate(['kitaran_id' => $cycle->id, 'ptj_id' => $ptj->id,
            'aktiviti_kewangan_id' => $this->activity->id, 'diaktifkan' => true, 'semakan' => 1, 'status' => $status]);
        $estimate = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $ptj->id, 'rujukan_os_id' => $this->os->id,
            'diaktifkan' => true, 'semakan' => 1]);
        $definition = new DefinisiUmumBerkumpulan($cycle->tahun);
        $fixed = ['kategori1' => self::CATEGORY, 'kategori2' => self::MEAL, 'bil_unit' => '10'];
        $manual = ['kategori1' => self::CATEGORY, 'kategori2' => 'Percetakan', 'bil_unit' => '2', 'kadar' => '7.25'];
        $payload = ['tujuan' => 'Ujian Piloting'];
        $payload += $grouped ? ['komponen' => [['id' => '11111111-1111-4111-8111-111111111111'] + $fixed,
            ['id' => '22222222-2222-4222-8222-222222222222'] + $manual]] : $fixed;
        $row = $estimate->butiran()->forceCreate(['ptj_id' => $ptj->id, 'tempat_bertugas_id' => $place->id,
            'data_sumber' => $definition->source($payload), 'semakan' => 1]);

        return [$bid, $estimate, $row, $definition];
    }

    private function snapshot(Bidaan $bid, Anggaran $estimate, $row, DefinisiUmumBerkumpulan $definition, int $version): string
    {
        $outputs = $definition->hasilRasmi($row->data_sumber, $definition->preview($row->data_sumber));
        $results = [];
        foreach ($outputs as $index => $output) {
            $results[] = ['turutan' => $index + 1] + $output;
        }
        $encrypted = Crypt::encryptString(json_encode(['gaji' => null, 'anggaran' => [
            ['id' => $estimate->id, 'rujukan_os_id' => $this->os->id, 'kod_os' => '29000',
                'tajuk_os' => $this->os->butiran_perbelanjaan, 'amaun_gaji' => null, 'butiran' => [
                    ['id' => $row->id, 'tempat_bertugas_id' => $row->tempat_bertugas_id,
                        'program_aktiviti_id' => null, 'semakan' => 1, 'data_sumber' => $row->data_sumber, 'hasil' => $results],
                ]],
        ]], JSON_THROW_ON_ERROR));
        DB::table('penghantaran_bidaan')->insert(['bidaan_id' => $bid->id, 'penghantar_id' => $this->user->id,
            'versi' => $version, 'dihantar_pada' => now(), 'snapshot' => $encrypted]);

        return $encrypted;
    }

    public function test_publication_reprices_active_cycle_including_submitted_and_finalised_without_rewriting_snapshots(): void
    {
        [$draft, $draftEstimate, $draftRow] = $this->fixture($this->cycle, StatusBidaan::DalamPenyediaan, 'D');
        [$submitted, $submittedEstimate, $submittedRow, $baseline] = $this->fixture($this->cycle, StatusBidaan::DalamSemakan, 'S', true);
        [$final, $finalEstimate, $finalRow, $finalBaseline] = $this->fixture($this->cycle, StatusBidaan::Muktamad, 'F');
        [$outside, $outsideEstimate, $outsideRow] = $this->fixture($this->other, StatusBidaan::DalamPenyediaan, 'O');
        $oldSubmission = $this->snapshot($submitted, $submittedEstimate, $submittedRow, $baseline, 1);
        $this->snapshot($submitted, $submittedEstimate, $submittedRow, $baseline, 2);
        $oldFinal = $this->snapshot($final, $finalEstimate, $finalRow, $finalBaseline, 1);
        $key = RujukanKadarUmum::key(self::CATEGORY, self::MEAL);
        $input = ['padanan' => $key, 'label' => 'Makanan Program', 'kadar' => '19', 'alasan' => 'Kadar ujian'];
        $this->get($this->routeFor('index'))->assertForbidden();
        $this->post($this->routeFor('preview'), $input)->assertForbidden();
        $this->post($this->routeFor('publish'), ['confirmation' => 'bad'])->assertForbidden();
        $this->user->penugasanPeranan()->create(['peranan' => Peranan::Superadmin]);
        $this->signInFixture();

        $this->get($this->routeFor('index'))->assertOk()->assertSee('Pinda Makan Minum (Program)');
        $this->get($this->routeFor('index', $this->other))->assertOk()->assertDontSee('Pinda Makan Minum (Program)');
        $rateForm=$this->get($this->routeFor('edit', null, ['padanan' => $key]))->assertOk()->assertSee('Semak Impak');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            // Browser fixtures use wall-clock session deadlines, not the frozen financial-cycle clock.
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            file_put_contents($directory.'/reference-rate-form.html', preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 1800).'"', str_replace('http://localhost', 'http://127.0.0.1:4173', $rateForm->getContent())));
            $list=$this->get($this->routeFor('index'))->assertOk();
            file_put_contents($directory.'/reference-rate-list.html', preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 1800).'"', str_replace('http://localhost', 'http://127.0.0.1:4173', $list->getContent())));
        }
        $this->post($this->routeFor('preview', $this->other), $input)->assertConflict();
        $this->post($this->routeFor('publish'), ['confirmation' => 'bad'])->assertConflict();

        $preview = $this->post($this->routeFor('preview'), $input)->assertOk()->assertSee('190.00')->assertSee('204.50');
        $this->assertCount(3, $preview->viewData('result')['changes']);
        $this->assertDatabaseCount(RujukanKadarUmum::TABLE, 0);
        $draftEstimate->increment('semakan');
        $this->post($this->routeFor('publish'), ['confirmation' => $preview->viewData('confirmation')])->assertConflict();
        $preview = $this->post($this->routeFor('preview'), $input)->assertOk();
        $this->post($this->routeFor('publish'), ['confirmation' => $preview->viewData('confirmation')])->assertRedirect();
        $this->post($this->routeFor('publish'), ['confirmation' => $preview->viewData('confirmation')])->assertConflict();
        $this->assertDatabaseCount(RujukanKadarUmum::TABLE, 1);

        $reference = app(RujukanKadarUmum::class);
        $rows = $reference->rows($this->cycle->id);
        $this->assertCount(22, $rows);
        $this->assertCount(18, array_filter($rows, fn ($row) => $row['amount'] !== null));
        $this->assertSame('19.00', $rows[$key]['amount']);
        $this->assertSame('Makanan Program', $rows[$key]['label']);
        $catalogue = app(KatalogDefinisiAnggaran::class);
        $this->assertSame('190', $catalogue->untuk($this->os, $draft)->preview($draftRow->data_sumber));
        $this->assertSame('190', $catalogue->untuk($this->os, $final)->preview($finalRow->data_sumber));
        $this->assertSame('204.5', $catalogue->untuk($this->os, $submitted)->preview($submittedRow->data_sumber));
        $this->assertSame('180', $catalogue->untuk($this->os, $outside)->preview($outsideRow->data_sumber));
        $this->assertSame(1, $outsideEstimate->fresh()->semakan);
        $this->assertSame(2, $finalEstimate->fresh()->semakan);
        $this->assertSame($oldSubmission, DB::table('penghantaran_bidaan')->where('bidaan_id', $submitted->id)->where('versi', 1)->value('snapshot'));
        $this->assertSame($oldFinal, DB::table('penghantaran_bidaan')->where('bidaan_id', $final->id)->value('snapshot'));
        $this->get(route('reviews.show', ['bid' => $final->id]))->assertOk()->assertSee('Jumlah Semasa')->assertSee('190.00')->assertSee('180.00');
        $this->get(route('reviews.show', ['bid' => $submitted->id, 'versi' => 1]))->assertOk()->assertDontSee('Jumlah Semasa');
        $this->get(route('reviews.index'))->assertOk()->assertSee('204.50')->assertSee('194.50');
        $this->assertSame('Kadar ujian', RekodAudit::where('tindakan', 'os29000.umum.reference.published')->sole()->alasan);
    }

    public function test_manual_reference_label_does_not_create_a_rate_and_expired_preview_cannot_publish(): void
    {
        $this->user->penugasanPeranan()->create(['peranan' => Peranan::Superadmin]);
        $this->signInFixture();
        $key = RujukanKadarUmum::key(self::CATEGORY, 'Percetakan');
        $input = ['padanan' => $key, 'label' => 'Percetakan Umum', 'alasan' => 'Nama paparan ujian'];
        $this->post($this->routeFor('preview'), $input + ['kadar' => '5'])->assertUnprocessable();
        $preview = $this->post($this->routeFor('preview'), $input)->assertOk();
        $this->phase->forceFill(['dibuka' => false])->save();
        $this->post($this->routeFor('publish'), ['confirmation' => $preview->viewData('confirmation')])->assertConflict();
        $this->assertDatabaseCount(RujukanKadarUmum::TABLE, 0);
        $this->phase->forceFill(['dibuka' => true])->save();
        $preview = $this->post($this->routeFor('preview'), $input)->assertOk();
        $this->post($this->routeFor('publish'), ['confirmation' => $preview->viewData('confirmation')])->assertRedirect();
        $this->assertDatabaseHas(RujukanKadarUmum::TABLE, ['padanan' => $key, 'label' => 'Percetakan Umum', 'kadar' => null]);
    }
}
