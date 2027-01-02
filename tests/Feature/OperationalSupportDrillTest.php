<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\Ptj;
use App\Models\User;
use App\Services\SecurityAlertDelivery;
use App\Services\SecurityAlertTransport;
use Database\Seeders\OrganisationalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Batch 218: synthetic request-to-alert drill. Never uses a real provider or mail gateway. */
class OperationalSupportDrillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfHour());
        $this->seed(OrganisationalReferenceSeeder::class);
        config([
            'google.client_id'=>'synthetic-client',
            'google.client_secret'=>'synthetic-private-secret',
            'google.redirect_uri'=>'http://localhost/auth/google/callback',
            'google.workspace_domains'=>['example.test'],
            'security-alerts.enabled'=>true,
            'security-alerts.enabled_from'=>now()->subMinute()->utc()->format('Y-m-d\TH:i:s\Z'),
            'security-alerts.from_address'=>'alerts@example.test',
            'security-alerts.smtp_host'=>'synthetic.invalid',
            'security-alerts.smtp_username'=>'synthetic',
            'security-alerts.smtp_password'=>'synthetic',
            'mail.default'=>'array',
            'mail.mailers.security-alerts'=>['transport'=>'array'],
        ]);
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake();
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.177']);
    }

    private function account(Peranan $role, string $email): User
    {
        $user = User::factory()->create(['email'=>$email]);
        $user->forceFill([
            'is_active'=>true,
            'ptj_id'=>Ptj::where('kategori','JPNT')->firstOrFail()->id,
            'google_subject'=>'synthetic-subject-'.$user->id,
            'security_email_fingerprint'=>SecurityAlertDelivery::fingerprint($email),
        ])->save();
        $user->penugasanPeranan()->create(['peranan'=>$role]);

        return $user->fresh();
    }

    private function rejectedLogin(): void
    {
        $this->get('/auth/google/callback?code=synthetic-private-code&state=synthetic-private-state')
            ->assertRedirect('/login');
        $this->assertGuest();
    }

    private function command(array $options = []): array
    {
        $this->assertSame(0, Artisan::call('abm:security-alerts', $options));

        return json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
    }

    private function messages()
    {
        return Mail::mailer('security-alerts')->getSymfonyTransport()->messages();
    }

    public function test_rejected_login_to_worker_delivery_and_read_only_operator_status(): void
    {
        $admin = $this->account(Peranan::Superadmin, 'admin@example.test');
        $monitor = $this->account(Peranan::PemantauBidaan, 'monitor@example.test');

        for ($i = 0; $i < 4; $i++) {
            $this->rejectedLogin();
        }
        $this->assertNull(DB::table('peristiwa_keselamatan')->sole()->alert_required_at);
        $this->assertSame('processed', $this->command()['state']);
        $this->assertCount(0, $this->messages());
        $this->assertDatabaseCount('security_alert_deliveries', 0);

        $this->rejectedLogin();
        $event = DB::table('peristiwa_keselamatan')->sole();
        $this->assertSame(5, (int) $event->occurrences);
        $this->assertNotNull($event->alert_required_at);
        $this->assertSame('superadmin', $event->alert_audience);
        // Merely checking health/status must not claim, plan or send.
        $this->assertSame(['no_recipient'=>0], $this->command(['--status'=>true]));
        $this->assertSame([], $this->command(['--outstanding'=>true]));
        $this->assertNull(DB::table('peristiwa_keselamatan')->sole()->alert_planned_at);
        $this->assertCount(0, $this->messages());

        $this->assertSame('processed', $this->command()['state']);
        $delivery = DB::table('security_alert_deliveries')->sole();
        $this->assertSame((int) $event->id, (int) $delivery->event_id);
        $this->assertSame((int) $admin->id, (int) $delivery->recipient_id);
        $this->assertSame('sent', $delivery->status);
        $this->assertNotNull($delivery->sent_at);
        $this->assertSame(1, (int) $delivery->attempts);

        $this->rejectedLogin();
        $this->command();
        $this->command();
        $this->assertDatabaseCount('peristiwa_keselamatan', 1);
        $this->assertDatabaseCount('security_alert_deliveries', 1);
        $this->assertSame(6, (int) DB::table('peristiwa_keselamatan')->sole()->occurrences);
        $this->assertSame($event->alert_required_at, DB::table('peristiwa_keselamatan')->sole()->alert_required_at);
        $this->assertCount(1, $this->messages());
        $mail = $this->messages()->sole()->getOriginalMessage();
        $this->assertSame($admin->email, $mail->getTo()[0]->getAddress());
        $this->assertCount(1, $mail->getTo());
        $this->assertSame([], $mail->getCc());
        $this->assertSame([], $mail->getBcc());
        $this->assertSame('Sistem ABM: Log masuk ditolak', $mail->getSubject());
        $this->assertStringContainsString('Rujukan peristiwa: '.$event->id, $mail->getTextBody());
        $this->assertMatchesRegularExpression('/^abm-security-[a-f0-9]{64}@abm\.invalid$/', $mail->getHeaders()->get('Message-ID')->getId());

        $before = DB::table('security_alert_deliveries')->sole();
        $this->assertSame(['sent'=>1,'no_recipient'=>0], $this->command(['--status'=>true]));
        $this->assertSame([], $this->command(['--outstanding'=>true]));
        $this->assertEquals($before, DB::table('security_alert_deliveries')->sole());
        foreach ([$admin->email, $monitor->email, 'synthetic-private-code', 'synthetic-private-state', 'synthetic-private-secret', '192.0.2.177'] as $private) {
            $this->assertStringNotContainsString($private, $mail->getTextBody());
            $this->assertStringNotContainsString($private, json_encode($event, JSON_THROW_ON_ERROR));
        }
        $this->assertDatabaseCount('rekod_audit', 0);
        $this->assertSame(Peranan::Superadmin, $admin->penugasanPeranan()->sole()->peranan);
        $this->assertSame(Peranan::PemantauBidaan, $monitor->penugasanPeranan()->sole()->peranan);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_uncertain_handoff_escalates_without_automatic_resend_or_secret_disclosure(): void
    {
        $admin = $this->account(Peranan::Superadmin, 'admin@example.test');
        $transport = \Mockery::mock(SecurityAlertTransport::class);
        $transport->shouldReceive('ready')->once()->andReturn(true);
        $transport->shouldReceive('deliver')->once()->andThrow(new \RuntimeException('synthetic-private-provider-error'));
        $this->app->instance(SecurityAlertTransport::class, $transport);

        for ($i = 0; $i < 5; $i++) {
            $this->rejectedLogin();
        }
        $this->command();
        $delivery = DB::table('security_alert_deliveries')->sole();
        $this->assertSame('uncertain', $delivery->status);
        $this->assertSame('handoff_unconfirmed', $delivery->failure_code);
        $this->assertSame(1, (int) $delivery->attempts);
        $this->assertNull($delivery->sent_at);
        $this->assertSame(['uncertain'=>1, 'no_recipient'=>0], $this->command(['--status'=>true]));
        $outstanding = $this->command(['--outstanding'=>true]);
        $this->assertCount(1, $outstanding);
        $this->assertSame(['id','event_id','status','failure_code','attempts'], array_keys($outstanding[0]));
        $this->assertSame((int) $delivery->id, (int) $outstanding[0]['id']);
        $this->assertSame('handoff_unconfirmed', $outstanding[0]['failure_code']);
        $encoded = json_encode($outstanding, JSON_THROW_ON_ERROR);
        foreach ([$admin->email, 'synthetic-private-provider-error', 'synthetic-private-code', '192.0.2.177'] as $private) {
            $this->assertStringNotContainsString($private, $encoded);
        }
        $this->assertSame(1, Artisan::call('abm:security-alerts', ['--retry-blocked'=>$delivery->id]));
        $this->travel(1)->hours();
        $this->command();
        $this->assertEquals($delivery, DB::table('security_alert_deliveries')->sole());
        $this->assertCount(0, $this->messages());
        $this->assertDatabaseCount('rekod_audit', 0);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }
}
