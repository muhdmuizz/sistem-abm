<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Enums\StatusBidaan;
use App\Models\AktivitiKewangan;
use App\Models\Anggaran;
use App\Models\Bidaan;
use App\Models\ButiranAnggaran;
use App\Models\Fasa;
use App\Models\Kitaran;
use App\Models\PemetaanOs;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\RujukanOs;
use App\Models\TempatBertugas;
use App\Models\TetapanAksesPtj;
use App\Models\TetapanAksesTempatBertugas;
use App\Models\User;
use App\Services\PengaktifanKewangan;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PengaktifanKewanganTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;
    private Ptj $owner;
    private AktivitiKewangan $activity;
    private Kitaran $cycle;
    private Fasa $phase;
    private RujukanOs $os;
    private TempatBertugas $workplace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2028-05-15 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->owner = Ptj::create(['kod_ptj' => 'ACT-001', 'nama' => 'Activation fixture', 'kategori' => 'PPD']);
        $this->activity = AktivitiKewangan::create(['nama' => 'Activation activity fixture']);
        $this->cycle = Kitaran::create(['tahun' => 2028]);
        $this->workplace = TempatBertugas::create(['ptj_id' => $this->owner->id, 'nama' => 'Activation sector', 'jenis' => 'sektor']);
        $this->os = RujukanOs::create(['kod_objek' => '14000', 'butiran_perbelanjaan' => 'Activation OS fixture']);
        PemetaanOs::create(['aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $this->os->id,
            'singkatan_sumber' => 'Fixture', 'butiran_asal' => 'Fixture', 'status_sumber' => 'Aktif']);
        foreach ([null, $this->os->id] as $osId) {
            TetapanAksesPtj::create(['kategori_ptj' => 'PPD', 'aktiviti_kewangan_id' => $this->activity->id,
                'rujukan_os_id' => $osId, 'dibenarkan' => true]);
        }
        $this->phase = Fasa::forceCreate(['kitaran_id' => $this->cycle->id, 'tahun_kitaran' => 2028,
            'jenis' => 'bidaan_awal', 'tarikh_mula' => '2028-05-01', 'tarikh_tamat' => '2028-05-31',
            'jenis_skop' => 'global', 'dibuka' => true, 'pernah_dibuka' => true]);
        $this->phase->skop()->create(['jenis_skop' => 'global']);
        $this->operator = User::factory()->create();
        $this->operator->forceFill(['is_active' => true, 'ptj_id' => $this->owner->id,
            'tempat_bertugas_id' => $this->workplace->id, 'google_subject' => 'verified-activation-fixture'])->save();
        $this->activationAssign(Peranan::PenyediaBidaan);
        $this->activationSession();
    }

    public function test_superadmin_role_test_uses_profile_permissions_and_audits_the_actual_actor(): void
    {
        $this->activationAssign(Peranan::Superadmin);
        $this->activationSession();

        $profile = User::factory()->create(['email' => 'penyedia@role-test.invalid']);
        $profile->forceFill(['is_active' => true, 'ptj_id' => $this->owner->id,
            'tempat_bertugas_id' => $this->workplace->id, 'google_subject' => null])->save();
        $profile->penugasanPeranan()->create([
            'peranan' => Peranan::PenyediaBidaan, 'ptj_id' => $this->owner->id,
            'aktiviti_kewangan_id' => $this->activity->id,
        ]);

        config(['uji-peranan.enabled' => true, 'uji-peranan.profiles' => '']);
        $this->post(route('role-test.start'), ['profile_id' => $profile->id])->assertForbidden();

        // CI uses the existing isolated database. Exercise the real profile lookup and application permissions.
        $this->partialMock(\App\Services\UjiPeranan::class, function ($mock) {
            $mock->shouldReceive('available')->andReturn(true);
        });

        $this->post(route('role-test.start'), ['profile_id' => $profile->id])->assertRedirect(route('home'));
        $this->get(route('reviews.index'))->assertForbidden();
        $this->post(route('bids.activate', [$this->cycle->id, $this->owner->id, $this->activity->id]),
            ['semakan' => 0])->assertRedirect(route('bids.show', Bidaan::query()->max('id')));
        $audit = RekodAudit::query()->latest('id')->firstOrFail();
        $this->assertEquals($this->operator->id, $audit->pelaku_id);
        $this->assertSame(Peranan::PenyediaBidaan, $audit->peranan);
        $this->assertEquals($profile->id, $audit->skop_pelaku['profil_ujian_id']);

        $this->post(route('role-test.stop'))->assertRedirect(route('home'));
        $this->get(route('reviews.index'))->assertOk();
    }

    public function test_superadmin_can_generate_sandbox_profiles_without_google_accounts(): void
    {
        $this->owner->update(['kategori' => 'JPNT']);
        $this->activationAssign(Peranan::Superadmin);
        $this->activationSession();

        $route = route('role-test.profiles');
        $data = ['activity_id' => $this->activity->id];
        $this->post($route, $data)->assertForbidden();

        // Exercise profile creation against the isolated CI database.
        $this->partialMock(\App\Services\UjiPeranan::class, function ($mock) {
            $mock->shouldReceive('available')->andReturn(true);
        });

        $this->post($route, $data)->assertRedirect(route('role-test.index'));
        $this->post($route, $data)->assertRedirect(route('role-test.index'));

        $profiles = app(\App\Services\UjiPeranan::class)->profiles();
        $this->assertCount(6, $profiles);
        $this->assertSame(
            ['ketua_bidaan', 'penyelia_bidaan', 'penyedia_bidaan', 'penolong_penyedia_bidaan', 'penyedia_anggaran', 'pemantau_bidaan'],
            $profiles->map(fn (User $profile) => $profile->penugasanPeranan->sole()->peranan->value)->values()->all(),
        );
        foreach ($profiles as $profile) {
            $this->assertNull($profile->google_subject);
            $this->assertEquals($this->activity->id, $profile->penugasanPeranan->sole()->aktiviti_kewangan_id);
        }
        $page = $this->get(route('role-test.index'))->assertOk()->assertSee('Mula Ujian')
            ->assertSeeInOrder(['<h2>Ketua Bidaan</h2>', '<h2>Penyelia Bidaan</h2>', '<h2>Penyedia Bidaan</h2>',
                '<h2>Penolong Penyedia Bidaan</h2>', '<h2>Penyedia Anggaran</h2>', '<h2>Pemantau Bidaan</h2>'], false);
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }
            $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 3600).'"', $page->getContent());
            file_put_contents($directory.'/role-test-profiles.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $html));
        }
    }

    private function activationSession(): void
    {
        $this->operator->refresh();
        $this->actingAs($this->operator)->withSession([
            'abm_access_revision' => $this->operator->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp,
        ]);
    }

    private function activationAssign(Peranan $role, ?int $ptj = null, ?int $activity = null, ?int $workplace = null): void
    {
        $preparer = in_array($role, [Peranan::PenyediaBidaan, Peranan::PenyediaAnggaran], true);
        $scopedActivity = $preparer || in_array($role, [Peranan::KetuaBidaan, Peranan::PenyeliaBidaan], true);
        $this->operator->penugasanPeranan()->create([
            'peranan' => $role, 'ptj_id' => $preparer ? ($ptj ?? $this->owner->id) : null,
            'aktiviti_kewangan_id' => $scopedActivity ? ($activity ?? $this->activity->id) : null,
            'tempat_bertugas_id' => $workplace,
        ]);
    }

    private function activationBidFixture(bool $active = true, StatusBidaan $status = StatusBidaan::DalamPenyediaan): Bidaan
    {
        return Bidaan::forceCreate(['ptj_id' => $this->owner->id, 'aktiviti_kewangan_id' => $this->activity->id,
            'kitaran_id' => $this->cycle->id, 'diaktifkan' => $active, 'semakan' => $active ? 1 : 0, 'status' => $status])->fresh();
    }

    private function activateFixtureBid(int $revision = 0, ?string $reason = null): Bidaan
    {
        return app(PengaktifanKewangan::class)->aktifkanBidaan($this->cycle->id, $this->owner->id, $this->activity->id, $revision, $reason);
    }

    private function activationDenied(callable $operation, int $status): void
    {
        try {
            $operation();
            $this->fail('Expected activation to be denied.');
        } catch (HttpException $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertSame(404, $status);
        }
    }

    private function activationAuditFailure(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION activation_test_audit_failure() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN RAISE EXCEPTION 'Activation audit unavailable'; END;
$$;
CREATE TRIGGER activation_test_audit_failure BEFORE INSERT ON rekod_audit
FOR EACH ROW EXECUTE FUNCTION activation_test_audit_failure();
SQL);
    }

    public function test_payroll_activation_is_atomic_and_preserves_the_three_os_identities(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activationBidFixture();
        foreach (PengaktifanKewangan::PAYROLL_OS as $code) {
            $os = RujukanOs::create(['kod_objek' => $code, 'butiran_perbelanjaan' => 'Payroll '.$code]);
            PemetaanOs::create([
                'aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $os->id,
                'singkatan_sumber' => 'Fixture', 'butiran_asal' => 'Payroll '.$code, 'status_sumber' => 'Aktif',
            ]);
            TetapanAksesPtj::create([
                'kategori_ptj' => 'PPD', 'aktiviti_kewangan_id' => $this->activity->id,
                'rujukan_os_id' => $os->id, 'dibenarkan' => $code !== '13000',
            ]);
        }

        $service = app(PengaktifanKewangan::class);
        $this->activationDenied(fn () => $service->aktifkanGaji($bid->id, 1), 403);
        $this->assertDatabaseCount('anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
        $this->assertSame(1, $bid->fresh()->semakan);

        TetapanAksesPtj::where('rujukan_os_id', $os->id)->update(['dibenarkan' => true]);
        // The explicitly PTJ-wide payroll officer remains governed by the PTJ settings.
        TetapanAksesTempatBertugas::create(['tempat_bertugas_id' => $this->workplace->id,
            'aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $os->id, 'dibenarkan' => false]);
        $service->aktifkanGaji($bid->id, 1);
        $this->assertSame(3, $bid->anggaran()->where('diaktifkan', true)->count());
        $this->assertDatabaseCount('rekod_audit', 3);
        $this->assertSame(4, $bid->fresh()->semakan);

        $service->aktifkanGaji($bid->id, 4);
        $this->assertDatabaseCount('anggaran', 3);
        $this->assertDatabaseCount('rekod_audit', 3);
    }

    public function test_payroll_override_prompts_for_reason_and_preserves_audit_on_save(): void
    {
        $this->owner->update(['kategori' => 'JPNT']);
        $this->activationAssign(Peranan::Superadmin);
        $this->activationSession();
        $bid = $this->activationBidFixture();
        foreach (PengaktifanKewangan::PAYROLL_OS as $code) {
            $os = RujukanOs::create(['kod_objek' => $code, 'butiran_perbelanjaan' => 'Payroll '.$code]);
            PemetaanOs::create([
                'aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $os->id,
                'singkatan_sumber' => 'Fixture', 'butiran_asal' => 'Payroll '.$code, 'status_sumber' => 'Aktif',
            ]);
        }
        app(PengaktifanKewangan::class)->aktifkanGaji($bid->id, 1, 'Activate UAT payroll fixtures.');
        $get = route('gaji.permanent', $bid->id);
        $open = route('gaji.permanent-open', $bid->id);
        $save = route('gaji.draft-update', $bid->id);
        $reason = 'Sahkan pengiraan Gaji dan Emolumen dalam UAT.';
        $environment = app()->environment();
        app()->instance('env', 'local');
        try {
            $this->get($get.'?reason=Ignored')->assertOk()->assertSee('Alasan pintasan Superadmin')
                ->assertDontSee('data-gaji-preview', false);
            $this->postJson($open, ['reason' => $reason])->assertStatus(419);
            $csrf = str_repeat('a', 40);
            $this->withSession(['_token' => $csrf])->withHeader('X-CSRF-TOKEN', $csrf)
                ->withCookie(session()->getName(), session()->getId());
            $this->postJson($open, ['reason' => '  '])->assertUnprocessable()->assertJsonValidationErrors('reason');
            $this->postJson($open, ['reason' => $reason])->assertOk()->assertSee('data-gaji-preview', false)
                ->assertSee('data-payroll-reason="'.$reason.'"', false)
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->assertDatabaseCount('draf_gaji_emolumen', 0);
            $opened = RekodAudit::where('tindakan', 'payroll.draft_opened_override')->sole();
            $this->assertEquals($this->operator->id, $opened->pelaku_id);
            $this->assertSame($reason, $opened->alasan);
            $draft = ['jik' => [], 'wizard' => [], 'ketua' => null];
            $this->putJson($save, ['revision' => 0, 'draft' => $draft])
                ->assertUnprocessable()->assertJsonValidationErrors('reason');
            $this->putJson($save, ['revision' => 0, 'draft' => $draft, 'reason' => $reason])
                ->assertOk()->assertJsonPath('revision', 1);
            $audit = RekodAudit::where('tindakan', 'payroll.draft_saved')->sole();
            $this->assertEquals($this->operator->id, $audit->pelaku_id);
            $this->assertSame($reason, $audit->alasan);
        } finally {
            app()->instance('env', $environment);
        }
    }

    public function test_ppd_payroll_summary_saves_order_and_reopens_scoped_drafts(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activationBidFixture();
        foreach (PengaktifanKewangan::PAYROLL_OS as $code) {
            $os = RujukanOs::create(['kod_objek' => $code, 'butiran_perbelanjaan' => 'Payroll '.$code]);
            PemetaanOs::create([
                'aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => $os->id,
                'singkatan_sumber' => 'Fixture', 'butiran_asal' => 'Payroll '.$code, 'status_sumber' => 'Aktif',
            ]);
            TetapanAksesPtj::create([
                'kategori_ptj' => 'PPD', 'aktiviti_kewangan_id' => $this->activity->id,
                'rujukan_os_id' => $os->id, 'dibenarkan' => true,
            ]);
        }
        app(PengaktifanKewangan::class)->aktifkanGaji($bid->id, 1);

        $one = TempatBertugas::create(['ptj_id' => $this->owner->id, 'nama' => 'Sekolah A', 'jenis' => 'sekolah_non_ptj']);
        $two = TempatBertugas::create(['ptj_id' => $this->owner->id, 'nama' => 'Sekolah B', 'jenis' => 'sekolah_non_ptj']);
        $jikId = (string) \Illuminate\Support\Str::uuid();
        $draft = [
            'jik' => [['AKAUNTAN', '2', '1', $jikId]],
            'wizard' => [
                ['position' => 'AKAUNTAN', 'vacant' => false, 'fields' => ['Pegawai A', '5000', 'WA10', '4', null, null, null, null], 'other' => [], 'jikId' => $jikId],
                ['position' => 'AKAUNTAN', 'vacant' => true, 'fields' => array_fill(0, 8, null), 'other' => [], 'jikId' => $jikId],
            ],
            'ketua' => null,
        ];
        $snapshot = ['included' => [(string) $two->id, (string) $one->id], 'workplaces' => [$one->id => $draft]];
        $url = route('gaji.draft-update', $bid->id);

        $this->putJson($url, ['revision' => 0, 'snapshot' => $snapshot])->assertOk()->assertJsonPath('revision', 1);
        $this->putJson($url, ['revision' => 0, 'snapshot' => $snapshot])->assertOk()->assertJsonPath('revision', 1);
        $this->putJson($url, ['revision' => 0, 'snapshot' => ['included' => [], 'workplaces' => []]])->assertConflict();
        $this->putJson($url, ['revision' => 1, 'snapshot' => ['included' => ['office'], 'workplaces' => []]])->assertForbidden();
        $service = app(\App\Services\DrafGajiEmolumen::class);
        $saved = $service->bukaRumusan($bid->id);
        $this->assertSame($snapshot, $saved['draft']);
        $this->assertSame([
            'os11000' => '82290.00', 'os12000' => null, 'os13000' => null,
        ], $saved['totals'][$one->id]);
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $environment = app()->environment();
            app()->instance('env', 'local');
            try {
                $page = $this->get(route('gaji.permanent', $bid->id))->assertOk();
                $directory = storage_path('app/ui-qa');
                if (! is_dir($directory)) {
                    mkdir($directory, 0775, true);
                }
                $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 3600).'"', $page->getContent());
                file_put_contents($directory.'/payroll-permanent.html',
                    str_replace('http://localhost', 'http://127.0.0.1:4173', $html));
                foreach (['abm.js', 'abm.css', 'abm-money.js', 'anggaran-grid.css', 'gaji-calculation.js', 'gaji-preview.js'] as $asset) {
                    copy(public_path($asset), $directory.'/'.$asset);
                }
            } finally {
                app()->instance('env', $environment);
            }
        }
        $this->assertDatabaseCount('hasil_gaji_anggaran', 3);
        $this->assertDatabaseMissing('hasil_gaji_anggaran', ['semakan_draf' => 1, 'amaun' => '82290.00']);
        $this->assertStringNotContainsString('AKAUNTAN', DB::table('draf_gaji_emolumen')->value('payload'));

        $this->putJson($url, ['revision' => 1, 'snapshot' => [
            'included' => [(string) $two->id], 'workplaces' => [],
        ]])->assertOk()->assertJsonPath('revision', 2);
        $this->getJson(route('gaji.draft-show', ['bid' => $bid->id, 'tempat_bertugas_id' => $one->id]))
            ->assertOk()->assertJsonPath('draft.jik.0.0', 'AKAUNTAN')->assertJsonPath('totals.os11000', '82290.00');
        $this->assertArrayNotHasKey($one->id, $service->bukaRumusan($bid->id)['totals']);
        $this->assertDatabaseCount('hasil_gaji_anggaran', 3);
        $this->assertDatabaseMissing('hasil_gaji_anggaran', ['semakan_draf' => 1]);
        $this->assertDatabaseHas('hasil_gaji_anggaran', ['semakan_draf' => 2, 'amaun' => null]);
        $this->getJson(route('gaji.draft-show', ['bid' => $bid->id, 'tempat_bertugas_id' => $this->workplace->id]))
            ->assertForbidden();
        $this->putJson($url, ['revision' => 2, 'snapshot' => [
            'included' => [(string) $one->id], 'workplaces' => [],
        ]])->assertOk()->assertJsonPath('revision', 3);
        $this->assertDatabaseHas('hasil_gaji_anggaran', ['semakan_draf' => 3, 'amaun' => '82290.00']);
        $visible = $bid->anggaran()->pluck('rujukan_os_id')->all();
        $readiness = app(\App\Services\KesediaanPenghantaran::class)->semak($bid, $visible);
        $this->assertFalse($readiness['ready']);
        $this->assertCount(3, $readiness['rows']);
        $this->assertCount(1, array_filter($readiness['rows'], fn ($row) => $row['issue'] === null));
        $this->get(route('bids.show', $bid->id))->assertOk()->assertSee('Kesediaan Penghantaran');
        $this->assertDatabaseCount('hasil_gaji_anggaran', 3);
        $this->assertSame(3, RekodAudit::where('tindakan', 'payroll.draft_saved')->count());

        $submit = route('bids.submit', $bid->id);
        $expected = ['semakan' => $bid->fresh()->semakan, 'semakan_gaji' => 3];
        $this->postJson($submit, $expected)->assertUnprocessable();
        $this->assertDatabaseCount('penghantaran_bidaan', 0);
        $this->owner->forceFill(['daerah' => 'Kemaman'])->save();
        $draft['wizard'][0]['fields'][6] = '100';
        $draft['wizard'][1]['fields'][6] = '100';
        $this->putJson($url, ['revision' => 3, 'snapshot' => [
            'included' => [(string) $one->id], 'workplaces' => [$one->id => $draft],
        ]])->assertOk()->assertJsonPath('revision', 4);
        $this->postJson($submit, $expected)->assertConflict();
        $expected['semakan_gaji'] = 4;
        $this->postJson($submit, $expected)->assertCreated()->assertJsonPath('versi', 1);
        $this->assertSame(StatusBidaan::DalamSemakan, $bid->fresh()->status);
        $this->postJson($submit, $expected)->assertConflict();
        $this->assertDatabaseCount('penghantaran_bidaan', 1);
        $snapshot = json_decode(\Illuminate\Support\Facades\Crypt::decryptString(
            DB::table('penghantaran_bidaan')->value('snapshot'),
        ), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(4, $snapshot['gaji']['revision']);
        $this->assertSame([(string) $one->id], $snapshot['gaji']['included']);
        $this->get(route('reviews.show', $bid->id))->assertForbidden();
        $this->activationAssign(Peranan::Superadmin);
        $this->activationSession();
        $this->get(route('reviews.index'))->assertOk()->assertSee($this->activity->nama);
        $this->get(route('reviews.show', $bid->id))->assertOk()->assertSee('Versi 1');
        $this->operator->penugasanPeranan()->where('peranan', Peranan::Superadmin)->delete();
        $this->activationAssign(Peranan::PenyeliaBidaan);
        $this->activationSession();
        $this->get(route('reviews.index'))->assertOk()->assertSee($this->activity->nama);
        $this->get(route('reviews.show', $bid->id))->assertOk()->assertSee('Versi 1')->assertSee('RM 82,290.00');
        $this->get(route('reviews.show', ['bid' => $bid->id, 'anggaran' => $snapshot['anggaran'][0]['id']]))
            ->assertOk()->assertSee('Pegawai A')->assertSee('AKAUNTAN');
    }

    public function test_unused_os_can_be_deactivated_and_reactivated(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activationBidFixture();
        $service = app(PengaktifanKewangan::class);
        $estimate = $service->aktifkanOs($bid->id, $this->os->id, 1);
        $params = [$bid->id, $this->os->id];
        $this->get(route('bids.show', $bid->id))->assertOk()->assertSee('Nyahaktifkan OS');
        $this->get(route('bids.os-deactivate-form', $params))->assertOk()->assertSee('Nyahaktifkan OS');
        $this->postJson(route('bids.os-deactivate', $params), ['semakan' => 1])->assertConflict();
        $this->postJson(route('bids.os-deactivate', $params), ['semakan' => 2])->assertNoContent();

        $this->assertFalse($estimate->fresh()->diaktifkan);
        $this->assertSame([], app(\App\Services\KesediaanPenghantaran::class)->semak($bid->fresh(), [$this->os->id])['rows']);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'estimate.deactivated']);
        $this->assertSame($estimate->id, $service->aktifkanOs($bid->id, $this->os->id, 3)->id);
        $this->assertTrue($estimate->fresh()->diaktifkan);
    }

    public function test_bid_activation_persists_canonical_identity_and_actual_role_audit(): void
    {
        $bid = $this->activateFixtureBid();
        $this->assertTrue($bid->diaktifkan);
        $this->assertSame(StatusBidaan::DalamPenyediaan, $bid->status);
        $this->assertSame(1, $bid->semakan);
        $audit = RekodAudit::sole();
        $this->assertSame($this->operator->id, $audit->pelaku_id);
        $this->assertSame(Peranan::PenyediaBidaan, $audit->peranan);
        $this->assertSame($this->owner->id, $audit->ptj_id);
        $this->assertSame($this->activity->id, $audit->aktiviti_kewangan_id);
        $this->assertSame($this->cycle->id, $audit->kitaran_id);
        $this->assertSame('bid.activated', $audit->tindakan);
        $this->assertSame(['exists' => false], $audit->sebelum);
        $this->assertSame(false, $audit->selepas['pintasan']['kebenaran_pusat']);
        $this->assertSame(false, $audit->selepas['pintasan']['fasa']);
        $this->assertDatabaseCount('anggaran', 0);
    }

    public function test_current_retry_is_idempotent_and_stale_creation_cannot_duplicate_bid(): void
    {
        $bid = $this->activateFixtureBid();
        $again = $this->activateFixtureBid(1);
        $this->assertSame($bid->id, $again->id);
        $this->activationDenied(fn () => $this->activateFixtureBid(0), 409);
        $this->assertDatabaseCount('bidaan', 1);
        $this->assertDatabaseCount('rekod_audit', 1);
    }

    public function test_distinct_roles_do_not_acquire_each_others_activation_rights(): void
    {
        $bid = $this->activateFixtureBid();
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 403);
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $this->activationDenied(fn () => $this->activateFixtureBid(1), 403);
        $os = app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1);
        $this->assertTrue($os->diaktifkan);
        $this->assertSame(Peranan::PenyediaAnggaran, RekodAudit::orderByDesc('id')->first()->peranan);
    }

    public function test_multiple_roles_can_activate_both_entities_with_separate_audits(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activateFixtureBid();
        $os = app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1);
        $this->assertSame($bid->id, $os->bidaan_id);
        $this->assertSame($this->owner->id, $os->ptj_id);
        $this->assertSame(1, $os->semakan);
        $this->assertSame(2, $bid->fresh()->semakan);
        $audit = RekodAudit::orderByDesc('id')->first();
        $this->assertSame('estimate.activated', $audit->tindakan);
        $this->assertSame($os->id, $audit->selepas['anggaran']['id']);
        $this->assertDatabaseCount('rekod_audit', 2);
        $this->assertDatabaseCount('butiran_anggaran', 0);
        $this->assertDatabaseCount('hasil_pengiraan', 0);
        $same = app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 2);
        $this->assertSame($os->id, $same->id);
        $this->assertDatabaseCount('rekod_audit', 2);
    }

    #[DataProvider('nonPreparerRoles')]
    public function test_reviewers_and_monitor_cannot_activate_financial_records(Peranan $role): void
    {
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign($role);
        $bid = $this->activationBidFixture();
        $this->activationDenied(fn () => $this->activateFixtureBid(1), 403);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 403);
        $this->assertDatabaseCount('anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public static function nonPreparerRoles(): array
    {
        return [[Peranan::KetuaBidaan], [Peranan::PenyeliaBidaan], [Peranan::PemantauBidaan]];
    }

    public function test_roles_are_exact_tuples_and_cannot_be_cross_combined(): void
    {
        $otherPtj = Ptj::create(['kod_ptj' => 'ACT-002', 'nama' => 'Other fixture', 'kategori' => 'PPD']);
        $otherActivity = AktivitiKewangan::create(['nama' => 'Other fixture']);
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::PenyediaBidaan, $this->owner->id, $otherActivity->id);
        $this->activationAssign(Peranan::PenyediaBidaan, $otherPtj->id, $this->activity->id);
        $this->activationDenied(fn () => $this->activateFixtureBid(), 403);
        $this->assertDatabaseCount('bidaan', 0);
    }

    public function test_central_parent_and_os_permissions_are_rechecked_after_prior_reads(): void
    {
        $bid = $this->activateFixtureBid();
        $this->activationAssign(Peranan::PenyediaAnggaran);
        TetapanAksesPtj::where('rujukan_os_id', $this->os->id)->update(['dibenarkan' => false]);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 403);
        TetapanAksesPtj::where('rujukan_os_id', $this->os->id)->update(['dibenarkan' => true]);
        TetapanAksesPtj::whereNull('rujukan_os_id')->update(['dibenarkan' => false]);
        $this->activationDenied(fn () => $this->activateFixtureBid(1), 403);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 403);
        $this->assertDatabaseCount('anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 1);
    }

    public function test_unconfigured_os_is_not_implicitly_enabled_by_activity_permission(): void
    {
        $bid = $this->activateFixtureBid();
        $this->activationAssign(Peranan::PenyediaAnggaran);
        TetapanAksesPtj::where('rujukan_os_id', $this->os->id)->delete();
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 403);
        $this->assertDatabaseCount('anggaran', 0);
    }

    public function test_closed_out_of_date_or_nonmatching_phase_does_not_allow_ordinary_activation(): void
    {
        $this->phase->forceFill(['dibuka' => false])->save();
        $this->activationDenied(fn () => $this->activateFixtureBid(), 403);
        $this->phase->forceFill(['dibuka' => true, 'tarikh_tamat' => '2028-05-14'])->save();
        $this->activationDenied(fn () => $this->activateFixtureBid(), 403);
        $this->phase->forceFill(['tarikh_tamat' => '2028-05-31'])->save();
        $this->phase->skop()->delete();
        $this->activationDenied(fn () => $this->activateFixtureBid(), 403);
        $this->assertDatabaseCount('bidaan', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_os_requires_active_bid_and_current_parent_revision(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activationBidFixture(false);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 0), 409);
        $bid = $this->activateFixtureBid();
        $os = app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 409);
        $this->assertSame(2, $bid->fresh()->semakan);
        $this->assertSame($os->id, $bid->anggaran()->sole()->id);
    }

    #[DataProvider('protectedStatuses')]
    public function test_initial_activation_never_mutates_submitted_returned_or_finalised_states(StatusBidaan $status): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activationBidFixture(true, $status);
        $this->activationDenied(fn () => $this->activateFixtureBid(1), 409);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 409);
        $this->assertSame($status, $bid->fresh()->status);
        $this->assertDatabaseCount('rekod_audit', 0);
        $this->assertDatabaseCount('anggaran', 0);
    }

    public static function protectedStatuses(): array
    {
        return [[StatusBidaan::DalamSemakan], [StatusBidaan::Dikembalikan], [StatusBidaan::Muktamad]];
    }

    public function test_own_workplace_preparer_uses_registered_assignment_not_another_workplace(): void
    {
        $bid = $this->activationBidFixture();
        $this->operator->penugasanPeranan()->delete();
        $other = TempatBertugas::create(['ptj_id' => $this->owner->id, 'nama' => 'Other sector', 'jenis' => 'sektor']);
        $this->activationAssign(Peranan::PenyediaAnggaran, workplace: $other->id);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 403);
        $this->activationAssign(Peranan::PenyediaAnggaran, workplace: $this->workplace->id);
        $os = app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1);
        $this->assertTrue($os->diaktifkan);
        $this->assertDatabaseCount('butiran_anggaran', 0);
    }

    public function test_superadmin_override_requires_reason_and_preserves_actual_actor_and_scope(): void
    {
        $this->operator->penugasanPeranan()->delete();
        $adminPtj = Ptj::create(['kod_ptj' => 'ACT-ADMIN', 'nama' => 'Admin PTJ', 'kategori' => 'JPNT']);
        $adminWorkplace = TempatBertugas::create(['ptj_id' => $adminPtj->id, 'nama' => 'Admin sector', 'jenis' => 'sektor']);
        $this->operator->forceFill(['ptj_id' => $adminPtj->id, 'tempat_bertugas_id' => $adminWorkplace->id])->save();
        $this->activationAssign(Peranan::Superadmin);
        $this->activationSession();

        $activation = app(\App\Services\RuangBidaPeruntukan::class)->activation(
            $this->operator, $this->cycle->id, $this->owner->id, $this->activity->id, null,
        );
        $this->assertTrue($activation['allowed']);
        $this->phase->forceFill(['dibuka' => false])->save();
        TetapanAksesPtj::query()->update(['dibenarkan' => false]);
        try {
            $this->activateFixtureBid();
            $this->fail('Unreasoned override allowed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }
        $bid = $this->activateFixtureBid(0, 'Ujian pentadbiran yang dibenarkan.');
        $os = app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1, 'Ujian pentadbiran OS.');
        foreach (RekodAudit::all() as $audit) {
            $this->assertSame($this->operator->id, $audit->pelaku_id);
            $this->assertSame(Peranan::Superadmin, $audit->peranan);
            $this->assertSame(true, $audit->selepas['pintasan']['kebenaran_pusat']);
            $this->assertSame(true, $audit->selepas['pintasan']['fasa']);
            $this->assertNotEmpty($audit->alasan);
        }
        $this->assertTrue($os->diaktifkan);
    }

    public function test_even_superadmin_cannot_activate_excluded_or_unmapped_catalogue_os(): void
    {
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::Superadmin);
        $bid = $this->activationBidFixture();
        $this->os->update(['dikecualikan' => true]);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1, 'Semak katalog.'), 404);
        $this->os->update(['dikecualikan' => false]);
        PemetaanOs::query()->delete();
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1, 'Semak pemetaan.'), 404);
        $this->assertDatabaseCount('anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    #[DataProvider('invalidSessions')]
    public function test_service_denies_expired_revoked_or_invalid_authenticated_sessions(string $fault): void
    {
        match ($fault) {
            'idle' => session()->put('abm_last_activity', now()->timestamp - 1800),
            'absolute' => session()->put('abm_authenticated_at', now()->timestamp - 28800),
            'missing' => session()->forget('abm_authenticated_at'),
            'future' => session()->put('abm_last_activity', now()->timestamp + 1),
            'revoked' => $this->operator->increment('access_revision'),
            'inactive' => $this->operator->forceFill(['is_active' => false])->save(),
            'subject' => $this->operator->forceFill(['google_subject' => null])->save(),
            'roles' => $this->operator->penugasanPeranan()->delete(),
        };
        $this->activationDenied(fn () => $this->activateFixtureBid(), 403);
        $this->assertDatabaseCount('bidaan', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public static function invalidSessions(): array
    {
        return array_map(fn ($fault) => [$fault], ['idle', 'absolute', 'missing', 'future', 'revoked', 'inactive', 'subject', 'roles']);
    }

    public function test_database_audit_failure_rolls_back_new_bid_activation(): void
    {
        $this->activationAuditFailure();
        try {
            $this->activateFixtureBid();
            $this->fail('Audit failure ignored.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', (string) $exception->getCode());
        }
        $this->assertDatabaseCount('bidaan', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_database_audit_failure_rolls_back_os_and_parent_revision(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activateFixtureBid();
        $this->activationAuditFailure();
        try {
            app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1);
            $this->fail('Audit failure ignored.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', (string) $exception->getCode());
        }
        $this->assertSame(1, $bid->fresh()->semakan);
        $this->assertTrue($bid->fresh()->diaktifkan);
        $this->assertDatabaseCount('anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 1);
    }

    public function test_reactivation_of_retained_source_data_is_deferred_without_changing_any_identity(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activationBidFixture();
        $os = Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $this->owner->id, 'rujukan_os_id' => $this->os->id]);
        $source = ButiranAnggaran::forceCreate(['anggaran_id' => $os->id, 'ptj_id' => $this->owner->id,
            'tempat_bertugas_id' => $this->workplace->id]);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 409);
        $this->assertFalse($os->fresh()->diaktifkan);
        $this->assertTrue($source->fresh()->anggaran->is($os));
        $this->assertSame(1, $bid->fresh()->semakan);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_superadmin_must_obey_protected_state_and_stale_revision_even_with_an_override_reason(): void
    {
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::Superadmin);
        $bid = $this->activationBidFixture(true, StatusBidaan::Muktamad);
        $this->activationDenied(fn () => $this->activateFixtureBid(1, 'Pentadbiran.'), 409);
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1, 'Pentadbiran.'), 409);
        $bid->forceFill(['status' => StatusBidaan::DalamPenyediaan])->save();
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 0, 'Pentadbiran.'), 409);
        $this->assertDatabaseCount('anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_closed_phase_is_rechecked_before_os_creation_after_bid_activation(): void
    {
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $bid = $this->activateFixtureBid();
        $this->phase->forceFill(['dibuka' => false])->save();
        $this->activationDenied(fn () => app(PengaktifanKewangan::class)->aktifkanOs($bid->id, $this->os->id, 1), 403);
        $this->assertSame(1, $bid->fresh()->semakan);
        $this->assertDatabaseCount('anggaran', 0);
        $this->assertDatabaseCount('rekod_audit', 1);
    }

    public function test_inactive_bid_with_existing_os_is_not_silently_repaired_by_activation(): void
    {
        $bid = $this->activationBidFixture(false);
        Anggaran::forceCreate(['bidaan_id' => $bid->id, 'ptj_id' => $this->owner->id, 'rujukan_os_id' => $this->os->id]);
        $this->activationDenied(fn () => $this->activateFixtureBid(), 409);
        $this->assertFalse($bid->fresh()->diaktifkan);
        $this->assertDatabaseCount('anggaran', 1);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_database_accepts_only_the_four_approved_workflow_statuses(): void
    {
        $bid = $this->activationBidFixture();
        $this->expectException(QueryException::class);
        DB::table('bidaan')->where('id', $bid->id)->update(['status' => 'diluluskan']);
    }
    public static function workplaceEligibilityCategories(): array
    {
        return ['JPNT sector' => ['JPNT', 'sektor'], 'PPD sector' => ['PPD', 'sektor'],
            'PPD non-PTJ school' => ['PPD', 'sekolah_non_ptj']];
    }

    #[DataProvider('workplaceEligibilityCategories')]
    public function test_workplace_eligibility_controls_reads_activation_and_live_draft_guard_without_changing_consolidation(string $category, string $workplaceKind): void
    {
        if ($category !== 'PPD') {
            $this->owner->update(['kategori' => $category]);
            TetapanAksesPtj::where('aktiviti_kewangan_id', $this->activity->id)->where('kategori_ptj', 'PPD')
                ->update(['kategori_ptj' => $category]);
        }
        $this->workplace->update(['jenis' => $workplaceKind]);
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::PenyediaAnggaran, workplace: $this->workplace->id);
        $this->activationSession();
        $bid = $this->activationBidFixture();
        $access = app(\App\Services\AksesPeruntukan::class);
        $service = app(PengaktifanKewangan::class);
        $this->assertTrue(app(\App\Services\RuangBidaPeruntukan::class)->canView($this->operator, $this->owner->id, $this->activity->id));
        $this->get(route('bids.show', $bid->id))->assertOk()->assertSee($this->os->butiran_perbelanjaan);
        $this->get(route('permissions.edit', ['tempat', $this->workplace->id]))->assertForbidden();
        $this->post(route('permissions.save', ['tempat', $this->workplace->id, $this->activity->id]), [])->assertForbidden();
        $restriction = TetapanAksesTempatBertugas::create([
            'tempat_bertugas_id' => $this->workplace->id, 'aktiviti_kewangan_id' => $this->activity->id,
            'rujukan_os_id' => $this->os->id, 'dibenarkan' => false,
        ]);
        $this->get(route('bids.show', $bid->id))->assertOk()->assertDontSee($this->os->butiran_perbelanjaan);
        $this->activationDenied(fn () => $service->aktifkanOs($bid->id, $this->os->id, 1), 403);
        $this->assertDatabaseCount('anggaran', 0);

        $other = TempatBertugas::create(['ptj_id' => $this->owner->id, 'nama' => 'Other sector', 'jenis' => 'sektor']);
        $this->operator->forceFill(['tempat_bertugas_id' => $other->id])->save();
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::PenyediaAnggaran, workplace: $other->id);
        $this->activationSession();
        $estimate = $service->aktifkanOs($bid->id, $this->os->id, 1);
        $this->assertDatabaseCount('anggaran', 1);
        $this->assertSame($bid->id, $estimate->bidaan_id);

        // The denied workplace cannot access an OS already activated by a sibling.
        $this->operator->forceFill(['tempat_bertugas_id' => $this->workplace->id])->save();
        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::PenyediaAnggaran, workplace: $this->workplace->id);
        $this->activationSession();
        $this->get(route('estimates.show', [$bid->id, $estimate->id]))->assertNotFound();
        $guard = app(\App\Services\KawalanPenyediaanKewangan::class);
        $this->activationDenied(fn () => DB::transaction(function () use ($guard, $bid) {
            $actor = $guard->actor();
            $guard->prepareLocks($bid->kitaran_id);
            $guard->authorise($actor, Peranan::PenyediaAnggaran, $bid->kitaran_id, $bid->ptj_id,
                $bid->aktiviti_kewangan_id, $this->os->id, null, $this->workplace->id);
        }), 403);

        // A bid coordinator retains consolidated visibility; that role does not
        // circumvent preparation restrictions for a mixed-role account.
        $this->activationAssign(Peranan::PenyediaBidaan);
        $this->activationSession();
        $this->get(route('bids.show', $bid->id))->assertOk()->assertSee($this->os->butiran_perbelanjaan);
        $this->activationDenied(fn () => $service->aktifkanOs($bid->id, $this->os->id, $bid->fresh()->semakan), 403);

        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::PenyediaAnggaran);
        $this->activationSession();
        $this->assertNull($access->tempatSkopPenyedia($this->operator, $this->owner->id, $this->activity->id));
        $this->get(route('bids.show', $bid->id))->assertOk()->assertSee($this->os->butiran_perbelanjaan);
        $this->assertSame($estimate->id, $service->aktifkanOs($bid->id, $this->os->id, $bid->fresh()->semakan)->id);
        $this->assertDatabaseCount('anggaran', 1);

        $this->operator->penugasanPeranan()->delete();
        $this->activationAssign(Peranan::PenyediaAnggaran, workplace: $this->workplace->id);
        $this->activationSession();
        $restriction->update(['dibenarkan' => true]);
        TetapanAksesTempatBertugas::create(['tempat_bertugas_id' => $this->workplace->id,
            'aktiviti_kewangan_id' => $this->activity->id, 'rujukan_os_id' => null, 'dibenarkan' => false]);
        $this->get(route('bids.show', $bid->id))->assertForbidden();
        $this->get(route('programs.index', $bid->id))->assertForbidden();
        $this->assertDatabaseCount('anggaran', 1);
    }

}
