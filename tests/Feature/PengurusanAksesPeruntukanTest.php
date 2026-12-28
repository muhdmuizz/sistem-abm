<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\RujukanOs;
use App\Models\TetapanAksesPtj;
use App\Models\TetapanAksesTempatBertugas;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Services\AksesPeruntukan;
use App\Services\JejakAudit;
use App\Services\PengurusanAksesPeruntukan;
use Database\Seeders\AktivitiPermissionDefaultSeeder;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\OsReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PengurusanAksesPeruntukanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private AktivitiKewangan $activity;
    private Ptj $ppd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([OrganisationalReferenceSeeder::class, OsReferenceSeeder::class, AktivitiPermissionDefaultSeeder::class]);
        $jpnt = Ptj::where('kategori', 'JPNT')->firstOrFail();
        $this->ppd = Ptj::where('kategori', 'PPD')->firstOrFail();
        $this->activity = AktivitiKewangan::where('nama', 'Pengurusan Pentadbiran Negeri')->sole();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_active' => true, 'ptj_id' => $jpnt->id, 'google_subject' => 'verified-admin'])->save();
        $this->admin->penugasanPeranan()->create(['peranan' => Peranan::Superadmin]);
        $this->admin->refresh();
        $this->actingAs($this->admin)->withSession(['abm_authenticated_at' => now()->timestamp,
            'abm_last_activity' => now()->timestamp, 'abm_access_revision' => $this->admin->access_revision]);
    }

    private function service(): PengurusanAksesPeruntukan { return app(PengurusanAksesPeruntukan::class); }

    private function state(string $kind, string $key, ?AktivitiKewangan $activity = null): array
    {
        return $this->service()->keadaan($this->service()->sasaran($kind, $key), $activity ?? $this->activity);
    }

    private function packet(string $kind, string $key, ?AktivitiKewangan $activity = null): array
    {
        $state = $this->state($kind, $key, $activity);
        $settings = [];
        foreach ($state['rows'] as $row) {
            $settings[$row['os']->id] = ['configured' => (int) $row['configured'], 'allowed' => (int) ($row['allowed'] === true)];
        }
        return ['revision' => $state['revision'], 'reason' => 'Pelarasan akses yang diluluskan.',
            'activity' => ['configured' => $kind === 'kategori' ? 1 : (int) $state['parent']['configured'],
                'allowed' => (int) ($state['parent']['allowed'] === true)], 'settings' => $settings];
    }

    private function url(string $kind, string $key, ?AktivitiKewangan $activity = null): string
    {
        return '/pentadbiran/aktiviti-kewangan/'.$kind.'/'.$key.'/aktiviti/'.($activity ?? $this->activity)->id;
    }

    public function test_category_save_is_attributed_and_enabling_parent_never_grants_unconfigured_os(): void
    {
        $input = $this->packet('kategori', 'ppd');
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $state = $this->state('kategori', 'ppd');
        $this->assertSame(0, $state['count']);
        $this->assertSame(27, TetapanAksesPtj::count());
        $this->assertSame(3, TetapanAksesPtj::whereNotNull('rujukan_os_id')->where('kategori_ptj','IPG')->count());
        $this->assertSame(0, TetapanAksesPtj::whereNotNull('rujukan_os_id')->where('kategori_ptj','<>','IPG')->count());
        $audit = RekodAudit::sole();
        $this->assertSame($this->admin->id, $audit->pelaku_id);
        $this->assertSame('access.category_permissions_updated', $audit->tindakan);
        $this->assertSame($this->activity->id, $audit->aktiviti_kewangan_id);
        $this->assertSame('Pelarasan akses yang diluluskan.', $audit->alasan);
    }

    public function test_category_changes_affect_inheritors_and_preserve_both_true_and_false_ptj_overrides(): void
    {
        $all = Ptj::where('kategori', 'PPD')->get();
        $os = $this->state('kategori', 'ppd')['rows']->first()['os'];
        foreach ([[$all[0], false], [$all[1], true]] as [$ptj, $value]) {
            TetapanAksesPtj::create(['ptj_id' => $ptj->id, 'aktiviti_kewangan_id' => $this->activity->id,
                'rujukan_os_id' => $os->id, 'dibenarkan' => $value]);
        }
        $input = $this->packet('kategori', 'ppd');
        $input['settings'][$os->id] = ['configured' => 1, 'allowed' => 1];
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $resolver = app(AksesPeruntukan::class);
        $this->assertFalse($resolver->bolehAksesOs($all[0]->id, $this->activity->id, $os->id));
        $this->assertTrue($resolver->bolehAksesOs($all[1]->id, $this->activity->id, $os->id));
        $this->assertTrue($resolver->bolehAksesOs($all[2]->id, $this->activity->id, $os->id));
        $this->assertSame(2, TetapanAksesPtj::whereNotNull('ptj_id')->count());
    }

    public function test_ptj_reset_restores_per_setting_inheritance_without_changing_another_ptj(): void
    {
        $os = $this->state('kategori', 'ppd')['rows']->first()['os'];
        $input = $this->packet('kategori', 'ppd');
        $input['settings'][$os->id] = ['configured' => 1, 'allowed' => 1];
        $this->service()->simpan('kategori', 'ppd', $this->activity->id, $input);
        $key = (string) $this->ppd->id;
        $input = $this->packet('ptj', $key);
        $input['settings'][$os->id] = ['configured' => 1, 'allowed' => 0];
        $input['ptj_id'] = Ptj::where('kategori', 'PPD')->whereKeyNot($this->ppd->id)->firstOrFail()->id;
        $this->post($this->url('ptj', $key), $input)->assertRedirect();
        $resolver = app(AksesPeruntukan::class);
        $this->assertFalse($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $this->assertTrue($resolver->bolehAksesOs($input['ptj_id'], $this->activity->id, $os->id));
        $input = $this->packet('ptj', $key);
        $input['settings'][$os->id]['configured'] = 0;
        $this->post($this->url('ptj', $key), $input)->assertRedirect();
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $this->assertSame(0, TetapanAksesPtj::whereNotNull('ptj_id')->count());
    }

    public function test_parent_disable_masks_but_preserves_os_configuration_and_unchanged_row_identity(): void
    {
        $os = $this->state('kategori', 'ppd')['rows']->first()['os'];
        $input = $this->packet('kategori', 'ppd');
        $input['settings'][$os->id] = ['configured' => 1, 'allowed' => 1];
        $this->service()->simpan('kategori', 'ppd', $this->activity->id, $input);
        $id = TetapanAksesPtj::where('kategori_ptj', 'PPD')->where('rujukan_os_id', $os->id)->sole()->id;
        $input = $this->packet('kategori', 'ppd');
        $input['activity']['allowed'] = 0;
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $resolver = app(AksesPeruntukan::class);
        $this->assertTrue($resolver->tetapanOs($this->ppd->id, $this->activity->id, $os->id));
        $this->assertFalse($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $this->assertSame($id, TetapanAksesPtj::where('kategori_ptj', 'PPD')->where('rujukan_os_id', $os->id)->sole()->id);
        $input = $this->packet('kategori', 'ppd'); $input['activity']['allowed'] = 1;
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
    }

    public function test_false_and_unconfigured_os_are_distinct_and_can_be_reset_without_new_defaults(): void
    {
        $os = $this->state('kategori', 'ppd')['rows']->first()['os'];
        $input = $this->packet('kategori', 'ppd');
        $input['settings'][$os->id] = ['configured' => 1, 'allowed' => 0];
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $this->assertFalse(app(AksesPeruntukan::class)->tetapanOs($this->ppd->id, $this->activity->id, $os->id));
        $input = $this->packet('kategori', 'ppd'); $input['settings'][$os->id]['configured'] = 0;
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $this->assertNull(app(AksesPeruntukan::class)->tetapanOs($this->ppd->id, $this->activity->id, $os->id));
    }

    public function test_same_code_os_variants_are_separate_permissions(): void
    {
        $rows = $this->state('kategori', 'ppd')['rows'];
        $group = $rows->groupBy(fn ($row) => $row['os']->kod_objek)->first(fn ($group) => $group->count() > 1)->values();
        $a = $group[0]['os']; $b = $group[1]['os'];
        $input = $this->packet('kategori', 'ppd');
        $input['settings'][$a->id] = ['configured' => 1, 'allowed' => 1];
        $input['settings'][$b->id] = ['configured' => 1, 'allowed' => 0];
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $resolver = app(AksesPeruntukan::class);
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $a->id));
        $this->assertFalse($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $b->id));
    }

    public function test_incomplete_excluded_unmapped_and_unknown_os_payloads_are_rejected_without_writes(): void
    {
        $excluded = RujukanOs::where('dikecualikan', true)->firstOrFail();
        $unmapped = RujukanOs::create(['kod_objek' => '99999', 'butiran_perbelanjaan' => 'Unmapped test reference', 'dikecualikan' => false]);
        $base = $this->packet('kategori', 'ppd');
        $missing = $base; array_pop($missing['settings']);
        $variants = [$missing];
        foreach ([$excluded->id, $unmapped->id, 999999] as $id) {
            $input = $base; $input['settings'][$id] = ['configured' => 1, 'allowed' => 1]; $variants[] = $input;
        }
        foreach ($variants as $input) { $this->post($this->url('kategori', 'ppd'), $input)->assertSessionHasErrors('settings'); }
        $this->assertSame(27, TetapanAksesPtj::count());
        $this->assertSame(0, RekodAudit::count());
    }

    public function test_stale_editor_conflicts_after_target_or_inherited_category_changes(): void
    {
        $stale = $this->packet('ptj', (string) $this->ppd->id);
        $input = $this->packet('kategori', 'ppd'); $input['activity']['allowed'] = 0;
        $this->post($this->url('kategori', 'ppd'), $input)->assertRedirect();
        $this->post($this->url('ptj', (string) $this->ppd->id), $stale)->assertConflict();
        $this->post($this->url('kategori', 'ppd'), $input)->assertConflict();
        $this->assertSame(1, RekodAudit::count());
        $this->assertSame(0, TetapanAksesPtj::whereNotNull('ptj_id')->count());
    }

    public function test_catalogue_change_also_conflicts_with_a_preloaded_editor(): void
    {
        $input = $this->packet('kategori', 'ppd');
        $os = $this->state('kategori', 'ppd')['rows']->first()['os'];
        $os->update(['dikecualikan' => true]);
        $this->post($this->url('kategori', 'ppd'), $input)->assertConflict();
        $this->assertSame(0, RekodAudit::count());
    }

    public function test_all_non_admin_roles_are_denied_both_dimensions_and_mutation_endpoints(): void
    {
        foreach (array_filter(Peranan::cases(), fn ($role) => $role !== Peranan::Superadmin) as $role) {
            $this->admin->penugasanPeranan()->delete();
            $tuple = ['peranan' => $role];
            if (in_array($role, [Peranan::KetuaBidaan, Peranan::PenyeliaBidaan, Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaAnggaran])) { $tuple['aktiviti_kewangan_id'] = $this->activity->id; }
            if (in_array($role, [Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaAnggaran])) { $tuple['ptj_id'] = $this->admin->ptj_id; }
            $this->admin->penugasanPeranan()->create($tuple);
            $this->get('/pentadbiran/aktiviti-kewangan')->assertForbidden();
            $this->get('/pentadbiran/aktiviti-kewangan/kategori/ppd')->assertForbidden();
            $this->get('/pentadbiran/aktiviti-kewangan/ptj/'.$this->ppd->id)->assertForbidden();
            $this->post($this->url('kategori', 'ppd'), [])->assertForbidden();
            $this->post($this->url('ptj', (string) $this->ppd->id), [])->assertForbidden();
        }
        $this->assertSame(0, RekodAudit::count());
    }

    public function test_service_rechecks_actor_role_and_session_revision_inside_mutation(): void
    {
        $packet = $this->packet('kategori', 'ppd');
        $this->admin->increment('access_revision');
        try {
            $this->service()->simpan('kategori', 'ppd', $this->activity->id, $packet);
            $this->fail('Revoked session was allowed.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->withSession(['abm_access_revision' => $this->admin->fresh()->access_revision]);
        $this->admin->penugasanPeranan()->delete();
        try {
            $this->service()->simpan('kategori', 'ppd', $this->activity->id, $packet);
            $this->fail('Revoked role was allowed.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(27, TetapanAksesPtj::count());
        $this->assertSame(0, RekodAudit::count());
    }

    public function test_audit_failure_rolls_back_activity_and_os_changes_together(): void
    {
        $input = $this->packet('kategori', 'ppd');
        $id = array_key_first($input['settings']);
        $input['activity']['allowed'] = 0; $input['settings'][$id] = ['configured' => 1, 'allowed' => 1];
        $this->mock(JejakAudit::class, fn ($mock) => $mock->shouldReceive('jalankan')->once()->andReturnUsing(function ($role, $operation) {
            $operation(); throw new RuntimeException('Audit unavailable.');
        }));
        try {
            $this->service()->simpan('kategori', 'ppd', $this->activity->id, $input);
            $this->fail('Audit failure was ignored.');
        } catch (RuntimeException $exception) { $this->assertSame('Audit unavailable.', $exception->getMessage()); }
        $resolver = app(AksesPeruntukan::class);
        $this->assertTrue($resolver->bolehAksesAktiviti($this->ppd->id, $this->activity->id));
        $this->assertNull($resolver->tetapanOs($this->ppd->id, $this->activity->id, $id));
        $this->assertSame(27, TetapanAksesPtj::count());
        $this->assertSame(0, RekodAudit::count());
    }

    public function test_missing_reason_or_invalid_boolean_does_not_change_permissions(): void
    {
        $input = $this->packet('kategori', 'ppd'); $input['reason'] = '';
        $this->post($this->url('kategori', 'ppd'), $input)->assertSessionHasErrors('reason');
        $input = $this->packet('kategori', 'ppd'); $input['activity']['allowed'] = 'anything';
        $this->post($this->url('kategori', 'ppd'), $input)->assertSessionHasErrors('activity.allowed');
        $this->assertSame(0, RekodAudit::count());
    }

    public function test_view_counts_match_the_read_resolver_for_category_and_ptj_state(): void
    {
        foreach (Ptj::whereIn('kategori', ['JPNT', 'PPD', 'SMK PTJ'])->get()->unique('kategori') as $ptj) {
            foreach (AktivitiKewangan::all() as $activity) {
                $state = $this->state('ptj', (string) $ptj->id, $activity);
                $resolver = app(AksesPeruntukan::class);
                $this->assertSame($resolver->bolehAksesAktiviti($ptj->id, $activity->id), $state['parent']['effective'] === true);
                foreach ($state['rows'] as $row) {
                    $this->assertSame($resolver->bolehAksesOs($ptj->id, $activity->id, $row['os']->id),
                        $state['parent']['effective'] === true && $row['effective'] === true);
                }
            }
        }
    }

    public function test_search_pagination_targets_exclusions_and_fixture_pages(): void
    {
        $list = $this->get('/pentadbiran/aktiviti-kewangan')->assertOk()->assertSee('70 PTJ')->assertSee('Tetapan Asas Kategori PTJ')->assertDontSee('Lalai Kategori PTJ');
        $this->get('/pentadbiran/aktiviti-kewangan?page=2')->assertOk()->assertSee('Halaman 2 daripada 3');
        $this->get('/pentadbiran/aktiviti-kewangan?q=41620101')->assertOk()->assertSee('1 PTJ');
        $category = $this->get('/pentadbiran/aktiviti-kewangan/kategori/ppd')->assertOk()->assertSee('Tetapan Asas Kategori — PPD')->assertDontSee('Lalai Kategori');
        $ptj = $this->get('/pentadbiran/aktiviti-kewangan/ptj/'.$this->ppd->id)->assertOk()->assertSee('Ikut Tetapan Kategori')->assertSee('Tetapan asas kategori:');
        foreach (RujukanOs::where('dikecualikan', true)->get() as $excluded) { $category->assertDontSee($excluded->butiran_perbelanjaan); }
        $this->get('/pentadbiran/aktiviti-kewangan/kategori/unknown')->assertNotFound();
        $this->get('/pentadbiran/aktiviti-kewangan/ptj/999999')->assertNotFound();
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa'); if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            foreach (['permissions' => $list, 'permissions-category' => $category, 'permissions-ptj' => $ptj] as $name => $response) {
                file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $response->getContent()));
            }
            foreach (['abm.css', 'abm.js', 'permissions.js', 'permissions.css'] as $asset) { copy(public_path($asset), $directory.'/'.$asset); }
        }
    }
    public function test_workplace_settings_narrow_ptj_inheritance_and_are_audited_without_changing_other_settings(): void
    {
        $place = TempatBertugas::create(['ptj_id' => $this->ppd->id, 'nama' => 'Sektor Ujian A', 'jenis' => 'sektor']);
        $other = TempatBertugas::create(['ptj_id' => $this->ppd->id, 'nama' => 'Sekolah Ujian B', 'jenis' => 'sekolah_non_ptj']);
        $key = (string) $place->id;
        $os = $this->state('kategori', 'ppd')['rows']->first()['os'];
        $category = $this->packet('kategori', 'ppd');
        $category['activity']['allowed'] = 1;
        $category['settings'][$os->id] = ['configured' => 1, 'allowed' => 1];
        $this->service()->simpan('kategori', 'ppd', $this->activity->id, $category);
        $resolver = app(AksesPeruntukan::class);
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id, $place->id));
        $ptjWithPlaces = $this->get(route('permissions.edit', ['ptj', $this->ppd->id]))->assertOk()->assertSee('Tetapan Tempat Bertugas')
            ->assertSee(route('permissions.edit', ['tempat', $place->id]), false);
        $hierarchy = $this->get(route('permissions.index'))->assertOk()
            ->assertSeeInOrder(['data-permission-category="jpnt"', 'data-permission-category="ppd"', 'data-permission-category="smk-ptj"'], false)
            ->assertSee(route('permissions.edit', ['tempat', $place->id]), false);
        $this->get(route('permissions.index', ['q' => $other->nama]))->assertOk()->assertSee('1 PTJ')
            ->assertSee($other->nama)->assertSee(route('permissions.edit', ['tempat', $other->id]), false)
            ->assertDontSee($place->nama);
        $page = $this->get(route('permissions.edit', ['tempat', $place->id]))->assertOk()
            ->assertSee('Tetapan PTJ:')->assertSee('tidak boleh melebihi kebenaran PTJ');
        $input = $this->packet('tempat', $key);
        $input['settings'][$os->id] = ['configured' => 1, 'allowed' => 0];
        $previous = TetapanAksesPtj::count();
        $this->post($this->url('tempat', $key), $input)->assertRedirect(route('permissions.edit', ['tempat', $place->id]));
        $this->assertSame($previous, TetapanAksesPtj::count());
        $this->assertFalse($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id, $place->id));
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id, $other->id));
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $audit = RekodAudit::where('tindakan', 'access.workplace_permissions_updated')->sole();
        $this->assertSame($place->id, $audit->tempat_bertugas_id);
        $this->assertSame($this->admin->id, $audit->pelaku_id);

        // Explicit allow at workplace cannot elevate an OS disabled at PTJ.
        $input = $this->packet('tempat', $key);
        $input['settings'][$os->id]['allowed'] = 1;
        $ptjInput = $this->packet('ptj', (string) $this->ppd->id);
        $ptjInput['settings'][$os->id] = ['configured' => 1, 'allowed' => 0];
        $this->service()->simpan('ptj', (string) $this->ppd->id, $this->activity->id, $ptjInput);
        $this->post($this->url('tempat', $key), $input)->assertConflict();
        $input = $this->packet('tempat', $key);
        $input['settings'][$os->id] = ['configured' => 1, 'allowed' => 1];
        $this->post($this->url('tempat', $key), $input)->assertRedirect();
        $this->assertFalse($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id, $place->id));
        $this->assertFalse($this->state('tempat', $key)['rows']->firstWhere('os.id', $os->id)['effective']);

        $ptjInput = $this->packet('ptj', (string) $this->ppd->id);
        $ptjInput['settings'][$os->id]['configured'] = 0;
        $this->service()->simpan('ptj', (string) $this->ppd->id, $this->activity->id, $ptjInput);
        $input = $this->packet('tempat', $key);
        $input['activity'] = ['configured' => 1, 'allowed' => 0];
        $this->service()->simpan('tempat', $key, $this->activity->id, $input);
        $this->assertFalse($resolver->bolehAksesAktiviti($this->ppd->id, $this->activity->id, $place->id));
        $this->assertTrue($resolver->bolehAksesAktiviti($this->ppd->id, $this->activity->id, $other->id));
        $this->assertTrue($resolver->tetapanTempat($place->id, $this->activity->id, $os->id));
        $input = $this->packet('tempat', $key);
        $input['activity']['configured'] = 0;
        $input['settings'][$os->id]['configured'] = 0;
        $this->post($this->url('tempat', $key), $input)->assertRedirect();
        $this->assertSame(0, TetapanAksesTempatBertugas::count());
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id, $place->id));
        $foreignPtj = Ptj::where('kategori', 'PPD')->whereKeyNot($this->ppd->id)->firstOrFail();
        $this->assertFalse($resolver->bolehAksesAktiviti($foreignPtj->id, $this->activity->id, $place->id));
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            file_put_contents($directory.'/permissions-workplace.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $page->getContent()));
            file_put_contents($directory.'/permissions-ptj-with-places.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $ptjWithPlaces->getContent()));
            file_put_contents($directory.'/permissions-hierarchy.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $hierarchy->getContent()));
        }
    }

    public function test_single_choice_forms_save_reset_and_reject_invalid_or_ambiguous_decisions(): void
    {
        $choicePacket = function (string $kind, string $key): array {
            $packet = $this->packet($kind, $key);
            $convert = fn ($setting) => ['choice' => $setting['configured']
                ? ($setting['allowed'] ? 'allow' : 'deny') : ($kind === 'kategori' ? 'unset' : 'inherit')];
            $packet['activity'] = $convert($packet['activity']);
            $packet['settings'] = array_map($convert, $packet['settings']);
            return $packet;
        };
        $category = $choicePacket('kategori', 'ppd');
        $os = $this->state('kategori', 'ppd')['rows']->first()['os'];
        $category['activity'] = ['choice' => 'allow'];
        $category['settings'][$os->id] = ['choice' => 'allow'];
        $this->post($this->url('kategori', 'ppd'), $category)->assertRedirect();
        $resolver = app(AksesPeruntukan::class);
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $key = (string) $this->ppd->id;
        $ptj = $choicePacket('ptj', $key);
        $ptj['settings'][$os->id] = ['choice' => 'deny'];
        $this->post($this->url('ptj', $key), $ptj)->assertRedirect();
        $this->assertFalse($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $ptj = $choicePacket('ptj', $key);
        $ptj['settings'][$os->id] = ['choice' => 'inherit'];
        $this->post($this->url('ptj', $key), $ptj)->assertRedirect();
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $this->assertSame(0, TetapanAksesPtj::whereNotNull('ptj_id')->count());

        $place = TempatBertugas::create(['ptj_id' => $this->ppd->id, 'nama' => 'Sektor Ujian Pilihan', 'jenis' => 'sektor']);
        $placeKey = (string) $place->id;
        $workplace = $choicePacket('tempat', $placeKey);
        $workplace['settings'][$os->id] = ['choice' => 'deny'];
        $this->post($this->url('tempat', $placeKey), $workplace)->assertRedirect();
        $this->assertFalse($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id, $place->id));
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
        $workplace = $choicePacket('tempat', $placeKey);
        $workplace['settings'][$os->id] = ['choice' => 'inherit'];
        $this->post($this->url('tempat', $placeKey), $workplace)->assertRedirect();
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id, $place->id));
        $this->assertDatabaseCount('tetapan_akses_tempat_bertugas', 0);

        $auditCount = RekodAudit::count();
        $bad = $choicePacket('ptj', $key);
        $bad['settings'][$os->id] = ['choice' => 'grant'];
        $this->postJson($this->url('ptj', $key), $bad)->assertUnprocessable()->assertJsonValidationErrors('settings.'.$os->id);
        $bad['settings'][$os->id] = ['choice' => 'deny', 'configured' => 1, 'allowed' => 1];
        $this->postJson($this->url('ptj', $key), $bad)->assertUnprocessable()->assertJsonValidationErrors('settings.'.$os->id);
        $bad = $choicePacket('kategori', 'ppd');
        $bad['activity'] = ['choice' => 'inherit'];
        $this->postJson($this->url('kategori', 'ppd'), $bad)->assertUnprocessable()->assertJsonValidationErrors('activity');
        $this->assertSame($auditCount, RekodAudit::count());
        $this->assertTrue($resolver->bolehAksesOs($this->ppd->id, $this->activity->id, $os->id));
    }


    public function test_jds_permissions_hierarchy_ipg_search_and_conflict_recovery(): void
    {
        $this->seed(TempatBertugasReferenceSeeder::class);
        $parent = Ptj::where('kod_ptj', \App\Services\RujukanIpg::PARENT_PPD_CODE)->sole();
        $campus = $parent->tempatBertugas()->where('jenis', 'ipg')->sole();
        $full = $this->get(route('permissions.index'))->assertOk()->assertSee('69 PTJ');
        $search = $this->get(route('permissions.index', ['q' => 'IPG Kampus']))->assertOk()
            ->assertSee($parent->nama)->assertSee($campus->nama)->assertSee('data-permission-match', false);
        $empty = $this->get(route('permissions.index', ['q' => 'no-synthetic-matching-result']))->assertOk()
            ->assertSee('Tiada PTJ atau Tempat Bertugas ditemui.')->assertDontSee('Halaman 1 daripada 1');
        $ipg = $this->get(route('permissions.edit', ['tempat', $campus->id]))->assertOk()
            ->assertSee('Pendidikan Awal')->assertDontSee('Pengurusan Pentadbiran Negeri');
        $this->assertCount(3, $this->state('tempat', (string) $campus->id,
            AktivitiKewangan::where('nama_kanonik', 'Pendidikan Awal')->sole())['rows']);

        $stale = $this->packet('kategori', 'ppd');
        $changed = $stale;
        $osId = array_key_first($changed['settings']);
        $changed['settings'][$osId] = ['configured' => 1, 'allowed' => 1];
        $this->service()->simpan('kategori', 'ppd', $this->activity->id, $changed);
        $current = $this->state('kategori', 'ppd');
        $auditCount = RekodAudit::count();
        $stale['reason'] = 'Draf belum disimpan untuk ujian konflik';
        $conflict = $this->post($this->url('kategori', 'ppd'), $stale)->assertConflict()
            ->assertSee('Tetapan belum disimpan.')->assertSee('Muat semula tetapan')
            ->assertSee('data-permission-conflict="yes"', false)->assertSee($stale['reason'])
            ->assertSee($stale['revision']);
        $this->assertSame($auditCount, RekodAudit::count());
        $this->assertSame($current['revision'], $this->state('kategori', 'ppd')['revision']);
        $this->assertNotSame($current['revision'], $stale['revision']);

        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (!is_dir($directory)) { mkdir($directory, 0775, true); }
            foreach (['permissions-index-full' => $full, 'permissions-search-ipg' => $search,
                'permissions-empty' => $empty, 'permissions-ipg' => $ipg, 'permissions-conflict' => $conflict] as $name => $page) {
                file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $page->getContent()));
            }
        }
    }
}
