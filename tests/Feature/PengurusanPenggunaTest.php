<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\AktivitiKewangan;
use App\Models\PenugasanPeranan;
use App\Models\Ptj;
use App\Models\RekodAudit;
use App\Models\TempatBertugas;
use App\Models\User;
use App\Services\JejakAudit;
use App\Services\PengurusanPengguna;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class PengurusanPenggunaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Ptj $jpnt;
    private TempatBertugas $place;
    private AktivitiKewangan $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([OrganisationalReferenceSeeder::class, TempatBertugasReferenceSeeder::class]);
        $this->jpnt = Ptj::where('kategori', 'JPNT')->firstOrFail();
        $this->place = TempatBertugas::where('ptj_id', $this->jpnt->id)->where('nama', 'Sektor Pengurusan')->firstOrFail();
        $this->activity = AktivitiKewangan::firstOrFail();
        $this->admin = $this->registeredUser(Peranan::Superadmin);
        $this->authenticated($this->admin);
    }

    private function registeredUser(Peranan $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'ptj_id' => $this->jpnt->id,
            'tempat_bertugas_id' => $this->place->id, 'google_subject' => 'google-'.$user->id])->save();
        $tuple = ['peranan' => $role];
        if (in_array($role, [Peranan::KetuaBidaan, Peranan::PenyeliaBidaan, Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaAnggaran])) {
            $tuple['aktiviti_kewangan_id'] = $this->activity->id;
        }
        if (in_array($role, [Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaAnggaran])) { $tuple['ptj_id'] = $this->jpnt->id; }
        $user->penugasanPeranan()->create($tuple);
        return $user->fresh();
    }

    private function authenticated(User $user, ?int $revision = null): void
    {
        $this->actingAs($user)->withSession([
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp,
            'abm_access_revision' => $revision ?? $user->access_revision,
        ]);
    }

    private function registrationInput(array $replace = []): array
    {
        return array_replace([
            'name' => 'Pegawai Baharu', 'email' => 'new@example.test', 'is_active' => '1',
            'ptj_id' => $this->jpnt->id, 'tempat_bertugas_id' => $this->place->id,
            'roles' => ['penyedia_anggaran' => ['enabled' => '1', 'rows' => [[
                'selected' => '1', 'ptj_id' => $this->jpnt->id, 'aktiviti_kewangan_id' => $this->activity->id,
                'tempat_bertugas_id' => $this->place->id,
            ]]]],
            'reason' => 'Penugasan yang diluluskan.',
        ], $replace);
    }

    private function editInput(User $user, array $replace = []): array
    {
        return $this->registrationInput(array_replace([
            'name' => $user->name, 'email' => $user->email, 'access_revision' => $user->access_revision,
            'roles' => ['pemantau_bidaan' => ['enabled' => '1', 'rows' => [['selected' => '1']]]],
        ], $replace));
    }

    public function test_superadmin_registers_exact_scope_with_attributed_audit_and_no_credentials(): void
    {
        $this->post('/pentadbiran/pengguna', $this->registrationInput())->assertRedirect();
        $user = User::where('email', 'new@example.test')->sole();
        $this->assertTrue($user->is_active);
        $this->assertNull($user->password);
        $this->assertNull($user->google_subject);
        $this->assertNull($user->email_verified_at);
        $this->assertSame($this->place->id, $user->tempat_bertugas_id);
        $assignment = $user->penugasanPeranan()->sole();
        $this->assertSame(Peranan::PenyediaAnggaran, $assignment->peranan);
        $this->assertSame($this->activity->id, $assignment->aktiviti_kewangan_id);
        $this->assertSame($this->place->id, $assignment->tempat_bertugas_id);
        $event = RekodAudit::sole();
        $this->assertSame($this->admin->id, $event->pelaku_id);
        $this->assertSame('access.user_registered', $event->tindakan);
        $this->assertSame('Penugasan yang diluluskan.', $event->alasan);
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_superadmin_can_assign_assistant_to_own_ptj_activity_only(): void
    {
        $valid=['selected'=>1,'ptj_id'=>$this->jpnt->id,'aktiviti_kewangan_id'=>$this->activity->id];
        $foreign=Ptj::where('kategori','PPD')->firstOrFail();
        foreach ([array_replace($valid,['ptj_id'=>$foreign->id]), array_replace($valid,['aktiviti_kewangan_id'=>null]), $valid+['tempat_bertugas_id'=>$this->place->id]] as $row) {
            $this->post('/pentadbiran/pengguna',$this->registrationInput(['roles'=>['penolong_penyedia_bidaan'=>['enabled'=>1,'rows'=>[$row]]]]))->assertSessionHasErrors('roles');
        }
        $this->get('/pentadbiran/pengguna/tambah')->assertOk()->assertSee('Penolong Penyedia Bidaan')
            ->assertSee('roles[penolong_penyedia_bidaan][rows][NEWROW][ptj_id]',false);
        $this->post('/pentadbiran/pengguna',$this->registrationInput(['roles'=>['penolong_penyedia_bidaan'=>['enabled'=>1,'rows'=>[$valid]]]]))->assertRedirect();
        $user=User::where('email','new@example.test')->sole();
        $this->assertSame(Peranan::PenolongPenyediaBidaan,$user->penugasanPeranan()->sole()->peranan);
        $this->assertSame($this->jpnt->id,$user->penugasanPeranan()->sole()->ptj_id);
        $this->assertNull($user->google_subject);
        $this->assertDatabaseCount('rekod_audit',1);
    }

    public function test_role_list_and_assignment_form_follow_canonical_presentation_order(): void
    {
        $account = $this->registeredUser(Peranan::PemantauBidaan);
        // Existing assignments were inserted in reverse order. Display must not depend on IDs.
        foreach ([Peranan::PenyediaAnggaran, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaBidaan,
            Peranan::PenyeliaBidaan, Peranan::KetuaBidaan] as $role) {
            $tuple = ['peranan' => $role, 'aktiviti_kewangan_id' => $this->activity->id];
            if (in_array($role, [Peranan::PenyediaBidaan, Peranan::PenolongPenyediaBidaan, Peranan::PenyediaAnggaran], true)) {
                $tuple['ptj_id'] = $this->jpnt->id;
            }
            $account->penugasanPeranan()->create($tuple);
        }
        $this->get(route('users.index', ['q' => $account->email]))->assertOk()
            ->assertSeeInOrder(['<li>Ketua Bidaan<span', '<li>Penyelia Bidaan<span', '<li>Penyedia Bidaan<span',
                '<li>Penolong Penyedia Bidaan<span', '<li>Penyedia Anggaran<span', '<li>Pemantau Bidaan<span'], false);
        $this->get(route('users.edit', $account))->assertOk()
            ->assertSeeInOrder(['<summary><span>Superadmin</span>', '<summary><span>Ketua Bidaan</span>',
                '<summary><span>Penyelia Bidaan</span>', '<summary><span>Penyedia Bidaan</span>',
                '<summary><span>Penolong Penyedia Bidaan</span>', '<summary><span>Penyedia Anggaran</span>',
                '<summary><span>Pemantau Bidaan</span>'], false);
        $this->assertDatabaseCount('rekod_audit', 0);
        $this->assertSame(6, $account->penugasanPeranan()->count());
    }

    public function test_each_non_admin_role_is_denied_list_create_edit_and_session_revocation(): void
    {
        foreach (array_filter(Peranan::cases(), fn ($r) => $r !== Peranan::Superadmin) as $role) {
            $actor = $this->registeredUser($role);
            $this->authenticated($actor);
            $this->get('/pentadbiran/pengguna')->assertForbidden();
            $this->get('/pentadbiran/pengguna/tambah')->assertForbidden();
            $this->get('/pentadbiran/pengguna/'.$this->admin->id.'/pinda')->assertForbidden();
            $this->post('/pentadbiran/pengguna', $this->registrationInput())->assertForbidden();
            $this->put('/pentadbiran/pengguna/'.$this->admin->id, $this->editInput($this->admin))->assertForbidden();
            $this->post('/pentadbiran/pengguna/'.$this->admin->id.'/tamatkan-sesi', ['access_revision' => 0, 'reason' => 'Test'])->assertForbidden();
        }
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_service_rechecks_a_revoked_actor_instead_of_trusting_preloaded_authority(): void
    {
        $this->admin->penugasanPeranan()->delete();
        try {
            app(PengurusanPengguna::class)->simpan(null, $this->registrationInput());
            $this->fail('Revoked actor was allowed.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_invalid_organisation_role_scope_or_duplicate_tuple_is_rejected_atomically(): void
    {
        $otherPlace = TempatBertugas::where('ptj_id', $this->jpnt->id)->whereKeyNot($this->place->id)->firstOrFail();
        $ppd = Ptj::where('kategori', 'PPD')->firstOrFail();
        $tuple = ['selected' => 1, 'ptj_id' => $this->jpnt->id, 'aktiviti_kewangan_id' => $this->activity->id, 'tempat_bertugas_id' => $this->place->id];
        $payloads = [
            ['ptj_id' => $ppd->id],
            ['roles' => ['ketua_bidaan' => ['enabled' => 1, 'rows' => [['selected' => 1, 'aktiviti_kewangan_id' => $this->activity->id]]]], 'ptj_id' => $ppd->id, 'tempat_bertugas_id' => null],
            ['roles' => ['penyedia_anggaran' => ['enabled' => 1, 'rows' => [array_replace($tuple, ['tempat_bertugas_id' => $otherPlace->id])]]]],
            ['roles' => ['penyedia_anggaran' => ['enabled' => 1, 'rows' => [$tuple, $tuple]]]],
            ['roles' => ['penyedia_bidaan' => ['enabled' => 1, 'rows' => [['selected' => 1, 'ptj_id' => $this->jpnt->id]]]]],
            ['roles' => ['superadmin' => ['enabled' => 1, 'rows' => [$tuple]]]],
            ['roles' => ['pemantau_bidaan' => ['enabled' => 1, 'rows' => [$tuple]]]],
            ['roles' => ['new_role' => ['enabled' => 1]]],
            ['roles' => ['penyelia_bidaan' => ['enabled' => 1, 'rows' => []]]],
        ];
        foreach ($payloads as $overrides) {
            $this->post('/pentadbiran/pengguna', $this->registrationInput($overrides))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_unchecked_parent_does_not_grant_selected_children_and_active_account_can_await_assignments(): void
    {
        $input = $this->registrationInput();
        unset($input['roles']['penyedia_anggaran']['enabled']);
        $this->post('/pentadbiran/pengguna', $input)->assertRedirect();
        $user = User::where('email', 'new@example.test')->sole();
        $this->assertSame(0, $user->penugasanPeranan()->count());
        $this->assertNull($user->google_subject);
    }

    public function test_multiple_role_tuples_are_preserved_without_cross_combination(): void
    {
        $second = AktivitiKewangan::whereKeyNot($this->activity->id)->firstOrFail();
        $ppd = Ptj::where('kategori', 'PPD')->firstOrFail();
        $input = $this->registrationInput(['roles' => [
            'penyedia_bidaan' => ['enabled' => 1, 'rows' => [['selected' => 1, 'ptj_id' => $ppd->id, 'aktiviti_kewangan_id' => $this->activity->id]]],
            'penyedia_anggaran' => ['enabled' => 1, 'rows' => [['selected' => 1, 'ptj_id' => $this->jpnt->id, 'aktiviti_kewangan_id' => $second->id]]],
        ]]);
        $this->post('/pentadbiran/pengguna', $input)->assertRedirect();
        $user = User::where('email', 'new@example.test')->sole();
        $this->assertSame(2, $user->penugasanPeranan()->count());
        $this->assertFalse(app(\App\Services\SkopPeranan::class)->meliputi($user->id, Peranan::PenyediaBidaan, $this->jpnt->id, $second->id));
        $this->assertTrue(app(\App\Services\SkopPeranan::class)->meliputi($user->id, Peranan::PenyediaBidaan, $ppd->id, $this->activity->id));
    }

    public function test_stale_editor_is_conflicted_and_retained_tuple_keeps_its_id(): void
    {
        $target = $this->registeredUser(Peranan::PemantauBidaan);
        $assignment = $target->penugasanPeranan()->sole();
        $old = $this->editInput($target, ['name' => 'First change']);
        $this->put('/pentadbiran/pengguna/'.$target->id, $old)->assertRedirect();
        $this->assertSame($assignment->id, $target->penugasanPeranan()->sole()->id);
        $this->put('/pentadbiran/pengguna/'.$target->id, array_replace($old, ['name' => 'Stale change']))->assertConflict();
        $this->assertSame('First change', $target->fresh()->name);
        $this->assertSame(1, $target->fresh()->access_revision);
        $this->assertDatabaseCount('rekod_audit', 1);
    }

    public function test_deactivation_revokes_all_database_sessions_and_rejects_old_session_snapshots(): void
    {
        $target = $this->registeredUser(Peranan::PemantauBidaan);
        foreach (['device-a', 'device-b'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $target->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        }
        $this->put('/pentadbiran/pengguna/'.$target->id, $this->editInput($target, ['is_active' => 0]))->assertRedirect();
        $this->assertFalse($target->fresh()->is_active);
        $this->assertSame(1, $target->fresh()->access_revision);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->authenticated($target->fresh(), 0);
        $this->get('/utama')->assertRedirect('/login');
    }

    public function test_admin_can_revoke_sessions_without_disabling_target_and_other_users_remain_unchanged(): void
    {
        $target = $this->registeredUser(Peranan::PemantauBidaan);
        $this->post('/pentadbiran/pengguna/'.$target->id.'/tamatkan-sesi', ['access_revision' => 0, 'reason' => 'Semakan keselamatan.'])->assertRedirect();
        $this->assertTrue($target->fresh()->is_active);
        $this->assertSame(1, $target->fresh()->access_revision);
        $this->assertSame(0, $this->admin->fresh()->access_revision);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'access.sessions_revoked', 'pelaku_id' => $this->admin->id, 'id_entiti' => (string) $target->id]);
        foreach (['device-a', 'device-b'] as $device) {
            $this->authenticated($target->fresh(), 0);
            $this->get('/utama')->assertRedirect('/login');
        }
    }

    public function test_ordinary_user_can_only_sign_out_all_their_own_devices(): void
    {
        $user = $this->registeredUser(Peranan::PemantauBidaan);
        $this->authenticated($user);
        $this->post('/sesi/keluar-semua', ['user_id' => $this->admin->id])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(1, $user->fresh()->access_revision);
        $this->assertSame(0, $this->admin->fresh()->access_revision);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'auth.all_devices_signed_out', 'pelaku_id' => $user->id]);
    }

    public function test_editing_own_account_ends_current_session_after_atomic_audit(): void
    {
        $input = $this->editInput($this->admin, ['roles' => ['superadmin' => ['enabled' => 1]]]);
        $this->put('/pentadbiran/pengguna/'.$this->admin->id, $input)->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(1, $this->admin->fresh()->access_revision);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'access.user_updated', 'pelaku_id' => $this->admin->id]);
    }

    public function test_failed_audit_rolls_back_registration_and_all_role_changes(): void
    {
        $this->mock(JejakAudit::class, function ($mock) {
            $mock->shouldReceive('jalankan')->once()->andReturnUsing(function ($role, $operation) {
                $operation();
                throw new RuntimeException('Audit unavailable.');
            });
        });
        try {
            app(PengurusanPengguna::class)->simpan(null, $this->registrationInput());
            $this->fail('Audit failure was ignored.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit unavailable.', $exception->getMessage());
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('penugasan_peranan', 1);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_audit_failure_restores_account_roles_revision_and_deleted_device_sessions(): void
    {
        $target = $this->registeredUser(Peranan::PemantauBidaan);
        $roleId = $target->penugasanPeranan()->sole()->id;
        DB::table('sessions')->insert(['id' => 'target-device', 'user_id' => $target->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->mock(JejakAudit::class, function ($mock) {
            $mock->shouldReceive('jalankan')->once()->andReturnUsing(function ($role, $operation) {
                $operation();
                throw new RuntimeException('Audit unavailable.');
            });
        });
        try {
            app(PengurusanPengguna::class)->simpan($target->id, $this->editInput($target, ['is_active' => 0, 'roles' => []]));
            $this->fail('Audit failure was ignored.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit unavailable.', $exception->getMessage());
        }
        $this->assertTrue($target->fresh()->is_active);
        $this->assertSame(0, $target->fresh()->access_revision);
        $this->assertSame($roleId, $target->penugasanPeranan()->sole()->id);
        $this->assertDatabaseHas('sessions', ['id' => 'target-device']);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_inflight_mutation_cannot_continue_with_revoked_session_revision(): void
    {
        $this->admin->increment('access_revision');
        try {
            app(PengurusanPengguna::class)->simpan(null, $this->registrationInput());
            $this->fail('Revoked session performed a mutation.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    public function test_case_insensitive_email_uniqueness_and_sensitive_field_injection_are_rejected_or_ignored(): void
    {
        $this->post('/pentadbiran/pengguna', $this->registrationInput(['email' => strtoupper($this->admin->email)]))->assertSessionHasErrors('email');
        $this->post('/pentadbiran/pengguna', $this->registrationInput([
            'google_subject' => 'forged', 'password' => 'forged', 'email_verified_at' => now()->toDateTimeString(),
        ]))->assertRedirect();
        $target = User::where('email', 'new@example.test')->sole();
        $this->assertNull($target->google_subject);
        $this->assertNull($target->password);
        $this->assertNull($target->email_verified_at);
        $this->assertStringNotContainsString('forged', json_encode(RekodAudit::sole()->toArray()));
    }

    public function test_database_rejects_case_variant_duplicate_even_outside_administration_service(): void
    {
        $this->expectException(QueryException::class);
        User::create(['name' => 'Duplicate', 'email' => strtoupper($this->admin->email)]);
    }

    public function test_revocation_form_errors_do_not_clear_the_account_role_editor(): void
    {
        $target = $this->registeredUser(Peranan::PemantauBidaan);
        $this->from('/pentadbiran/pengguna/'.$target->id.'/pinda')->post('/pentadbiran/pengguna/'.$target->id.'/tamatkan-sesi',
            ['form_kind' => 'revoke', 'access_revision' => 0, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->get('/pentadbiran/pengguna/'.$target->id.'/pinda')->assertOk()
            ->assertSee('name="roles[pemantau_bidaan][enabled]" value="1" checked', false);
        $this->assertSame(0, $target->fresh()->access_revision);
    }

    public function test_old_sessions_without_revision_are_invalidated_and_fresh_revision_remains_valid(): void
    {
        $this->withSession(['abm_access_revision' => null])->get('/utama')->assertRedirect('/login');
        $this->authenticated($this->admin);
        $this->get('/utama')->assertOk();
    }

    public function test_user_list_renders_disclosures_for_multiple_accounts_with_long_scope_text(): void
    {
        $longScope = 'Penyelarasan pembangunan pendidikan daerah dan pengurusan program '.str_repeat('Rujukan', 16);
        $this->activity->forceFill(['nama' => $longScope])->save();

        $officer = $this->registeredUser(Peranan::PenyediaAnggaran);
        $officer->forceFill(['name' => 'Aminah Ujian'])->save();
        $officer->penugasanPeranan()->create([
            'peranan' => Peranan::PenyeliaBidaan,
            'aktiviti_kewangan_id' => $this->activity->id,
        ]);

        $reviewer = $this->registeredUser(Peranan::PenyeliaBidaan);
        $reviewer->forceFill(['name' => 'Zainab Ujian'])->save();

        $page = $this->get(route('users.index'))->assertOk()
            ->assertSee('Aminah Ujian')->assertSee('Zainab Ujian')
            ->assertSee('2 penugasan')->assertSee($longScope);

        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }
            $html = preg_replace('/data-deadline="\d+"/', 'data-deadline="'.(time() + 3600).'"', $page->getContent());
            file_put_contents($directory.'/users-long-scopes.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $html));
        }
    }

    public function test_account_edit_uses_single_searchable_organisation_selectors_and_preserves_invalid_scope_input(): void
    {
        $target = $this->registeredUser(Peranan::PenyediaAnggaran);
        $target->penugasanPeranan()->update(['tempat_bertugas_id'=>$this->place->id]);
        $target->penugasanPeranan()->create(['peranan'=>Peranan::PemantauBidaan]);
        $edit = route('users.edit',$target);
        $page = $this->get($edit)->assertOk()->assertSee('Pinda Pengguna')
            ->assertDontSee('data-search-select',false)->assertDontSee('selector-search',false)
            ->assertSee('data-ptj-combobox="PTJ"',false)->assertSee('data-ptj-combobox="Tempat Bertugas"',false)
            ->assertSee('data-ptj-combobox="Skop Tempat Bertugas"',false);
        $assertSelected = function ($response, string $id, int $value): void {
            $doc = new \DOMDocument();
            @$doc->loadHTML($response->getContent());
            $xpath = new \DOMXPath($doc);
            $nodes = $xpath->query('//select[@id="'.$id.'"]/option[@selected]');
            $this->assertCount(1,$nodes);
            $this->assertSame((string)$value,$nodes->item(0)->getAttribute('value'));
        };
        $assertSelected($page,'identity-ptj',$this->jpnt->id);
        $assertSelected($page,'identity-workplace',$this->place->id);
        $assertSelected($page,'scope-workplace-penyedia_anggaran-0',$this->place->id);
        $foreign = TempatBertugas::where('ptj_id','<>',$this->jpnt->id)->firstOrFail();
        $payload = $this->registrationInput([
            'form_kind'=>'account','name'=>$target->name,'email'=>$target->email,
            'access_revision'=>$target->fresh()->access_revision,'tempat_bertugas_id'=>$foreign->id,
        ]);
        $this->from($edit)->put(route('users.update',$target),$payload)
            ->assertRedirect($edit)->assertSessionHasErrors('tempat_bertugas_id');
        // The failed PUT above verifies validation and old-input flashing. Render
        // the serialized Laravel session structure explicitly in this GET fixture.
        $errors=['default'=>['format'=>':message','messages'=>['tempat_bertugas_id'=>['Tempat Bertugas mesti di bawah PTJ pengguna.']]]];
        $invalid=$this->withSession(['errors'=>$errors,'_old_input'=>$payload])->get($edit)->assertOk()->assertSee('Perubahan belum disimpan')
            ->assertSee('identity-workplace-error',false)->assertSee('aria-invalid="true"',false);
        $assertSelected($invalid,'identity-workplace',$foreign->id);
        $assertSelected($invalid,'scope-workplace-penyedia_anggaran-0',$this->place->id);
        $this->assertSame($this->place->id,$target->fresh()->tempat_bertugas_id);
        $this->assertSame($this->place->id,$target->penugasanPeranan()->where('peranan',Peranan::PenyediaAnggaran)->sole()->tempat_bertugas_id);
        $this->assertDatabaseCount('rekod_audit',0);
        if (getenv('ABM_UI_CAPTURE')==='1') {
            $directory=storage_path('app/ui-qa');
            if (!is_dir($directory)) mkdir($directory,0775,true);
            foreach (['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset),$directory.'/'.$asset);
            foreach (['user-form-edit'=>$page,'user-form-invalid'=>$invalid] as $name=>$response) {
                file_put_contents($directory.'/'.$name.'.html',
                    preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+3600).'"',str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
            }
        }
    }
    public function test_forms_search_pagination_and_escaped_identity_are_rendered_without_secret_values(): void
    {
        $response = $this->get('/pentadbiran/pengguna')->assertOk()->assertSee('Pengguna &amp; Peranan', false);
        $form = $this->get('/pentadbiran/pengguna/tambah')->assertOk()->assertSee('Alasan perubahan')->assertSee('Tambah Penugasan')->assertDontSee('data-search-select',false)->assertSee('data-ptj-combobox',false);
        $this->get('/pentadbiran/pengguna?q=absent-value')->assertOk()->assertSee('Tiada pengguna ditemui.');
        $this->get('/pentadbiran/pengguna/'.$this->admin->id.'/pinda')->assertOk()->assertSee('Tamatkan Semua Sesi')->assertDontSee($this->admin->google_subject);
        User::factory()->count(27)->create();
        $this->get('/pentadbiran/pengguna?page=2')->assertOk()->assertSee('Halaman 2 daripada 2');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $directory = storage_path('app/ui-qa');
            if (! is_dir($directory)) { mkdir($directory, 0775, true); }
            foreach (['users' => $response, 'user-form' => $form] as $name => $page) {
                file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $page->getContent()));
            }
        }
    }
}
