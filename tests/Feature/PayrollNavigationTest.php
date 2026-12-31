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
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\User;
use App\Services\PengaktifanKewangan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayrollNavigationTest extends TestCase
{
    use RefreshDatabase;

    private const PRIVATE_NAME = 'PAYROLL-PRIVATE-FIXTURE-NAME';

    private function fixture(string $category = 'PPD', bool $active = true): array
    {
        $this->travelTo(CarbonImmutable::parse('2028-05-15 12:00:00', 'Asia/Kuala_Lumpur'));
        $owner = Ptj::create(['kod_ptj' => 'PAY-0001', 'nama' => 'PTJ Gaji Ujian', 'kategori' => $category]);
        $other = Ptj::create(['kod_ptj' => 'PAY-0002', 'nama' => 'PTJ Lain', 'kategori' => 'PPD']);
        $activity = AktivitiKewangan::forceCreate(['nama' => 'Pendidikan Awal', 'nama_kanonik' => 'Pendidikan Awal']);
        $code = KodAktiviti::create(['aktiviti_kewangan_id' => $activity->id, 'kod_aktiviti' => '030101']);
        $cycle = Kitaran::create(['tahun' => 2028]);
        $phase = Fasa::forceCreate(['kitaran_id' => $cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2028-05-01', 'tarikh_tamat' => '2028-05-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $phase->skop()->create(['jenis_skop' => 'global']);
        $bid = Bidaan::forceCreate(['kitaran_id' => $cycle->id, 'ptj_id' => $owner->id,
            'aktiviti_kewangan_id' => $activity->id, 'diaktifkan' => true, 'semakan' => 1]);
        $foreign = Bidaan::forceCreate(['kitaran_id' => $cycle->id, 'ptj_id' => $other->id,
            'aktiviti_kewangan_id' => $activity->id, 'diaktifkan' => true, 'semakan' => 1]);

        $kind = match ($category) {
            'JPNT' => 'sektor', 'SMK PTJ' => 'smk_ptj', 'IPG' => 'ipg', default => 'sekolah_non_ptj',
        };
        $place = TempatBertugas::create(['ptj_id' => $owner->id, 'nama' => 'Tempat Bertugas A Ujian', 'jenis' => $kind]);
        $otherPlace = $category === 'PPD'
            ? TempatBertugas::create(['ptj_id' => $owner->id, 'nama' => 'Sekolah B Ujian', 'jenis' => 'sekolah_non_ptj'])
            : null;
        $osIds = []; $estimates = [];
        foreach (PengaktifanKewangan::PAYROLL_OS as $object) {
            $os = RujukanOs::create(['kod_objek' => $object, 'butiran_perbelanjaan' => 'Gaji Ujian '.$object]);
            PemetaanOs::create(['aktiviti_kewangan_id' => $activity->id, 'kod_aktiviti_id' => $code->id,
                'rujukan_os_id' => $os->id, 'singkatan_sumber' => 'Fixture', 'butiran_asal' => $os->butiran_perbelanjaan,
                'status_sumber' => 'Aktif']);
            $osIds[$object] = $os->id;
            if ($active) {
                $estimates[$object] = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $owner->id,
                    'rujukan_os_id' => $os->id, 'diaktifkan' => true, 'semakan' => 1]);
            }
        }
        foreach ([null, ...array_values($osIds)] as $osId) {
            TetapanAksesPtj::create(['kategori_ptj' => $category, 'aktiviti_kewangan_id' => $activity->id,
                'rujukan_os_id' => $osId, 'dibenarkan' => true]);
        }

        $actor = User::factory()->create();
        $actor->forceFill(['is_active' => true, 'ptj_id' => $owner->id, 'tempat_bertugas_id' => $place->id,
            'google_subject' => 'verified-payroll-navigation-fixture'])->save();
        $actor->penugasanPeranan()->create(['peranan' => Peranan::PenyediaBidaan,
            'ptj_id' => $owner->id, 'aktiviti_kewangan_id' => $activity->id]);
        $this->authenticate($actor);

        return compact('actor', 'owner', 'activity', 'bid', 'foreign', 'place', 'otherPlace', 'osIds', 'estimates', 'phase');
    }

    private function authenticate(User $actor): void
    {
        $csrf = str_repeat('a', 40);
        $this->actingAs($actor->fresh())->withSession(['abm_access_revision' => $actor->fresh()->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp, '_token' => $csrf])
            ->withHeader('X-CSRF-TOKEN', $csrf)->withCookie(session()->getName(), session()->getId());
    }

    private function savedAmounts(Bidaan $bid, array $estimates): string
    {
        // The aggregate read does not require decrypting this private payload.
        $payload = Crypt::encryptString(json_encode(['fixture-private' => self::PRIVATE_NAME], JSON_THROW_ON_ERROR));
        DB::table('draf_gaji_emolumen')->insert(['bidaan_id' => $bid->id, 'revision' => 2,
            'payload' => $payload, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['11000' => ['125.50', 2], '12000' => ['899999.00', 1], '13000' => ['0.00', 2]] as $code => [$amount, $revision]) {
            DB::table('hasil_gaji_anggaran')->insert(['anggaran_id' => $estimates[$code]->id,
                'semakan_draf' => $revision, 'amaun' => $amount]);
        }
        return $payload;
    }

    public static function environments(): array
    {
        return ['PPD local' => ['PPD', 'local'], 'JPNT deployed' => ['JPNT', 'production'],
            'SMK PTJ deployed' => ['SMK PTJ', 'production'], 'IPG deployed' => ['IPG', 'production']];
    }

    #[DataProvider('environments')]
    public function test_bid_preparer_opens_only_scoped_aggregate_and_not_personnel_draft(string $category, string $environment): void
    {
        $original = app()->environment();
        app()->instance('env', $environment);
        try {
            ['actor' => $actor, 'bid' => $bid, 'foreign' => $foreign, 'estimates' => $estimates] = $this->fixture($category);
            $payload = $this->savedAmounts($bid, $estimates);
            $sample = Crypt::encryptString('{"legacy":"retained sample"}');
            DB::table('draf_pratonton_gaji')->insert(['bidaan_id' => $bid->id, 'user_id' => $actor->id, 'revision' => 4, 'payload' => $sample]);
            $summary = route('gaji.summary', $bid->id);
            $editor = route('gaji.permanent', $bid->id);
            $page = $this->get(route('bids.show', $bid->id))->assertOk()
                ->assertSee($summary)->assertDontSee($editor.'"', false)
                ->assertDontSee('/gaji-emolumen/pratonton');
            $this->assertFalse($page->viewData('canOpenPayrollEditor'));
            $this->assertTrue($page->viewData('canOpenPayrollSummary'));
            $response = $this->get($summary)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee('Rumusan Gaji & Emolumen')->assertSeeInOrder(['OS11000', 'OS12000', 'OS13000'])
                ->assertSee('RM 125.50')->assertSee('RM 0.00')->assertSee('Belum Lengkap')
                ->assertDontSee('899,999.00')->assertDontSee(self::PRIVATE_NAME)
                ->assertDontSee('data-draft', false)->assertDontSee('data-gaji-preview', false);
            $this->assertNull($response->viewData('total'));

            DB::table('hasil_gaji_anggaran')->where('anggaran_id', $estimates['12000']->id)
                ->update(['semakan_draf' => 2, 'amaun' => '74.50']);
            $complete = $this->get($summary)->assertOk()->assertSee('RM 200.00');
            $this->assertSame(0, \Brick\Math\BigDecimal::of($complete->viewData('total'))->compareTo('200.00'));
            if ($category === 'JPNT' && getenv('ABM_UI_CAPTURE') === '1') {
                $directory = storage_path('app/ui-qa');
                if (! is_dir($directory)) { mkdir($directory, 0775, true); }
                $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 3600).'"', $complete->getContent());
                file_put_contents($directory.'/payroll-summary.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $html));
                foreach (['abm.css', 'abm.js'] as $asset) { copy(public_path($asset), $directory.'/'.$asset); }
            }
            $this->get($editor)->assertForbidden();
            $this->getJson(route('gaji.draft-show', $bid->id))->assertForbidden();
            $this->putJson(route('gaji.draft-update', $bid->id), ['revision' => 2,
                'draft' => ['jik' => [], 'wizard' => [], 'ketua' => null]])->assertForbidden();
            $this->get(route('gaji.summary', $foreign->id))->assertForbidden();

            // Removed sample entry points are unavailable in both environments.
            $preview = $editor.'/pratonton';
            $this->get($preview)->assertNotFound();
            $this->putJson($preview.'/draf', ['revision' => 0, 'snapshot' => '{}'])->assertNotFound();
            $this->assertSame($payload, DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->value('payload'));
            $this->assertSame(2, (int) DB::table('draf_gaji_emolumen')->where('bidaan_id', $bid->id)->value('revision'));
            $this->assertDatabaseCount('draf_pratonton_gaji', 1);
            $this->assertSame($sample, DB::table('draf_pratonton_gaji')->where('bidaan_id', $bid->id)->value('payload'));
            $this->assertSame(4, (int) DB::table('draf_pratonton_gaji')->where('bidaan_id', $bid->id)->value('revision'));
            $this->assertDatabaseCount('rekod_audit', 0);
        } finally {
            app()->instance('env', $original);
        }
    }

    public function test_submitted_summary_uses_sealed_financial_amounts_not_current_draft_rows(): void
    {
        ['actor' => $actor, 'bid' => $bid, 'estimates' => $estimates] = $this->fixture('JPNT');
        $this->savedAmounts($bid, $estimates);
        $snapshot = ['bidaan' => $bid->only(['id', 'ptj_id', 'aktiviti_kewangan_id', 'kitaran_id', 'semakan']),
            'gaji' => ['revision' => 2, 'included' => [], 'workplaces' => [], 'fixture-private' => self::PRIVATE_NAME],
            'anggaran' => []];
        foreach (['11000' => '1000.25', '12000' => '2000.75', '13000' => '30.00'] as $code => $amount) {
            $estimate = $estimates[$code];
            $snapshot['anggaran'][] = ['id' => $estimate->id, 'rujukan_os_id' => $estimate->rujukan_os_id,
                'kod_os' => $code, 'tajuk_os' => $estimate->rujukanOs->butiran_perbelanjaan, 'amaun_gaji' => $amount, 'butiran' => []];
        }
        $sealed = Crypt::encryptString(json_encode($snapshot, JSON_THROW_ON_ERROR));
        DB::table('penghantaran_bidaan')->insert(['bidaan_id' => $bid->id, 'penghantar_id' => $actor->id,
            'versi' => 1, 'dihantar_pada' => now(), 'snapshot' => $sealed]);
        $bid->forceFill(['status' => StatusBidaan::DalamSemakan, 'semakan' => $bid->semakan + 1])->save();

        $this->get(route('gaji.summary', $bid->id))->assertOk()
            ->assertSee('Anggaran Penghantaran Semasa')->assertSee('RM 3,031.00')
            ->assertDontSee('RM 125.50')->assertDontSee(self::PRIVATE_NAME);
        $this->assertSame($sealed, DB::table('penghantaran_bidaan')->where('bidaan_id', $bid->id)->value('snapshot'));
    }

    public function test_payroll_card_uses_the_same_helper_and_action_structure_as_other_active_os(): void
    {
        ['actor' => $actor, 'bid' => $bid, 'owner' => $owner, 'activity' => $activity] = $this->fixture('JPNT');
        $os = RujukanOs::create(['kod_objek' => '14000', 'butiran_perbelanjaan' => 'Bayaran Lebih Masa']);
        PemetaanOs::create(['aktiviti_kewangan_id' => $activity->id, 'kod_aktiviti_id' => KodAktiviti::where('aktiviti_kewangan_id', $activity->id)->sole()->id,
            'rujukan_os_id' => $os->id, 'singkatan_sumber' => 'Fixture', 'butiran_asal' => $os->butiran_perbelanjaan, 'status_sumber' => 'Aktif']);
        TetapanAksesPtj::create(['kategori_ptj' => 'JPNT', 'aktiviti_kewangan_id' => $activity->id,
            'rujukan_os_id' => $os->id, 'dibenarkan' => true]);
        $estimate = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $owner->id,
            'rujukan_os_id' => $os->id, 'diaktifkan' => true, 'semakan' => 1]);
        $summary = $this->get(route('bids.show', $bid->id))->assertOk()
            ->assertSeeInOrder(['Paparkan rumusan Gaji &amp; Emolumen.', route('gaji.summary', $bid->id),
                'Bayaran Lebih Masa', route('estimates.show', [$bid->id, $estimate->id])], false);
        $this->assertFalse($summary->viewData('canOpenPayrollEditor'));

        $actor->penugasanPeranan()->create(['peranan' => Peranan::PenyediaAnggaran,
            'ptj_id' => $owner->id, 'aktiviti_kewangan_id' => $activity->id]);
        $this->authenticate($actor);
        $editor = $this->get(route('bids.show', $bid->id))->assertOk()
            ->assertSeeInOrder(['Gaji &amp; Emolumen</h3>', 'Sediakan butiran melalui jadual draf.',
                route('gaji.permanent', $bid->id), 'Bayaran Lebih Masa', route('estimates.show', [$bid->id, $estimate->id])], false);
        $this->assertTrue($editor->viewData('canOpenPayrollEditor'));

        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (! is_dir($directory)) { mkdir($directory, 0775, true); }
            foreach (['summary' => $summary, 'editor' => $editor] as $mode => $response) {
                $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 3600).'"', $response->getContent());
                file_put_contents($directory.'/payroll-card-'.$mode.'.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $html));
            }
            foreach (['abm.css', 'abm.js'] as $asset) { copy(public_path($asset), $directory.'/'.$asset); }
        }
    }

    public function test_superadmin_ppd_permanent_editor_preserves_reason_gate_in_production(): void
    {
        $original = app()->environment();
        app()->instance('env', 'production');
        try {
            ['actor' => $actor, 'bid' => $bid] = $this->fixture('PPD');
            $actor->penugasanPeranan()->create(['peranan' => Peranan::Superadmin]);
            // Exercise an actual central-permission override, not ordinary permitted access.
            TetapanAksesPtj::where('kategori_ptj', 'PPD')->where('aktiviti_kewangan_id', $bid->aktiviti_kewangan_id)
                ->whereNotNull('rujukan_os_id')->update(['dibenarkan' => false]);
            $this->authenticate($actor);
            $editor = route('gaji.permanent', $bid->id);
            $this->get(route('bids.show', $bid->id))->assertOk()->assertSee($editor);
            $this->get($editor.'?reason=Ignored')->assertOk()->assertSee('Alasan pintasan Superadmin')
                ->assertDontSee('data-gaji-preview', false);
            $this->post(route('gaji.permanent-open', $bid->id), ['reason' => 'Semakan gaji dalam ujian.'])
                ->assertOk()->assertSee('data-permanent-combined="yes"', false)
                ->assertSee('data-payroll-reason="Semakan gaji dalam ujian."', false);
            $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'payroll.draft_opened_override',
                'pelaku_id' => $actor->id, 'alasan' => 'Semakan gaji dalam ujian.']);
            $this->assertDatabaseCount('draf_gaji_emolumen', 0);
        } finally {
            app()->instance('env', $original);
        }
    }

    public function test_permanent_payroll_can_be_opened_in_production_only_by_authorised_preparer(): void
    {
        $original = app()->environment();
        app()->instance('env', 'production');
        try {
            ['actor' => $actor, 'bid' => $bid, 'owner' => $owner, 'activity' => $activity,
                'place' => $place, 'otherPlace' => $otherPlace, 'osIds' => $osIds] = $this->fixture('PPD', active: false);
            $actor->penugasanPeranan()->create(['peranan' => Peranan::PenyediaAnggaran,
                'ptj_id' => $owner->id, 'aktiviti_kewangan_id' => $activity->id]);
            $this->authenticate($actor);
            $catalogue = $this->get(route('bids.show', $bid->id))->assertOk()
                ->assertSee('action="'.route('bids.os-activate', [$bid->id, $osIds['11000']]).'" data-os-activate', false)
                ->assertDontSee('href="'.route('bids.os-form', [$bid->id, $osIds['11000']]).'"', false)
                ->assertSee('Ketiga-tiga OS akan diaktifkan bersama');
            if (getenv('ABM_UI_CAPTURE')==='1') {
                $directory=storage_path('app/ui-qa');
                if (!is_dir($directory)) mkdir($directory,0775,true);
                foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset),$directory.'/'.$asset);
                file_put_contents($directory.'/os-activation-payroll-direct.html',
                    preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+3600).'"',str_replace('http://localhost','http://127.0.0.1:4173',$catalogue->getContent())));
            }
            $catalogue = $this->get(route('bids.show', $bid->id))->assertOk()
                ->assertSee('action="'.route('bids.os-activate', [$bid->id, $osIds['11000']]).'" data-os-activate', false)
                ->assertDontSee('href="'.route('bids.os-form', [$bid->id, $osIds['11000']]).'"', false)
                ->assertSee('Ketiga-tiga OS akan diaktifkan bersama');
            if (getenv('ABM_UI_CAPTURE')==='1') {
                $directory=storage_path('app/ui-qa');
                if (!is_dir($directory)) mkdir($directory,0775,true);
                foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset),$directory.'/'.$asset);
                file_put_contents($directory.'/os-activation-payroll-direct.html',
                    preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+3600).'"',str_replace('http://localhost','http://127.0.0.1:4173',$catalogue->getContent())));
            }
            $this->get(route('bids.os-form', [$bid->id, $osIds['11000']]))->assertOk();
            $this->post(route('bids.os-activate', [$bid->id, $osIds['11000']]), ['semakan' => $bid->semakan])
                ->assertRedirect(route('bids.show', $bid->id));
            $this->assertSame(3, $bid->anggaran()->where('diaktifkan', true)->count());

            $editor = route('gaji.permanent', $bid->id);
            $page = $this->get(route('bids.show', $bid->id))->assertOk()->assertSee($editor);
            if (getenv('ABM_UI_CAPTURE')==='1') {
                $directory=storage_path('app/ui-qa');
                file_put_contents($directory.'/os-activation-payroll-success.html',
                    preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+3600).'"',str_replace('http://localhost','http://127.0.0.1:4173',$page->getContent())));
            }
            $this->assertTrue($page->viewData('canOpenPayrollEditor'));
            $this->get($editor)->assertOk()->assertSee('data-permanent="yes"', false)
                ->assertSee('data-permanent-combined="yes"', false)->assertDontSee('Pratonton');
            $this->get($editor.'/pratonton')->assertNotFound();

            // A workplace-only preparer retains their exact workplace, not the whole PPD.
            $actor->penugasanPeranan()->where('peranan', Peranan::PenyediaAnggaran)->delete();
            $actor->penugasanPeranan()->where('peranan', Peranan::PenyediaBidaan)->delete();
            $actor->penugasanPeranan()->create(['peranan' => Peranan::PenyediaAnggaran,
                'ptj_id' => $owner->id, 'aktiviti_kewangan_id' => $activity->id, 'tempat_bertugas_id' => $place->id]);
            $this->authenticate($actor);
            $this->get($editor)->assertOk()->assertSee('data-permanent-combined="no"', false);
            $this->get($editor.'?tempat='.$otherPlace->id)->assertForbidden();
            $this->getJson(route('gaji.draft-show', ['bid' => $bid->id, 'tempat_bertugas_id' => $otherPlace->id]))->assertForbidden();
            $this->get(route('gaji.summary', $bid->id))->assertForbidden();
            $this->assertDatabaseCount('draf_gaji_emolumen', 0);
        } finally {
            app()->instance('env', $original);
        }
    }
}
