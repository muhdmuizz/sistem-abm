<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\Kitaran;
use App\Models\PenugasanPeranan;
use App\Models\Ptj;
use App\Models\RujukanOs;
use App\Models\User;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\OsReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Arr;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class FirstInterfaceTest extends TestCase
{
    use RefreshDatabase;

    private function registered(Peranan $role = Peranan::Superadmin): User
    {
        $this->seed([OrganisationalReferenceSeeder::class, TempatBertugasReferenceSeeder::class, OsReferenceSeeder::class]);
        $user = User::factory()->create(['name' => 'Pegawai Rujukan', 'email' => 'registered@example.test']);
        $user->forceFill(['is_active' => true, 'ptj_id' => Ptj::where('kategori', 'JPNT')->firstOrFail()->id])->save();
        PenugasanPeranan::create(['user_id' => $user->id, 'peranan' => $role]);
        return $user;
    }

    private function signedIn(User $user): void
    {
        $user->forceFill(['google_subject' => 'verified-subject'])->save();
        $this->actingAs($user)->withSession(['abm_access_revision' => $user->fresh()->access_revision, 'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp]);
    }

    private function google(array $profile = [], bool $tokenFailure = false): void
    {
        config(['google.client_id' => 'test-client', 'google.client_secret' => 'test-secret',
            'google.redirect_uri' => 'http://localhost/auth/google/callback', 'google.workspace_domains' => ['example.test']]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => $tokenFailure ? Http::response(['error_description' => 'private-provider-secret'], 500) : Http::response(['access_token' => 'server-only-token']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(array_replace([
                'sub' => 'verified-subject', 'email' => 'registered@example.test', 'email_verified' => true, 'hd' => 'example.test',
            ], $profile)),
        ]);
    }

    private function googleCallback(string $state = 'valid-state')
    {
        return $this->withSession(['google_flow' => ['state' => 'valid-state', 'verifier' => str_repeat('a', 64), 'issued_at' => now()->timestamp]])
            ->get('/auth/google/callback?code=server-code&state='.$state);
    }

    public function test_public_login_and_protected_reference_pages_have_no_anonymous_data_access(): void
    {
        config(['google.client_id' => null]);
        $this->get('/')->assertRedirect('/login');
        $login = $this->get('/login')->assertOk()->assertSee('Log masuk dengan Google')->assertSee('belum disediakan')
            ->assertSee('© 2026 Jabatan Pendidikan Negeri Terengganu')
            ->assertSee('Pembangunan & pengurusan sistem oleh')->assertSee('Unit Kewangan, Sektor Pengurusan');
        $this->get('/pentadbiran/rujukan/ptj')->assertRedirect('/login');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $this->capture('login', $login->getContent());
        }
    }

    public function test_google_only_registration_storage_needs_no_password_and_grants_no_access(): void
    {
        $user = User::create(['name' => 'Registered identity', 'email' => 'pending@example.test'])->fresh();
        $this->assertNull($user->password);
        $this->assertFalse($user->is_active);
        $this->assertFalse($user->isFillable('password'));
        $this->assertDatabaseCount('penugasan_peranan', 0);
    }

    public function test_authorization_redirect_uses_pkce_state_and_google_account_selection(): void
    {
        $this->google();
        $response = $this->get('/auth/google')->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('select_account', $query['prompt']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(session('google_flow.state'), $query['state']);
        $this->assertNotEmpty($query['code_challenge']);
        Http::assertNothingSent();
    }

    public function test_callback_binds_verified_identity_and_audits_the_real_registered_user(): void
    {
        $user = $this->registered();
        $this->google();
        $this->googleCallback()->assertRedirect('/utama');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('verified-subject', $user->fresh()->google_subject);
        $this->assertDatabaseHas('rekod_audit', ['pelaku_id' => $user->id, 'tindakan' => 'auth.google.signed_in']);
        $this->assertIsInt(session('abm_authenticated_at'));
        $this->assertArrayNotHasKey('google_subject', $user->fresh()->toArray());
        $this->get('/auth/google/callback?code=server-code&state=valid-state')->assertRedirect('/login');
    }

    public function test_invalid_state_does_not_exchange_code_or_create_accounts(): void
    {
        $this->google();
        $this->googleCallback('forged')->assertRedirect('/login');
        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_expired_oauth_flow_is_rejected_without_provider_request(): void
    {
        $this->google();
        $this->withSession(['google_flow' => ['state' => 'valid-state', 'verifier' => str_repeat('a', 64), 'issued_at' => now()->subMinutes(11)->timestamp]])
            ->get('/auth/google/callback?code=server-code&state=valid-state')->assertRedirect('/login');
        Http::assertNothingSent();
    }

    public function test_provider_failure_does_not_expose_tokens_or_raw_provider_messages(): void
    {
        $this->registered();
        $this->google(tokenFailure: true);
        $this->googleCallback()->assertRedirect('/login')->assertSessionHasErrors('login');
        $this->assertStringNotContainsString('private-provider-secret', session('errors')->first('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_unregistered_or_disabled_accounts_are_denied_without_provisioning(): void
    {
        $this->google();
        $this->googleCallback()->assertRedirect('/login');
        $this->assertDatabaseCount('users', 0);
        $user = $this->registered();
        $user->forceFill(['is_active' => false])->save();
        $this->googleCallback()->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_subject);
    }

    #[DataProvider('ineligibleProfiles')]
    public function test_untrusted_workspace_or_unverified_email_cannot_sign_in(array $profile): void
    {
        $this->registered();
        $this->google($profile);
        $this->googleCallback()->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public static function ineligibleProfiles(): array
    {
        return [
            'wrong hosted domain' => [['hd' => 'other.test']],
            'missing hosted domain' => [['hd' => '']],
            'unverified email' => [['email_verified' => false]],
        ];
    }

    public function test_subject_mismatch_and_missing_roles_are_rejected(): void
    {
        $user = $this->registered();
        $this->google();
        $user->forceFill(['google_subject' => 'another-subject'])->save();
        $this->googleCallback()->assertRedirect('/login');
        $user->forceFill(['google_subject' => null])->save();
        $user->penugasanPeranan()->delete();
        $this->googleCallback()->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_superadmin_views_reference_pages_with_real_data_and_pagination(): void
    {
        $user = $this->registered();
        $this->signedIn($user);
        $home = $this->get('/utama')->assertOk()->assertSee('Buka Semakan Bidaan')
            ->assertSeeInOrder(['id="home-admin-heading">Pentadbiran</h2>', 'Kitaran ABM', 'Aktiviti Kewangan', 'Item Baharu', 'Pengguna &amp; Peranan', 'id="home-references-heading">Rujukan</h2>', 'Objektif RPM', 'Aktiviti', 'OS', 'PTJ', 'Tempat Bertugas'], false)
            ->assertSee('© 2026 Jabatan Pendidikan Negeri Terengganu')
            ->assertSee('Pembangunan & pengurusan sistem oleh')->assertSee('Unit Kewangan, Sektor Pengurusan');
        $this->assertStringContainsString('no-store', $home->headers->get('Cache-Control'));
        $ptj = $this->get('/pentadbiran/rujukan/ptj')->assertOk()->assertSee('70 rekod')->assertSee('Halaman 1 daripada 3');
        $activities = $this->get('/pentadbiran/rujukan/aktiviti')->assertOk()->assertSee('Pengurusan Pentadbiran Negeri');
        $workplaces = $this->get('/pentadbiran/rujukan/tempat-bertugas')->assertOk()->assertSee('581 rekod');
        $os = $this->get('/pentadbiran/rujukan/os')->assertOk()->assertSee('30 rekod');
        $this->get('/pentadbiran/rujukan/os?page=2')->assertOk()->assertSee('Dikecualikan');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            foreach (['home' => $home, 'ptj' => $ptj, 'aktiviti-references' => $activities, 'workplace-references' => $workplaces, 'os' => $os] as $name => $response) {
                $this->capture($name, $response->getContent());
            }
        }
    }

    public function test_reference_dropdowns_combine_and_preserve_the_list_context(): void
    {
        $this->signedIn($this->registered());

        $ptj = \App\Models\Ptj::where('kod_ptj', '41620201')->sole();
        $ptjFilters = ['kategori' => $ptj->kategori, 'daerah' => $ptj->daerah];
        $ptjUrl = route('references', ['section' => 'ptj'] + $ptjFilters);
        $ptjList = $this->get($ptjUrl)->assertOk()
            ->assertSee('id="reference-filter-kategori"', false)->assertSee('id="reference-filter-daerah"', false);
        $ptjRows = $ptjList->viewData('records');
        $this->assertGreaterThan(0, $ptjRows->total());
        foreach ($ptjRows as $row) {
            $this->assertSame($ptj->kategori, $row->kategori);
            $this->assertSame($ptj->daerah, $row->daerah);
        }
        $this->assertSame($ptjFilters, $ptjList->viewData('filters'));
        $this->get(route('references', ['section' => 'ptj'] + $ptjFilters + ['page' => 999]))->assertRedirect($ptjUrl);

        $workplace = \App\Models\TempatBertugas::where('jenis', 'sekolah_non_ptj')->firstOrFail();
        $workplaceFilters = ['jenis' => $workplace->jenis, 'ptj' => (string) $workplace->ptj_id];
        $workplaceList = $this->get(route('references', ['section' => 'tempat-bertugas'] + $workplaceFilters))
            ->assertOk()->assertSee('id="reference-filter-jenis"', false)->assertSee('id="reference-filter-ptj"', false)
            ->assertSee('Sekolah Bukan PTJ');
        $workplaceRows = $workplaceList->viewData('records');
        $this->assertGreaterThan(0, $workplaceRows->total());
        foreach ($workplaceRows as $row) {
            $this->assertSame($workplace->jenis, $row->jenis);
            $this->assertSame((int) $workplace->ptj_id, (int) $row->ptj_id);
        }
        if ($workplaceRows->hasMorePages()) {
            $this->assertStringContainsString('jenis=sekolah_non_ptj', $workplaceRows->nextPageUrl());
            $this->assertStringContainsString('ptj='.$workplace->ptj_id, $workplaceRows->nextPageUrl());
        }

        $edit = route('organisational-references.edit', ['section' => 'tempat-bertugas', 'record' => $workplaceRows->first()->id]
            + $workplaceFilters + ['page' => 1]);
        $workplaceList->assertSee($edit);
        $this->get($edit)->assertOk()->assertSee(route('references', ['section' => 'tempat-bertugas'] + $workplaceFilters + ['page' => 1]));
        $this->assertSame([], $this->get(route('references', ['section' => 'tempat-bertugas', 'jenis' => ['sektor'], 'ptj' => '99999']))
            ->assertOk()->viewData('filters'));
    }

    public function test_reference_add_forms_create_audited_records_and_expose_only_legal_lifecycle_actions(): void
    {
        $this->signedIn($this->registered());
        $parent = Ptj::where('kod_ptj', '41620201')->sole();
        foreach ([
            'ptj' => [Ptj::class, ['kod_ptj' => 'uat293p1', 'nama' => 'UAT Rujukan PTJ', 'kategori' => 'PPD', 'daerah' => 'Dungun']],
            'aktiviti' => [\App\Models\AktivitiKewangan::class, ['nama' => 'UAT Rujukan Aktiviti', 'singkatan' => 'UA293']],
            'tempat-bertugas' => [\App\Models\TempatBertugas::class, ['nama' => 'UAT Rujukan Tempat', 'jenis' => 'sektor', 'ptj_id' => $parent->id]],
        ] as $section => [$model, $fields]) {
            $args = ['section' => $section];
            $list = $this->get(route('references', $args))->assertOk()->assertSee(route('organisational-references.create', $args + ['page' => 1]));
            $this->get(route('organisational-references.create', $args))->assertOk()->assertSee('Alasan penambahan')->assertSee('Simpan Rujukan');
            $store = route('organisational-references.store', $args);
            $this->from(route('organisational-references.create', $args))->post($store, $fields)->assertSessionHasErrors('alasan');
            $data = $fields + ['alasan' => 'Ujian tambah rujukan melalui borang rasmi'];
            $url = route('references', $args + ['q' => $fields['nama']]);
            $this->post($store, $data)->assertRedirect($url)->assertSessionHas('status', 'Rujukan baharu disimpan.');
            $record = $model::where('nama', $fields['nama'])->sole();
            $this->assertSame($fields['nama'], $record->nama_kanonik);
            $this->assertNull($record->nyahaktif_pada);
            $this->assertDatabaseHas('rekod_audit', [
                'tindakan' => 'organisation.reference.created', 'jenis_entiti' => $model,
                'id_entiti' => (string) $record->id, 'alasan' => $data['alasan'],
            ]);
            $this->get($url)->assertOk()->assertSee('Tindakan lain '.$record->nama)->assertSee('Padam');
            $duplicate = $section === 'ptj' ? 'kod_ptj' : 'nama';
            if ($section === 'ptj') {
                $this->assertSame('UAT293P1', $record->kod_ptj);
            } elseif ($section === 'aktiviti') {
                $data['singkatan'] = 'NEW293';
                $this->assertSame('UA293', $record->singkatan_kanonik);
                $this->assertSame(0, $record->kodAktiviti()->count());
            }
            $this->from(route('organisational-references.create', $args))->post($store, $data)->assertSessionHasErrors($duplicate);
            $delete = $args + ['record' => $record->id, 'action' => 'padam'];
            $version = $this->get(route('organisational-references.lifecycle-confirm', $delete))->assertOk()->viewData('revision');
            $this->post(route('organisational-references.lifecycle-apply', $delete),
                ['semakan' => $version, 'alasan' => 'Pembersihan rekod ujian', 'disahkan' => 1])->assertRedirect();
            $this->assertModelMissing($record);
        }
    }

    public function test_reference_add_rejects_unauthorised_invalid_and_inactive_associations(): void
    {
        $this->signedIn($this->registered(Peranan::PemantauBidaan));
        foreach (['ptj', 'aktiviti', 'tempat-bertugas'] as $section) {
            $this->get(route('organisational-references.create', $section))->assertForbidden();
            $this->post(route('organisational-references.store', $section))->assertForbidden();
        }

        $user = \App\Models\User::where('email', 'registered@example.test')->sole();
        PenugasanPeranan::create(['user_id' => $user->id, 'peranan' => Peranan::Superadmin]);
        $this->signedIn($user->fresh());
        $ptj = Ptj::where('kod_ptj', '41620201')->sole();
        $form = route('organisational-references.create', 'tempat-bertugas');
        $store = route('organisational-references.store', 'tempat-bertugas');
        $fields = ['nama' => 'Ujian jenis tidak sepadan', 'ptj_id' => $ptj->id, 'alasan' => 'Ujian peraturan'];
        $this->from($form)->post($store, $fields + ['jenis' => 'smk_ptj'])->assertSessionHasErrors('ptj_id');
        $this->from($form)->post($store, $fields + ['jenis' => 'lain'])->assertSessionHasErrors('jenis');
        $disable = ['section' => 'ptj', 'record' => $ptj->id, 'action' => 'nyahaktifkan'];
        $version = $this->get(route('organisational-references.lifecycle-confirm', $disable))->assertOk()->viewData('revision');
        $this->post(route('organisational-references.lifecycle-apply', $disable),
            ['semakan' => $version, 'alasan' => 'Ujian PTJ tidak aktif', 'disahkan' => 1])->assertRedirect();
        $this->get($form)->assertOk()->assertDontSee($ptj->nama.' ('.$ptj->kod_ptj.')');
        $this->from($form)->post($store, $fields + ['jenis' => 'sektor'])->assertSessionHasErrors('ptj_id');
        $this->assertDatabaseMissing('tempat_bertugas', ['nama' => $fields['nama']]);
        $this->assertDatabaseMissing('rekod_audit', ['tindakan' => 'organisation.reference.created']);
    }

    public function test_reference_lifecycle_menu_preserves_links_and_audits_actions(): void
    {
        $this->signedIn($this->registered());
        $ptj = \App\Models\Ptj::where('kod_ptj', '41620201')->sole();
        $workplace = $ptj->tempatBertugas()->firstOrFail();
        $activity = \App\Models\AktivitiKewangan::where('nama', 'Pendidikan Awal')->sole();

        foreach (['ptj' => $ptj, 'tempat-bertugas' => $workplace, 'aktiviti' => $activity] as $section => $reference) {
            $args = ['section' => $section, 'record' => $reference->id];
            $list = $this->get(route('references', ['section' => $section, 'q' => $reference->nama]))->assertOk()
                ->assertSee('Tindakan lain '.$reference->nama)->assertSee('Nyahaktifkan')
                ->assertSee('class="button subtle icon-button"', false)->assertDontSee('class="button caution"', false);
            if (getenv('ABM_UI_CAPTURE') === '1' && $section === 'ptj') {
                $this->capture('reference-lifecycle', $list->getContent());
            }

            $this->get(route('organisational-references.lifecycle-confirm', $args + ['action' => 'padam']))->assertConflict();
            $disable = $args + ['action' => 'nyahaktifkan', 'q' => $reference->nama];
            $form = $this->get(route('organisational-references.lifecycle-confirm', $disable))->assertOk()
                ->assertSee('Nyahaktifkan')->assertSee('class="button caution"', false);
            $data = ['semakan' => $form->viewData('revision'), 'alasan' => 'Semakan kitar hayat ujian', 'disahkan' => 1];
            $this->post(route('organisational-references.lifecycle-apply', $disable), $data)
                ->assertRedirect(route('references', ['section' => $section, 'q' => $reference->nama]));
            $this->assertNotNull($reference->fresh()->nyahaktif_pada);
            $this->post(route('organisational-references.lifecycle-apply', $disable), $data)->assertConflict();
            $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'organisation.reference.nyahaktifkan',
                'jenis_entiti' => $reference::class, 'id_entiti' => (string) $reference->id]);

            if ($section === 'ptj') {
                $this->assertSame($ptj->id, $workplace->fresh()->ptj_id);
                try {
                    \Illuminate\Support\Facades\DB::transaction(fn () => \App\Models\TempatBertugas::create([
                        'ptj_id' => $ptj->id, 'nama' => 'Pilihan baharu tidak dibenarkan', 'jenis' => 'sektor',
                    ]));
                    $this->fail('Inactive PTJ must not accept a newly linked workplace.');
                } catch (\Illuminate\Database\QueryException $exception) {
                    $this->assertSame('23514', $exception->getCode());
                    $this->assertStringContainsString('Rujukan organisasi tidak aktif', $exception->getMessage());
                }
                $workplace->update(['nama' => $workplace->nama.' (pindaan sedia ada)']);
                $this->assertSame($ptj->id, $workplace->fresh()->ptj_id);
            }

            $restore = $args + ['action' => 'aktifkan-semula'];
            $form = $this->get(route('organisational-references.lifecycle-confirm', $restore))->assertOk()
                ->assertSee('Aktifkan Semula')->assertSee('class="button positive-action"', false);
            $this->post(route('organisational-references.lifecycle-apply', $restore), [
                'semakan' => $form->viewData('revision'), 'alasan' => 'Aktif semula dalam ujian', 'disahkan' => 1,
            ])->assertRedirect(route('references', $section));
            $this->assertNull($reference->fresh()->nyahaktif_pada);
            // A stale confirmation stays invalid even after returning to the original active state.
            $this->post(route('organisational-references.lifecycle-apply', $disable), $data)->assertConflict();
            $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'organisation.reference.aktifkan-semula',
                'jenis_entiti' => $reference::class, 'id_entiti' => (string) $reference->id]);
        }
    }

    public function test_reference_delete_requires_confirmation_and_can_never_remove_a_used_reference(): void
    {
        $this->signedIn($this->registered());
        $unused = \App\Models\Ptj::create(['kod_ptj' => '99990002', 'nama' => 'Rujukan baharu ujian',
            'kategori' => 'PPD', 'daerah' => 'Dungun']);
        $args = ['section' => 'ptj', 'record' => $unused->id, 'action' => 'padam'];
        $form = $this->get(route('organisational-references.lifecycle-confirm', $args))->assertOk()->assertSee('Padam')->assertSee('class="button danger"', false);
        $this->post(route('organisational-references.lifecycle-apply', $args), [
            'semakan' => $form->viewData('revision'), 'alasan' => 'Ujian tanpa pengesahan',
        ])->assertSessionHasErrors('disahkan');

        $linked = \App\Models\TempatBertugas::create(['ptj_id' => $unused->id, 'nama' => 'Pautan ujian', 'jenis' => 'sektor']);
        $linked->delete();
        $this->post(route('organisational-references.lifecycle-apply', $args), [
            'semakan' => $form->viewData('revision'), 'alasan' => 'Ujian perlumbaan pautan', 'disahkan' => 1,
        ])->assertConflict();
        $this->assertModelExists($unused);

        $deletable = \App\Models\Ptj::create(['kod_ptj' => '99990003', 'nama' => 'Belum pernah digunakan',
            'kategori' => 'PPD', 'daerah' => 'Dungun']);
        $args['record'] = $deletable->id;
        $form = $this->get(route('organisational-references.lifecycle-confirm', $args))->assertOk();
        $this->post(route('organisational-references.lifecycle-apply', $args), [
            'semakan' => $form->viewData('revision'), 'alasan' => 'Padam lekapan ujian', 'disahkan' => 1,
        ])->assertRedirect(route('references', 'ptj'));
        $this->assertModelMissing($deletable);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'organisation.reference.padam',
            'jenis_entiti' => \App\Models\Ptj::class, 'id_entiti' => (string) $deletable->id]);
    }

    public function test_non_admin_can_read_reference_directory_but_not_manage_or_access_out_of_scope_data(): void
    {
        $user = $this->registered(Peranan::PemantauBidaan);
        $this->signedIn($user);
        $this->get('/utama')->assertOk()->assertSee('Buka Bida Peruntukan')->assertDontSee('Rujukan pentadbiran')->assertDontSee('Buka Semakan Bidaan');
        $this->get('/pentadbiran/rujukan/ptj')->assertOk()->assertDontSee('Tambah PTJ')->assertDontSee('reference-action-heading', false);
        $reference = ['section' => 'ptj', 'record' => $user->ptj_id];
        $this->get(route('organisational-references.edit', $reference))->assertForbidden();
        $this->put(route('organisational-references.update', $reference), ['nama' => 'Tanpa izin'])->assertForbidden();
        $action = $reference + ['action' => 'nyahaktifkan'];
        $this->get(route('organisational-references.lifecycle-confirm', $action))->assertForbidden();
        $this->post(route('organisational-references.lifecycle-apply', $action), ['disahkan' => 1])->assertForbidden();
        $os = RujukanOs::where('dikecualikan', true)->firstOrFail();
        $this->get(route('os-catalogue.create'))->assertForbidden();
        $this->get(route('os-catalogue.source', $os))->assertForbidden();
        $this->post(route('os-catalogue.store'), ['kod_objek' => '99001', 'butiran_perbelanjaan' => 'Ujian'])->assertForbidden();
        $this->delete(route('os-catalogue.destroy', $os), ['semakan' => $os->semakanIdentiti(), 'disahkan' => 1])->assertForbidden();
        $user->penugasanPeranan()->delete();
        $this->get('/utama')->assertRedirect('/login');
    }

    public function test_superadmin_can_correct_organisation_labels_without_changing_identity(): void
    {
        $this->signedIn($this->registered());
        $ptj = Ptj::where('kod_ptj', '41620101')->sole();
        $activity = \App\Models\AktivitiKewangan::where('nama', 'Pendidikan Awal')->sole();
        $workplace = $ptj->tempatBertugas()->where('jenis', 'sektor')->firstOrFail();

        foreach ([
            ['ptj', $ptj, ['nama' => 'JPNT · nama paparan ujian']],
            ['aktiviti', $activity, ['nama' => 'Pendidikan Awal · nama paparan ujian', 'singkatan' => 'PA-UAT']],
            ['tempat-bertugas', $workplace, ['nama' => 'Sektor · nama paparan ujian']],
        ] as [$section, $reference, $values]) {
            $query = ['section' => $section, 'record' => $reference->id, 'q' => $reference->nama, 'page' => 1];
            $form = $this->get(route('organisational-references.edit', $query))->assertOk()->assertSee('Alasan pindaan');
            if (getenv('ABM_UI_CAPTURE') === '1') {
                $this->capture('org-edit-'.$section, $form->getContent());
            }
            $payload = $values + ['semakan' => $form->viewData('revision'), 'alasan' => 'Pembetulan label rujukan ujian'];
            $update = route('organisational-references.update', $query);
            $this->put($update, $payload)->assertRedirect(route('references', Arr::only($query, ['section', 'q', 'page'])));
            foreach ($values as $field => $value) {
                $this->assertSame($value, $reference->fresh()->{$field});
            }
            $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'organisation.reference.updated',
                'jenis_entiti' => $reference::class, 'id_entiti' => (string) $reference->id,
                'alasan' => 'Pembetulan label rujukan ujian']);
            $this->put($update, $payload)->assertConflict();
        }

        $this->assertSame('41620101', $ptj->fresh()->kod_ptj);
        $this->assertSame('Pendidikan Awal', $activity->fresh()->namaKanonik());
        $this->assertSame('Pendidikan Awal · nama paparan ujian', $activity->fresh()->nama);
        $bid = new \App\Models\Bidaan;
        $bid->forceFill(['ptj_id' => $ptj->id, 'aktiviti_kewangan_id' => $activity->id]);
        $bid->setRelation('kitaran', new Kitaran(['tahun' => 2028]));
        $bid->setRelation('aktivitiKewangan', $activity->fresh());
        $os = RujukanOs::where('butiran_perbelanjaan', 'Bekalan Alat Pejabat')->sole();
        $definition = app(\App\Services\KatalogDefinisiAnggaran::class)->untuk($os, $bid);
        $this->assertInstanceOf(\App\Services\DefinisiAlatPejabat::class, $definition);
        $this->assertSame('140.00', $definition->references()['Dakwat/ Toner Mesin Pencetak']['Canon (Black)']['kadar']);
        $this->seed([OrganisationalReferenceSeeder::class, TempatBertugasReferenceSeeder::class, OsReferenceSeeder::class]);
        $this->assertSame('JPNT · nama paparan ujian', $ptj->fresh()->nama);
        $this->assertSame('Pendidikan Awal · nama paparan ujian', $activity->fresh()->nama);
        $this->assertSame('Sektor · nama paparan ujian', $workplace->fresh()->nama);
        $this->assertDatabaseCount('tempat_bertugas', 581);
        $this->assertDatabaseHas('pemetaan_os', ['aktiviti_kewangan_id' => $activity->id, 'rujukan_os_id' => $os->id]);
        $this->assertSame($ptj->id, $workplace->fresh()->ptj_id);
    }

    public function test_organisation_reference_updates_reject_identity_and_access_changes(): void
    {
        $this->signedIn($this->registered());
        $ptj = Ptj::where('kod_ptj', '41620101')->sole();
        $activity = \App\Models\AktivitiKewangan::where('nama', 'Pendidikan Awal')->sole();
        $workplace = $ptj->tempatBertugas()->where('jenis', 'sektor')->firstOrFail();
        foreach ([
            ['ptj', $ptj, ['nama' => $ptj->nama, 'kod_ptj' => '12345678'], 'kod_ptj'],
            ['aktiviti', $activity, ['nama' => $activity->nama, 'singkatan' => $activity->singkatan,
                'nama_kanonik' => 'Identiti baharu'], 'nama_kanonik'],
            ['tempat-bertugas', $workplace, ['nama' => $workplace->nama, 'ptj_id' => 99001], 'ptj_id'],
        ] as [$section, $reference, $values, $locked]) {
            $args = ['section' => $section, 'record' => $reference->id];
            $form = $this->get(route('organisational-references.edit', $args))->assertOk();
            $this->putJson(route('organisational-references.update', $args),
                $values + ['semakan' => $form->viewData('revision'), 'alasan' => 'Ujian medan terkunci'])
                ->assertUnprocessable()->assertJsonValidationErrors($locked);
        }
        $this->assertDatabaseMissing('rekod_audit', ['tindakan' => 'organisation.reference.updated']);
    }

    public function test_superadmin_can_correct_structural_fields_only_before_first_use(): void
    {
        $this->signedIn($this->registered());
        $jpnt = Ptj::where('kod_ptj', '41620101')->sole();
        $ppd = Ptj::where('kategori', 'PPD')->firstOrFail();
        $ptj = Ptj::create(['kod_ptj' => 'TEST0001', 'nama' => 'Rujukan bebas ujian',
            'kategori' => 'PPD', 'daerah' => 'Dungun']);
        $ptjArgs = ['section' => 'ptj', 'record' => $ptj->id];
        $ptjUrl = route('organisational-references.update', $ptjArgs);
        $ptjForm = $this->get(route('organisational-references.edit', $ptjArgs))->assertOk()
            ->assertSee('name="kod_ptj"', false)->assertSee('name="daerah"', false);
        $payload = ['nama' => $ptj->nama, 'semakan' => $ptjForm->viewData('revision'), 'alasan' => 'Pembetulan sebelum guna'];
        $this->putJson($ptjUrl, $payload + ['kod_ptj' => $jpnt->kod_ptj])
            ->assertUnprocessable()->assertJsonValidationErrors('kod_ptj');
        $this->putJson($ptjUrl, $payload + ['kategori' => 'JPNT'])
            ->assertUnprocessable()->assertJsonValidationErrors('daerah');
        $this->put($ptjUrl, $payload + ['kod_ptj' => 'test0002', 'daerah' => 'Besut'])
            ->assertRedirect(route('references', 'ptj'));
        $this->assertSame('TEST0002', $ptj->fresh()->kod_ptj);
        $this->assertSame('Besut', $ptj->fresh()->daerah);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'organisation.reference.updated',
            'jenis_entiti' => Ptj::class, 'id_entiti' => (string) $ptj->id, 'alasan' => $payload['alasan']]);
        $this->putJson($ptjUrl, $payload + ['kod_ptj' => 'TEST0003'])->assertConflict();

        $ptjForm = $this->get(route('organisational-references.edit', $ptjArgs))->assertOk();
        $workplace = \App\Models\TempatBertugas::create(['ptj_id' => $ptj->id, 'nama' => 'Sektor bebas ujian', 'jenis' => 'sektor']);
        $this->putJson($ptjUrl, array_replace($payload, ['semakan' => $ptjForm->viewData('revision'), 'kategori' => 'SMK PTJ']))
            ->assertConflict();
        $this->assertSame('PPD', $ptj->fresh()->kategori);

        $placeArgs = ['section' => 'tempat-bertugas', 'record' => $workplace->id];
        $placeUrl = route('organisational-references.update', $placeArgs);
        $placeForm = $this->get(route('organisational-references.edit', $placeArgs))->assertOk()
            ->assertSee('name="ptj_id"', false)->assertSee('name="jenis"', false);
        $placePayload = ['nama' => $workplace->nama, 'semakan' => $placeForm->viewData('revision'), 'alasan' => 'Betulkan pemilik sebelum guna'];
        $this->putJson($placeUrl, $placePayload + ['ptj_id' => $jpnt->id, 'jenis' => 'sekolah_non_ptj'])
            ->assertUnprocessable()->assertJsonValidationErrors('ptj_id');
        $this->put($placeUrl, $placePayload + ['ptj_id' => $ppd->id, 'jenis' => 'sekolah_non_ptj'])
            ->assertRedirect(route('references', 'tempat-bertugas'));
        $this->assertSame($ppd->id, $workplace->fresh()->ptj_id);
        $this->assertSame('sekolah_non_ptj', $workplace->fresh()->jenis);

        $placeForm = $this->get(route('organisational-references.edit', $placeArgs))->assertOk();
        User::factory()->create(['ptj_id' => $ppd->id, 'tempat_bertugas_id' => $workplace->id]);
        $this->putJson($placeUrl, array_replace($placePayload, ['semakan' => $placeForm->viewData('revision'),
            'ptj_id' => $jpnt->id, 'jenis' => 'sektor']))->assertConflict();
        $this->assertSame($ppd->id, $workplace->fresh()->ptj_id);
        $this->get(route('organisational-references.edit', $placeArgs))->assertOk()->assertDontSee('name="ptj_id"', false);
    }

    public function test_reference_presentation_preserves_rate_precision_and_read_only_data(): void
    {
        $this->signedIn($this->registered());
        $rent = RujukanOs::where('butiran_perbelanjaan', 'Sewaan')->sole();
        $this->get(route('os-catalogue.source', ['os' => $rent->id, 'q' => 'Kadar diisi dalam Jadual Butiran']))
            ->assertOk()->assertSee('Kategori 1')->assertSee('Kaedah Kadar')
            ->assertSee('Kadar diisi dalam Jadual Butiran')->assertDontSee('USER_INPUT_KADAR');
        $this->assertSame('RM 2,790.00', \App\Services\PaparanSumberOs::nilai('GAJI MINIMUM', '2790.0'));
        $this->assertSame('RM 0.1234', \App\Services\PaparanSumberOs::nilai('Kadar (RM)', '0.1234'));
        $this->assertSame('—', \App\Services\PaparanSumberOs::nilai('Kadar (RM)', ''));
        $this->assertSame('010801', \App\Services\PaparanSumberOs::nilai('Kod Aktiviti', '010801'));

        $workplace = \App\Models\TempatBertugas::where('jenis', 'sekolah_non_ptj')->firstOrFail();
        $this->get(route('organisational-references.edit', ['section' => 'tempat-bertugas', 'record' => $workplace->id]))
            ->assertOk()->assertSee('Sekolah Bukan PTJ')->assertDontSee('sekolah_non_ptj');
        $managed = RujukanOs::where('butiran_perbelanjaan', 'Perjalanan Sara Hidup (Umum)')->sole();
        $this->get(route('os-rates.index', ['os' => $managed->id, 'kitaran' => 'asal']))
            ->assertOk()->assertSee('Rujukan asal (baca sahaja)')->assertDontSee('Pinda kadar Elaun Makan');
        $this->get(route('os-rates.index', ['os' => $managed->id]))->assertOk()->assertSee('Rujukan Semasa (Global)');
    }

    public function test_source_browser_distinguishes_managed_manual_and_reference_only_os(): void
    {
        $this->signedIn($this->registered());
        $manual = RujukanOs::where('butiran_perbelanjaan', 'Bekalan dan Bahan-bahan Lain')->sole();
        $fixed = RujukanOs::where('butiran_perbelanjaan', 'Bekalan Alat Pejabat')->sole();
        $managed = RujukanOs::where('butiran_perbelanjaan', 'Perjalanan Sara Hidup (Umum)')->sole();
        $excluded = RujukanOs::where('butiran_perbelanjaan', 'Pengajaran Bahasa Yang Diluluskan (POL)')->sole();
        $custom = RujukanOs::create(['kod_objek' => '27000', 'butiran_perbelanjaan' => 'Rujukan Baharu']);
        $context = ['q' => 'Bekalan Alat Pejabat', 'page' => 1];

        $this->get(route('references', ['section' => 'os', 'q' => $fixed->butiran_perbelanjaan]))
            ->assertOk()->assertSee('Kadar Rujukan Bekalan Alat Pejabat')
            ->assertSee(route('os-rates.index', ['os' => $fixed->id, 'senarai' => $context]));
        $this->get(route('os-rates.index', ['os' => $fixed->id, 'senarai' => $context]))
            ->assertOk()->assertSee('Lihat Sumber Asal')
            ->assertSee(route('os-catalogue.source', ['os' => $fixed->id, 'senarai' => $context]));
        $table = $this->get(route('os-catalogue.source', ['os' => $fixed->id, 'senarai' => $context]))
            ->assertOk()->assertSee('Kategori dan Kadar')->assertSee('Paparan baca sahaja')
            ->assertSee(route('references', ['section' => 'os'] + $context))->assertDontSee('Terbitkan Kadar');
        $this->assertSame(194, $table->viewData('rows')->total());
        $this->get(route('os-catalogue.source', ['os' => $fixed->id, 'q' => 'TIADA-REKOD-UJIAN']))
            ->assertOk()->assertSee('Tiada rekod sumber sepadan.');
        $this->get(route('os-catalogue.source', ['os' => $fixed->id, 'sumber' => '../../.env']))->assertNotFound();
        $this->get(route('os-catalogue.source', $manual))->assertOk()->assertSee('Panduan Touch ’n Go dan Kadar Manual');
        foreach ([$managed, $excluded, $custom] as $unavailable) {
            $this->get(route('os-catalogue.source', $unavailable))->assertNotFound();
        }
        $this->get(route('os-rates.index', ['os' => $managed->id]))->assertOk()->assertSee('Kadar Rujukan');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $this->capture('os-source-browser', $table->getContent());
        }
    }

    public function test_every_seeded_eligible_os_has_a_source_or_managed_rate_route(): void
    {
        $this->signedIn($this->registered());
        $catalogue = app(\App\Services\SumberRujukanOs::class);
        $eligible = RujukanOs::query()->untukPelaksanaan()->get();
        $capture = getenv('ABM_UI_CAPTURE') === '1';
        $this->assertCount(28, $eligible);
        $ratePages = $sourcePages = $articlePages = 0;
        foreach ($eligible as $os) {
            $label = $os->butiran_perbelanjaan;
            $managed = $os->adaKadarTerurus()
                || \App\Services\RujukanKadarUmum::supports($os)
                || \App\Services\RujukanKadarBerkongsi::family($os) !== null;
            $sources = $catalogue->sourcesFor($os);
            $this->assertTrue($managed || $sources !== [], $label);
            if ($managed) {
                $page = $this->get(route('os-rates.index', ['os' => $os->id]))
                    ->assertOk()->assertSee('os-rate-table', false);
                $ratePages++;
                if ($capture) {
                    $this->capture('os-inset-audit-rate-'.$os->kod_objek.'-'.$os->id, $page->getContent());
                }
            }
            foreach ($sources as $source => [$sourceTitle, $filename]) {
                $page = $this->get(route('os-catalogue.source', ['os' => $os->id, 'sumber' => $source]))
                    ->assertOk()->assertSee('Paparan baca sahaja bagi sumber asal');
                $sourcePages++;
                if (str_ends_with($filename, '.md')) {
                    $articlePages++;
                    $original = \Illuminate\Support\Str::markdown(file_get_contents(base_path('docs/references/'.$filename)),
                        ['html_input' => 'strip', 'allow_unsafe_links' => false]);
                    $expected = strtr($original, [
                        '<h1>' => '<h3>', '</h1>' => '</h3>', '<h2>' => '<h4>', '</h2>' => '</h4>',
                        '<h3>' => '<h5>', '</h3>' => '</h5>', '<h4>' => '<h6>', '</h4>' => '</h6>',
                        '<h5>' => '<h6>', '</h5>' => '</h6>',
                    ]);
                    $page->assertViewHas('article', $expected);
                    $this->assertSame(1, preg_match_all('/<h1(?:\s|>)/i', $page->getContent()), $sourceTitle);
                    $this->assertStringContainsString('<h3>', $expected, $sourceTitle);
                    $this->assertDoesNotMatchRegularExpression('/<h[12](?:\s|>)/i', $expected, $sourceTitle);
                }
                if ($capture) {
                    $this->capture('os-inset-audit-source-'.$os->kod_objek.'-'.$os->id.'-'.$source, $page->getContent());
                }
            }
        }
        $this->assertSame(19, $ratePages);
        $this->assertSame(35, $sourcePages);
        $this->assertSame(6, $articlePages);
        $excluded = RujukanOs::query()->where('dikecualikan', true)->get();
        $this->assertCount(2, $excluded);
        foreach ($excluded as $os) {
            $this->get(route('os-catalogue.source', ['os' => $os->id]))->assertNotFound();
            $this->get(route('os-rates.index', ['os' => $os->id]))->assertNotFound();
        }
        if ($capture) {
            foreach ([1, 2] as $offset) {
                $page = $this->get(route('references', ['section' => 'os', 'page' => $offset]))->assertOk();
                $this->capture('os-inset-audit-list-'.$offset, $page->getContent());
            }
        }
    }

    public function test_os_reference_pager_recovers_from_page_outside_current_results(): void
    {
        $this->signedIn($this->registered());
        $query = ['status' => 'tersedia', 'susun' => 'kod-turun', 'q' => '0'];
        for ($code = 99001; $code <= 99006; $code++) {
            RujukanOs::create(['kod_objek' => (string) $code, 'butiran_perbelanjaan' => 'Rujukan Ujian '.$code]);
        }
        $firstUrl = route('references', ['section' => 'os'] + $query);
        $secondUrl = route('references', ['section' => 'os'] + $query + ['page' => 2]);
        $first = $this->get($firstUrl)->assertOk()->assertSee('Halaman 1 daripada 2')->assertSee('aria-disabled="true">Sebelumnya', false);
        $this->assertSame('99006', $first->viewData('records')->items()[0]->kod_objek);
        $this->assertSame($secondUrl, $first->viewData('records')->nextPageUrl());
        $second = $this->get($secondUrl)->assertOk()->assertSee('Halaman 2 daripada 2')->assertSee('aria-disabled="true">Seterusnya', false);
        $this->assertSame($firstUrl.'&page=1', $second->viewData('records')->previousPageUrl());
        $this->get($firstUrl.'&page=9')->assertRedirect($secondUrl);
        $this->get(route('references', ['section' => 'os', 'q' => 'NO_MATCH_126', 'page' => 9]))
            ->assertRedirect(route('references', ['section' => 'os', 'q' => 'NO_MATCH_126']));
        if (getenv('ABM_UI_CAPTURE') === '1') {
            foreach (['os-list-after' => $first, 'os-list-after-next' => $second] as $name => $response) {
                $this->capture($name, $response->getContent());
            }
        }
    }

    public function test_superadmin_can_manage_an_unused_os_without_changing_existing_references(): void
    {
        $this->signedIn($this->registered());
        $query = ['status' => 'tersedia', 'susun' => 'kod-turun', 'q' => 'Ujian OS', 'page' => 2];
        $listing = route('references', ['section' => 'os'] + $query);
        $form = $this->get(route('os-catalogue.create', $query))->assertOk()->assertSee('Tambah OS');
        $this->postJson(route('os-catalogue.store'), ['kod_objek' => 99000, 'butiran_perbelanjaan' => 'Ujian OS'])
            ->assertUnprocessable()->assertJsonValidationErrors('kod_objek');
        for ($code = 99000; $code <= 99024; $code++) {
            RujukanOs::create(['kod_objek' => (string) $code, 'butiran_perbelanjaan' => 'Ujian OS '.$code]);
        }
        $input = ['kod_objek' => '98000', 'butiran_perbelanjaan' => 'Ujian OS terakhir'];
        $this->post(route('os-catalogue.store', $query), $input)->assertRedirect($listing);
        $os = RujukanOs::where('kod_objek', '98000')->sole();
        $this->postJson(route('os-catalogue.store'), $input)->assertUnprocessable()->assertJsonValidationErrors('butiran_perbelanjaan');
        $editUrl = route('os-catalogue.edit', [$os] + $query);
        $editForm = $this->get($editUrl)->assertOk()->assertSee('Ujian OS terakhir');
        $update = route('os-catalogue.update', [$os] + $query);
        $this->put($update, $input + ['semakan' => str_repeat('0', 64)])->assertConflict();
        $this->put($update, ['kod_objek' => '98000', 'butiran_perbelanjaan' => 'Ujian OS dipinda', 'semakan' => $os->semakanIdentiti()])
            ->assertRedirect($listing);
        $second = $this->get($listing)->assertOk()->assertSee('Ujian OS dipinda')->assertSee('Halaman 2 daripada 2');
        $confirm = $this->get(route('os-catalogue.delete-form', [$os] + $query))->assertOk()->assertSee('Sahkan Padam');
        $delete = route('os-catalogue.destroy', [$os] + $query);
        $this->deleteJson($delete, ['semakan' => $os->fresh()->semakanIdentiti()])->assertUnprocessable();
        $this->delete($delete, ['semakan' => $os->fresh()->semakanIdentiti(), 'disahkan' => '1'])->assertRedirect($listing);
        $lastPage = route('references', ['section' => 'os'] + array_diff_key($query, ['page' => true]));
        $this->get($listing)->assertRedirect($lastPage);
        $this->get($lastPage)->assertOk()->assertSee('OS dipadam.')->assertDontSee('Ujian OS dipinda');
        $this->assertDatabaseMissing('rujukan_os', ['id' => $os->id]);
        $this->assertDatabaseHas('rekod_audit', ['tindakan' => 'os.reference.deleted', 'id_entiti' => (string) $os->id]);
        if (getenv('ABM_UI_CAPTURE') === '1') {
            foreach (['os-catalogue-create' => $form, 'os-catalogue-edit' => $editForm,
                'os-catalogue-last-row' => $second, 'os-catalogue-confirm-delete' => $confirm] as $name => $response) {
                $this->capture($name, $response->getContent());
            }
        }
    }

    public function test_os_catalogue_protects_linked_rows_and_scope_for_rate_navigation(): void
    {
        $this->signedIn($this->registered());
        $os = RujukanOs::where('kod_objek', '21000')->where('butiran_perbelanjaan', 'Perjalanan Sara Hidup (Sukan)')->sole();
        $listing = $this->get(route('references', ['section' => 'os', 'q' => '21000']))->assertOk();
        $url = route('os-rates.index', ['os' => $os->id, 'senarai' => ['q' => '21000', 'page' => 1]]);
        $listing->assertSee('href="'.e($url).'"', false);
        $rates = $this->get($url)->assertOk()->assertSee('Perjalanan Sara Hidup (Sukan)')
            ->assertSee('Rujukan ini dikongsi')->assertSee('name="os" value="'.$os->id.'"', false);
        $personnel = RujukanOs::where('kod_objek', '11000')->where('butiran_perbelanjaan', 'Gaji dan Upahan')->sole();
        $this->get(route('os-rates.index', ['os' => $personnel->id]))->assertOk()->assertSee('Gaji Median');
        // Medical prices are per-bid inputs, not shared fixed rates. Keep the
        // negative route-scope check for a genuinely unsupported rate identity.
        $other = RujukanOs::where('kod_objek', '15000')->where('butiran_perbelanjaan', 'Bayaran Perubatan')->sole();
        $this->get(route('os-rates.index', ['os' => $other->id]))->assertNotFound();
        $this->get(route('os-catalogue.edit', $os))->assertOk()->assertSee('Nama Paparan')->assertSee('Rujukan asal');
        $this->get(route('os-catalogue.delete-form', $os))->assertConflict();
        $this->delete(route('os-catalogue.destroy', $os), ['semakan' => $os->semakanIdentiti(), 'disahkan' => 1])->assertConflict();
        $this->put(route('os-catalogue.update', $os), [
            'kod_objek' => $os->kod_objek, 'butiran_perbelanjaan' => 'Cuba ubah label', 'semakan' => $os->semakanIdentiti(),
        ])->assertConflict();
        $this->assertDatabaseHas('rujukan_os', ['id' => $os->id, 'butiran_perbelanjaan' => $os->butiran_perbelanjaan]);
        $this->put(route('os-catalogue.update',$os),['nama_paparan'=>'Label Sukan Ujian','semakan'=>$os->semakanIdentiti(),'alasan'=>'Ujian label'])->assertRedirect();
        $this->assertDatabaseHas('rujukan_os',['id'=>$os->id,'butiran_perbelanjaan'=>$os->butiran_perbelanjaan,'nama_paparan'=>'Label Sukan Ujian']);
        $this->get(route('references',['section'=>'os','q'=>'Label Sukan Ujian']))->assertOk()->assertSee('Label Sukan Ujian');
        $this->get($url)->assertOk()->assertSee('Label Sukan Ujian');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $this->capture('os-catalogue-rate-rows', $listing->getContent());
            $this->capture('os-catalogue-context', $rates->getContent());
        }
    }

    public function test_os_rates_use_compact_paging_and_keep_cycle_variant_and_filters_on_return(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2028-05-15 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->signedIn($this->registered());
        $os = RujukanOs::where('kod_objek', '21000')->where('butiran_perbelanjaan', 'Perjalanan Sara Hidup (Sukan)')->sole();
        $cycle = Kitaran::create(['tahun' => 2028]);
        $phase = \App\Models\Fasa::forceCreate([
            'kitaran_id' => $cycle->id, 'tahun_kitaran' => 2028, 'jenis' => 'bidaan_awal',
            'tarikh_mula' => '2028-05-01', 'tarikh_tamat' => '2028-05-31', 'jenis_skop' => 'global',
            'dibuka' => true, 'pernah_dibuka' => true,
        ]);
        $phase->skop()->create(['jenis_skop' => 'global']);
        $query = ['os' => $os->id, 'senarai' => ['q' => '21000', 'status' => 'tersedia', 'susun' => 'kod-turun'],
            'kategori' => 'Penginapan', 'kitaran' => $cycle->id];
        $firstUrl = route('os-rates.index', $query);
        $secondUrl = route('os-rates.index', $query + ['page' => 2]);
        $first = $this->get($firstUrl)->assertOk()->assertSee('32 kadar rujukan')->assertSee('Halaman 1 daripada 2')
            ->assertSee('aria-disabled="true">Sebelumnya', false);
        $this->assertSame($secondUrl, $first->viewData('records')->nextPageUrl());
        $second = $this->get($secondUrl)->assertOk()->assertSee('Halaman 2 daripada 2')->assertSee('aria-disabled="true">Seterusnya', false);
        $this->assertSame($firstUrl.'&page=1', $second->viewData('records')->previousPageUrl());
        $this->get($firstUrl.'&page=9')->assertRedirect($secondUrl);
        $empty = $this->get(route('os-rates.index', $query + ['lokasi' => 'Semenanjung/ Sabah/ Sarawak/ WP Labuan']))
            ->assertOk()->assertSee('Tiada kadar sepadan dengan penapis.');
        $edit = route('os-rates.edit', [$cycle, 'padanan' => '1|Penginapan|Sabah/ Sarawak/ WP Labuan']
            + Arr::except($query, 'kitaran') + ['page' => 2]);
        $this->get($edit)->assertOk()->assertSee('Kembali ke Kadar Rujukan')->assertSee('page=2');
        $this->assertDatabaseCount('penerbitan_kadar_os21000', 0);
        if (getenv('ABM_UI_CAPTURE') === '1') {
            foreach (['os-rates-compact-first' => $first, 'os-rates-compact-last' => $second,
                'os-rates-compact-empty' => $empty] as $name => $response) {
                $this->capture($name, $response->getContent());
            }
        }
    }

    public function test_reference_search_is_scoped_and_preserves_pagination(): void
    {
        $this->signedIn($this->registered());
        $this->get('/pentadbiran/rujukan/ptj?q=41620101')->assertOk()->assertSee('JPNT')->assertDontSee('PPD Dungun');
        $this->get('/pentadbiran/rujukan/aktiviti?q=Pentadbiran%20Negeri')->assertOk()->assertSee('Pengurusan Pentadbiran Negeri');
        $this->get('/pentadbiran/rujukan/tempat-bertugas?q=41620101')->assertOk()->assertSee('JPNT');
        $this->get('/pentadbiran/rujukan/os?q=11000')->assertOk()->assertSee('11000');
        $filtered = $this->get('/pentadbiran/rujukan/ptj?q=SMK')->assertOk()->assertSee('q=SMK', false);
        $empty = $this->get('/pentadbiran/rujukan/ptj?q=NO_MATCH_079')->assertOk()->assertSee('Tiada rekod sepadan')->assertSee('Set Semula');
        $this->get('/pentadbiran/rujukan/ptj?q%5B%5D=invalid')->assertOk()->assertSee('70 rekod');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $this->capture('references-filtered', $filtered->getContent());
            $this->capture('references-no-results', $empty->getContent());
        }
    }

    public function test_idle_and_absolute_expiry_are_server_enforced(): void
    {
        $user = $this->registered();
        $this->signedIn($user);
        $this->withSession(['abm_last_activity' => now()->subMinutes(30)->timestamp])->get('/utama')->assertRedirect('/login');
        $this->signedIn($user);
        $this->withSession(['abm_authenticated_at' => now()->subHours(8)->timestamp])->get('/utama')->assertRedirect('/login');
    }

    public function test_explicit_renewal_does_not_reset_absolute_authentication_time(): void
    {
        $user = $this->registered();
        $this->signedIn($user);
        $initial = now()->subHours(2)->timestamp;
        $this->withSession(['abm_authenticated_at' => $initial])->post('/sesi/teruskan')->assertRedirect('/utama');
        $this->assertSame($initial, session('abm_authenticated_at'));
        $user->forceFill(['is_active' => false])->save();
        $this->get('/utama')->assertRedirect('/login');
    }

    public function test_logout_is_post_only_and_invalidates_the_current_session(): void
    {
        $user = $this->registered();
        $this->signedIn($user);
        $this->get('/logout')->assertStatus(405);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull(session('abm_authenticated_at'));
    }

    public function test_login_feedback_remains_escaped_and_configured_link_uses_existing_google_route(): void
    {
        $this->google();
        $ready = $this->get('/login')->assertOk()->assertSee('href="'.route('google.redirect').'"', false);
        $errors = ['default' => ['format' => ':message', 'messages' => ['login' => ['Akses akaun tidak dibenarkan. <script>private</script>']]]];
        $failed = $this->withSession(['errors' => $errors])->get('/login')->assertOk()
            ->assertSee('Akses akaun tidak dibenarkan.')->assertDontSee('<script>private</script>', false);
        $status = $this->withSession(['errors' => [], 'status' => 'Sesi telah tamat. Sila log masuk semula.'])->get('/login')->assertOk()
            ->assertSee('Sesi telah tamat.');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            foreach (['login-ready'=>$ready,'login-error'=>$failed,'login-status'=>$status] as $name=>$response) {
                $this->capture($name, $response->getContent());
            }
        }
    }

    public function test_empty_admin_views_keep_existing_scopes_and_recovery_controls(): void
    {
        $this->signedIn($this->registered());
        $cycle = $this->get('/pentadbiran/kitaran')->assertOk()->assertSee('Tiada Kitaran ditemui.');
        $filtered = $this->get('/pentadbiran/pengguna?q=NO_MATCH_022')->assertOk()->assertSee('Tiada pengguna ditemui.')->assertSee('Set Semula');
        if (getenv('ABM_UI_CAPTURE') === '1') {
            $this->capture('cycles-empty',$cycle->getContent());
            $this->capture('users-empty',$filtered->getContent());
        }
    }

    public function test_reference_required_markers_match_editable_fields_and_link_errors(): void
    {
        $this->signedIn($this->registered());
        $ptj = Ptj::where('kod_ptj', '41620101')->sole();
        $activity = \App\Models\AktivitiKewangan::where('nama', 'Pendidikan Awal')->sole();
        $workplace = $ptj->tempatBertugas()->where('jenis', 'sektor')->firstOrFail();
        $mapping = \App\Models\PemetaanOs::query()->firstOrFail();
        $usedOs = RujukanOs::where('kod_objek', '21000')->where('butiran_perbelanjaan', 'Perjalanan Sara Hidup (Sukan)')->sole();
        $unusedOs = RujukanOs::create(['kod_objek' => '98000', 'butiran_perbelanjaan' => 'Rujukan OS ujian']);
        $unusedPtj = Ptj::create(['kod_ptj' => 'UAT189P1', 'nama' => 'PTJ Ujian A06', 'kategori' => 'PPD', 'daerah' => 'Besut']);
        $unusedWorkplace = \App\Models\TempatBertugas::create(['nama' => 'Sektor Ujian A06', 'jenis' => 'sektor', 'ptj_id' => $ptj->id]);

        $cases = [
            'create-os' => [route('os-catalogue.create'), ['os-code', 'os-name']],
            'edit-unused-os' => [route('os-catalogue.edit', $unusedOs), ['os-code', 'os-name']],
            'edit-linked-os' => [route('os-catalogue.edit', $usedOs), ['os-display-name', 'os-display-reason']],
            'create-ptj' => [route('organisational-references.create', 'ptj'), ['org-kod_ptj', 'org-nama', 'org-kategori', 'org-daerah', 'org-reason']],
            'create-aktiviti' => [route('organisational-references.create', 'aktiviti'), ['org-nama', 'org-reason']],
            'create-tempat-bertugas' => [route('organisational-references.create', 'tempat-bertugas'), ['org-nama', 'org-jenis', 'org-ptj_id', 'org-reason']],
            'edit-ptj' => [route('organisational-references.edit', ['ptj', $ptj->id]), ['org-nama', 'org-reason']],
            'edit-aktiviti' => [route('organisational-references.edit', ['aktiviti', $activity->id]), ['org-nama', 'org-reason']],
            'edit-tempat-bertugas' => [route('organisational-references.edit', ['tempat-bertugas', $workplace->id]), ['org-nama', 'org-reason']],
            'edit-unused-ptj' => [route('organisational-references.edit', ['ptj', $unusedPtj->id]), ['org-kod_ptj', 'org-nama', 'org-kategori', 'org-daerah', 'org-reason']],
            'edit-unused-tempat-bertugas' => [route('organisational-references.edit', ['tempat-bertugas', $unusedWorkplace->id]), ['org-nama', 'org-jenis', 'org-ptj_id', 'org-reason']],
            'structure-ptj' => [route('structure.form', ['ptj', $ptj->id]), ['kod_ptj', 'kategori', 'daerah', 'reason']],
            'structure-tempat-bertugas' => [route('structure.form', ['tempat-bertugas', $workplace->id]), ['jenis', 'ptj', 'reason']],
            'structure-pemetaan' => [route('structure.form', ['pemetaan', $mapping->id]), ['kod_aktiviti', 'reason']],
        ];
        foreach ($cases as $name => [$url, $required]) {
            $page = $this->get($url)->assertOk();
            $dom = new \DOMDocument();
            $dom->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $inputs = $xpath->query('//main//form//*[self::input or self::select or self::textarea][@required and not(@disabled) and not(@readonly)]');
            $actual = [];
            foreach ($inputs as $control) {
                $actual[] = $control->getAttribute('id');
                $this->assertSame(1, $xpath->query('//label[@for="'.$control->getAttribute('id').'"]//span[@class="required" and @aria-hidden="true" and normalize-space(.)="*"]')->length, $name);
            }
            $this->assertEqualsCanonicalizing($required, $actual, $name);
            $this->assertSame(count($required), $xpath->query('//main//form//label//span[@class="required"]')->length, $name);
            if (str_ends_with($name, 'aktiviti')) {
                $this->assertSame(1, $xpath->query('//input[@id="org-singkatan" and not(@required)]')->length, $name);
                $this->assertStringContainsString('(pilihan)', $xpath->query('//label[@for="org-singkatan"]')->item(0)->textContent, $name);
            }
            if (getenv('ABM_UI_CAPTURE') === '1') {
                $this->capture('required-markers-'.$name, $page->getContent());
            }
        }

        // Exercise Laravel's real validation redirect, including the session
        // error-bag lifecycle. All payloads are deliberately invalid.
        foreach ([
            ['edit-linked-os', 'PUT', route('os-catalogue.update', $usedOs),
                ['nama_paparan' => '', 'alasan' => '', 'semakan' => $usedOs->semakanIdentiti()],
                ['nama_paparan', 'alasan'], ['os-display-name', 'os-display-reason']],
            ['structure-ptj', 'POST', route('structure.preview', ['ptj', $ptj->id]),
                [], ['kategori', 'alasan'], ['kategori', 'reason']],
            ['structure-tempat-bertugas', 'POST', route('structure.preview', ['tempat-bertugas', $workplace->id]),
                [], ['jenis', 'ptj_id', 'alasan'], ['jenis', 'ptj', 'reason']],
        ] as [$case, $method, $submit, $payload, $fields, $ids]) {
            $url = $cases[$case][0];
            $this->from($url)->call($method, $submit, $payload)
                ->assertRedirect($url)->assertSessionHasErrors($fields);
            $errors = session()->get('errors');
            $this->assertInstanceOf(\Illuminate\Support\ViewErrorBag::class, $errors);
            $page = $this->get($url)->assertOk();
            // The array session test driver does not reliably carry the flash
            // bag across sequential requests. Bind the actual validation
            // response's error bag to the same view, not synthetic messages.
            $html = $page->original->with('errors', $errors)->render();
            $dom = new \DOMDocument();
            $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            foreach ($ids as $id) {
                $this->assertSame(1, $xpath->query('//*[@id="'.$id.'" and @aria-invalid="true" and @aria-describedby="'.$id.'-error"]')->length, $case.' '.$id);
                $this->assertSame(1, $xpath->query('//*[@id="'.$id.'-error"]')->length, $case.' '.$id);
            }
        }
    }


    private function capture(string $name, string $html): void
    {
        $directory = storage_path('app/ui-qa');
        if (! is_dir($directory)) { mkdir($directory, 0775, true); }
        file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost', 'http://127.0.0.1:4173', $html));
        copy(public_path('abm.css'), $directory.'/abm.css');
        copy(public_path('abm.js'), $directory.'/abm.js');
        copy(public_path('jata-negara.png'), $directory.'/jata-negara.png');
        copy(public_path('google-mark.svg'), $directory.'/google-mark.svg');
    }
}
