<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\Ptj;
use App\Models\User;
use App\Services\PeristiwaKeselamatan;
use Database\Seeders\OrganisationalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PeristiwaKeselamatanTest extends TestCase
{
    use RefreshDatabase;

    private function actor(Peranan $role): User
    {
        $this->seed(OrganisationalReferenceSeeder::class);
        $user = User::factory()->create(['name' => 'Pengguna Sintetik']);
        $user->forceFill(['is_active'=>true, 'ptj_id'=>Ptj::where('kategori','JPNT')->firstOrFail()->id,
            'google_subject'=>'synthetic-subject-'.$user->id])->save();
        $user->penugasanPeranan()->create(['peranan'=>$role]);
        return $user->fresh();
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user->fresh())->withSession(['abm_access_revision'=>$user->fresh()->access_revision,
            'abm_authenticated_at'=>now()->timestamp,'abm_last_activity'=>now()->timestamp]);
    }

    private function table()
    {
        return DB::table('peristiwa_keselamatan');
    }

    public function test_rejected_oauth_is_redacted_aggregated_and_flags_once_without_sending(): void
    {
        $this->travelTo(now()->startOfHour());
        Mail::fake(); Notification::fake();
        Http::preventStrayRequests(); Http::fake();
        config(['google.client_id'=>'synthetic-client','google.client_secret'=>'synthetic-secret',
            'google.redirect_uri'=>'http://localhost/auth/google/callback','google.workspace_domains'=>['example.test']]);
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.77']);
        for ($i=1; $i<=4; $i++) {
            $this->get('/auth/google/callback?code=synthetic-private-code&state=synthetic-private-state')->assertRedirect('/login');
        }
        $row=$this->table()->sole();
        $this->assertSame('sign_in_rejected',$row->event_type);
        $this->assertSame(4,(int)$row->occurrences);
        $this->assertNull($row->actor_id);
        $this->assertNull($row->alert_required_at);
        $this->get('/auth/google/callback?code=synthetic-private-code&state=synthetic-private-state')->assertRedirect('/login');
        $alert=$this->table()->sole();
        $this->assertNotNull($alert->alert_required_at);
        $this->assertSame('superadmin',$alert->alert_audience);
        $this->travel(1)->seconds();
        $this->get('/auth/google/callback?code=synthetic-private-code&state=synthetic-private-state')->assertRedirect('/login');
        $later=$this->table()->sole();
        $this->assertSame($alert->alert_required_at,$later->alert_required_at);
        $this->assertSame(6,(int)$later->occurrences);
        $stored=json_encode($later, JSON_THROW_ON_ERROR);
        foreach(['synthetic-private-code','synthetic-private-state','192.0.2.77','synthetic-secret'] as $secret) {
            $this->assertStringNotContainsString($secret,$stored);
        }
        $this->travel(15)->minutes();
        $this->get('/auth/google/callback?code=synthetic-private-code&state=synthetic-private-state')->assertRedirect('/login');
        $this->assertDatabaseCount('peristiwa_keselamatan',2);
        $this->assertSame(1,$this->table()->whereNotNull('alert_required_at')->count());
        Http::assertNothingSent(); Mail::assertNothingSent(); Notification::assertNothingSent();
        $this->assertGuest();
    }

    public function test_register_is_superadmin_only_and_denials_are_counted_not_granted(): void
    {
        $this->get('/pentadbiran/peristiwa-keselamatan')->assertRedirect('/login');
        $this->assertDatabaseCount('peristiwa_keselamatan',0);
        $admin=$this->actor(Peranan::Superadmin);
        $this->signIn($admin);
        $entry=$this->get('/pentadbiran/pengguna')->assertOk()->assertSee('Peristiwa Keselamatan');
        $this->capture('security-events-users',$entry);
        $empty=$this->get('/pentadbiran/peristiwa-keselamatan')->assertOk()->assertSee('Tiada peristiwa keselamatan.');
        $this->capture('security-events-empty',$empty);
        $monitor=$this->actor(Peranan::PemantauBidaan);
        $this->signIn($monitor);
        $this->get('/utama')->assertOk()->assertDontSee('/pentadbiran/peristiwa-keselamatan');
        for ($i=1; $i<=5; $i++) {
            $this->get('/pentadbiran/peristiwa-keselamatan')->assertForbidden();
        }
        $row=$this->table()->sole();
        $this->assertSame('access_denied',$row->event_type);
        $this->assertSame($monitor->id,(int)$row->actor_id);
        $this->assertSame(5,(int)$row->occurrences);
        $this->assertNotNull($row->alert_required_at);
        $this->assertDatabaseCount('rekod_audit',0);
        $this->signIn($admin);
        $response=$this->get('/pentadbiran/peristiwa-keselamatan?paparan=perhatian')->assertOk()
            ->assertSee('Akses ditolak')->assertSee('Perlu Perhatian')->assertDontSee($row->group_key)
            ->assertDontSee($monitor->email);
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->get('/pentadbiran/peristiwa-keselamatan?paparan[]=semua')->assertSessionHasErrors('paparan');
        $this->assertDatabaseCount('peristiwa_keselamatan',1);
    }

    public function test_real_admin_mutations_emit_durable_attributed_attention_markers_atomically(): void
    {
        Mail::fake(); Notification::fake();
        $admin=$this->actor(Peranan::Superadmin);
        $target=$this->actor(Peranan::PemantauBidaan);
        $this->signIn($admin);
        $base=['name'=>$target->name,'email'=>$target->email,'is_active'=>'1','ptj_id'=>$target->ptj_id,
            'access_revision'=>$target->access_revision,'reason'=>'Synthetic approved access change'];
        $grant=$base+['roles'=>['superadmin'=>['enabled'=>'1','rows'=>[]]]];
        $this->put('/pentadbiran/pengguna/'.$target->id,$grant)->assertRedirect();
        $event=$this->table()->where('event_type','superadmin_granted')->sole();
        $this->assertSame($admin->id,(int)$event->actor_id);
        $this->assertSame($target->id,(int)$event->target_id);
        $this->assertSame('superadmin',$event->alert_audience);
        $this->assertNotNull($event->audit_id);
        $this->assertDatabaseHas('rekod_audit',['id'=>$event->audit_id,'tindakan'=>'access.user_updated']);
        $this->put('/pentadbiran/pengguna/'.$target->id,$grant)->assertStatus(409);
        $this->assertDatabaseCount('peristiwa_keselamatan',1);

        $rev=$target->fresh()->access_revision;
        $remove=array_replace($base,['access_revision'=>$rev,'roles'=>['pemantau_bidaan'=>['enabled'=>'1','rows'=>[['selected'=>'1']]]]]);
        $this->put('/pentadbiran/pengguna/'.$target->id,$remove)->assertRedirect();
        $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'superadmin_removed','target_id'=>$target->id,'alert_audience'=>'superadmin']);
        $this->post('/pentadbiran/pengguna/'.$target->id.'/tamatkan-sesi',[
            'access_revision'=>$target->fresh()->access_revision,'reason'=>'Synthetic forced session termination'])->assertRedirect();
        $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'sessions_revoked','actor_id'=>$admin->id,'target_id'=>$target->id,'alert_audience'=>'superadmin']);
        $deactivate=array_replace($remove,['is_active'=>'0','access_revision'=>$target->fresh()->access_revision]);
        $this->put('/pentadbiran/pengguna/'.$target->id,$deactivate)->assertRedirect();
        $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'account_deactivated','actor_id'=>$admin->id,'target_id'=>$target->id,'alert_audience'=>'affected_user']);
        $this->assertSame(4,$this->table()->whereNotNull('alert_required_at')->count());
        $populated=$this->get('/pentadbiran/peristiwa-keselamatan?paparan=perhatian')->assertOk()
            ->assertSee('Peranan Superadmin diberikan')->assertSee('Peranan Superadmin ditarik balik')
            ->assertSee('Sesi pengguna ditamatkan')->assertSee('Akaun dinyahaktifkan')
            ->assertDontSee('Synthetic approved access change');
        $this->capture('security-events-populated',$populated);
        Mail::assertNothingSent(); Notification::assertNothingSent();
    }

    public function test_ordinary_logout_and_self_service_termination_do_not_trigger_critical_alerts(): void
    {
        $user=$this->actor(Peranan::Superadmin);
        $this->signIn($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'signed_out','actor_id'=>$user->id,'alert_required_at'=>null]);
        $this->signIn($user);
        $this->post('/sesi/keluar-semua')->assertRedirect('/login');
        $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'all_devices_signed_out','actor_id'=>$user->id,'alert_required_at'=>null]);
        $this->assertSame(0,$this->table()->whereNotNull('alert_required_at')->count());
    }

    public function test_oauth_rate_limit_and_successful_sign_in_are_recorded_without_false_claims(): void
    {
        Mail::fake(); Notification::fake();
        $this->travelTo(now()->startOfHour());
        $user=$this->actor(Peranan::Superadmin);
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.121']);
        config(['google.client_id'=>'synthetic-client','google.client_secret'=>'synthetic-secret',
            'google.redirect_uri'=>'http://localhost/auth/google/callback','google.workspace_domains'=>['example.test']]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token'=>Http::response(['access_token'=>'synthetic-provider-token']),
            'https://openidconnect.googleapis.com/v1/userinfo'=>Http::response([
                'sub'=>$user->google_subject,'email'=>$user->email,'email_verified'=>true,'hd'=>'example.test',
            ]),
        ]);
        // Redirect-only OAuth requests are limited by existing middleware; real provider is never contacted.
        for ($i=1; $i<=10; $i++) {
            $this->get('/auth/google')->assertRedirect();
        }
        for ($i=1; $i<=5; $i++) {
            $this->get('/auth/google')->assertStatus(429);
        }
        $event=$this->table()->where('event_type','oauth_throttled')->sole();
        $this->assertSame(5,(int)$event->occurrences);
        $this->assertNotNull($event->alert_required_at);
        Http::assertNothingSent();

        $this->travel(2)->minutes();
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.122']);
        $this->withSession(['google_flow'=>['state'=>'synthetic-valid-state','verifier'=>str_repeat('a',64),'issued_at'=>now()->timestamp]])
            ->get('/auth/google/callback?code=synthetic-server-code&state=synthetic-valid-state')->assertRedirect('/utama');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(\App\Services\SecurityAlertDelivery::fingerprint($user->email), $user->fresh()->security_email_fingerprint);
        $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'signed_in','actor_id'=>$user->id,'alert_required_at'=>null]);
        $this->assertSame(1,$this->table()->whereNotNull('alert_required_at')->count());
        Mail::assertNothingSent(); Notification::assertNothingSent();
    }

    public function test_unavailable_event_store_does_not_change_rejected_oauth_outcome(): void
    {
        Http::preventStrayRequests(); Http::fake();
        config(['google.client_id'=>'synthetic-client','google.client_secret'=>'synthetic-secret',
            'google.redirect_uri'=>'http://localhost/auth/google/callback','google.workspace_domains'=>['example.test']]);
        // Test-only transaction: simulate an unavailable security-event table.
        DB::statement('ALTER TABLE peristiwa_keselamatan RENAME TO unavailable_security_events_test');
        try {
            $this->get('/auth/google/callback?code=synthetic-denied&state=wrong')->assertRedirect('/login');
            $this->assertGuest();
            Http::assertNothingSent();
        } finally {
            DB::statement('ALTER TABLE unavailable_security_events_test RENAME TO peristiwa_keselamatan');
        }
        $this->assertDatabaseCount('peristiwa_keselamatan',0);
    }

    public function test_audit_rollback_removes_privileged_change_and_attention_marker_together(): void
    {
        $admin=$this->actor(Peranan::Superadmin);
        $target=$this->actor(Peranan::PemantauBidaan);
        $this->signIn($admin);
        DB::beginTransaction();
        try {
            $this->put('/pentadbiran/pengguna/'.$target->id,[
                'name'=>$target->name,'email'=>$target->email,'is_active'=>'1','ptj_id'=>$target->ptj_id,
                'access_revision'=>$target->access_revision,'reason'=>'Synthetic transaction rollback',
                'roles'=>['superadmin'=>['enabled'=>'1','rows'=>[]]],
            ])->assertRedirect();
            $this->assertDatabaseHas('peristiwa_keselamatan',['event_type'=>'superadmin_granted','target_id'=>$target->id]);
        } finally { DB::rollBack(); }
        $this->assertDatabaseCount('peristiwa_keselamatan',0);
        $this->assertDatabaseCount('rekod_audit',0);
        $this->assertSame(Peranan::PemantauBidaan,$target->penugasanPeranan()->sole()->peranan);
    }

    private function capture(string $name, $response): void
    {
        if (getenv('ABM_UI_CAPTURE')!=='1') return;
        $dir=storage_path('app/ui-qa'); if (!is_dir($dir)) mkdir($dir,0775,true);
        file_put_contents($dir.'/'.$name.'.html',preg_replace('/data-deadline="\d+"/','data-deadline="'.(time()+1800).'"',
            str_replace('http://localhost','http://127.0.0.1:4173',$response->getContent())));
        foreach(['abm.css','abm.js','jata-negara.png'] as $asset) copy(public_path($asset),$dir.'/'.$asset);
    }

}
