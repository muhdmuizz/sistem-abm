<?php

namespace Tests\Integration;

use App\Enums\Peranan;
use App\Models\Ptj;
use App\Models\User;
use App\Services\SecurityAlertDelivery;
use Database\Seeders\OrganisationalReferenceSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Invoked explicitly by CI; real TLS and SMTP over loopback with fictional identities. */
class SecurityAlertTlsDrillTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as private beginIsolatedTransaction;
    }

    private ?Process $fixture = null;

    private string $root;

    private string $receipt;

    public function beginDatabaseTransaction(): void
    {
        // The preceding full CI suite already migrated its disposable database.
        // Reuse its empty schema inside rolled-back transactions, never migrate twice.
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('sistem_abm_testing', config('database.connections.pgsql.database'));
        $this->assertSame('sistem_abm_testing', DB::selectOne('select current_database() as name')->name);
        $this->assertFalse(config('security-alerts.enabled'));
        $this->assertSame('array', config('mail.default'));
        $root = realpath((string) getenv('ABM_SMTP_DRILL_DIR'));
        $this->assertNotFalse($root);
        $this->assertFileExists($root.'/trusted.crt');
        $this->assertSame(realpath($root.'/trusted.crt'), realpath((string) ini_get('openssl.cafile')));
        $this->root = $root;
        foreach (['users', 'rekod_audit', 'peristiwa_keselamatan', 'security_alert_deliveries'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->beginIsolatedTransaction();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfHour());
        $this->seed(OrganisationalReferenceSeeder::class);
        config([
            'google.client_id' => 'synthetic-client',
            'google.client_secret' => 'synthetic-private-secret',
            'google.redirect_uri' => 'http://localhost/auth/google/callback',
            'google.workspace_domains' => ['example.test'],
            'security-alerts.enabled' => true,
            'security-alerts.enabled_from' => now()->subMinute()->utc()->format('Y-m-d\TH:i:s\Z'),
            'security-alerts.from_address' => 'alerts@example.test',
            'security-alerts.smtp_host' => '127.0.0.1',
            'security-alerts.smtp_username' => 'synthetic-user',
            'security-alerts.smtp_password' => 'synthetic-password',
            'mail.mailers.security-alerts.host' => '127.0.0.1',
            'mail.mailers.security-alerts.username' => 'synthetic-user',
            'mail.mailers.security-alerts.password' => 'synthetic-password',
            'mail.mailers.security-alerts.timeout' => 3,
        ]);
        $this->assertSame('smtp', config('mail.mailers.security-alerts.transport'));
        $this->assertSame('smtps', config('mail.mailers.security-alerts.scheme'));
        $this->assertTrue(config('mail.mailers.security-alerts.verify_peer', true));
        Http::preventStrayRequests();
        Http::fake();
        Notification::fake();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.178']);
    }

    private function startFixture(string $mode, string $certificate = 'trusted'): void
    {
        $token = bin2hex(random_bytes(8));
        $ready = $this->root.'/'.$token.'.ready';
        $this->receipt = $this->root.'/'.$token.'.receipt';
        $this->fixture = new Process([
            'python3', base_path('tests/fixtures/security_alert_smtps.py'),
            '--certificate', $this->root.'/'.$certificate.'.crt',
            '--key', $this->root.'/'.$certificate.'.key',
            '--ready', $ready, '--receipt', $this->receipt, '--mode', $mode,
        ]);
        $this->fixture->start();
        $deadline = microtime(true) + 8;
        while (! is_file($ready) && $this->fixture->isRunning() && microtime(true) < $deadline) {
            usleep(25000);
        }
        $this->assertFileExists($ready);
        $port = filter_var(trim(file_get_contents($ready)), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1024, 'max_range'=>65535]]);
        $this->assertNotFalse($port);
        config([
            'security-alerts.smtp_port' => $port,
            'mail.mailers.security-alerts.port' => $port,
        ]);
    }

    protected function tearDown(): void
    {
        try {
            // Drop the dedicated SMTP connection while the fixture is still alive.
            if ($this->fixture !== null) {
                $transport = Mail::mailer('security-alerts')->getSymfonyTransport();
                if (method_exists($transport, 'stop')) {
                    $transport->stop();
                }
            }
        } finally {
            $this->fixture?->stop(1);
            parent::tearDown();
        }
    }

    private function incident(): object
    {
        $user = User::factory()->create(['email'=>'admin@example.test']);
        $user->forceFill([
            'is_active'=>true,
            'ptj_id'=>Ptj::where('kategori','JPNT')->firstOrFail()->id,
            'google_subject'=>'synthetic-admin',
            'security_email_fingerprint'=>SecurityAlertDelivery::fingerprint($user->email),
        ])->save();
        $user->penugasanPeranan()->create(['peranan'=>Peranan::Superadmin]);
        for ($i = 0; $i < 5; $i++) {
            $this->get('/auth/google/callback?code=synthetic-private-code&state=synthetic-private-state')
                ->assertRedirect('/login');
            $this->assertGuest();
        }
        $event = DB::table('peristiwa_keselamatan')->sole();
        $this->assertSame(5, (int) $event->occurrences);
        $this->assertNotNull($event->alert_required_at);

        return $event;
    }

    private function runWorker(array $options = []): array
    {
        $this->assertSame(0, Artisan::call('abm:security-alerts', $options));

        return json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
    }

    private function stages(): string
    {
        $trace = substr($this->receipt, 0, -strlen('.receipt')).'.trace';

        return is_file($trace) ? trim(file_get_contents($trace)) : 'no socket stage observed';
    }

    private function records(): array
    {
        if (! is_file($this->receipt)) {
            return [];
        }

        return array_map(fn (string $line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($this->receipt, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    }

    private function assertSyntheticRecord(object $event): void
    {
        $this->assertCount(1, $this->records(), $this->stages());
        $record = $this->records()[0];
        $this->assertTrue($record['authenticated']);
        $this->assertContains($record['tls'], ['TLSv1.2', 'TLSv1.3']);
        $this->assertSame('alerts@example.test', $record['sender']);
        $this->assertSame('admin@example.test', $record['recipient']);
        $this->assertSame('Sistem ABM: Log masuk ditolak', $record['subject']);
        $this->assertMatchesRegularExpression('/^abm-security-[a-f0-9]{64}@abm\.invalid$/', trim($record['message_id'], '<>'));
        $this->assertStringContainsString('Rujukan peristiwa: '.$event->id, $record['body']);
        foreach (['synthetic-private-code','synthetic-private-state','synthetic-private-secret','synthetic-password','192.0.2.178','admin@example.test'] as $private) {
            $this->assertStringNotContainsString($private, $record['body']);
        }
        Http::assertNothingSent();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_verified_tls_smtp_acceptance_is_deduplicated(): void
    {
        $this->startFixture('accept');
        $event = $this->incident();
        $this->assertSame(['no_recipient'=>0], $this->runWorker(['--status'=>true]));
        $this->assertSame([], $this->records());
        $this->runWorker();
        $this->assertSame('sent', DB::table('security_alert_deliveries')->sole()->status, $this->stages());
        $this->assertDatabaseHas('security_alert_deliveries', ['event_id'=>$event->id,'status'=>'sent','attempts'=>1]);
        $this->runWorker();
        $this->runWorker();
        $this->assertDatabaseCount('security_alert_deliveries', 1);
        $this->assertSyntheticRecord($event);
    }

    public function test_real_socket_loss_after_data_is_uncertain_and_never_replays(): void
    {
        $this->startFixture('drop-after-data');
        $event = $this->incident();
        $this->runWorker();
        $row = DB::table('security_alert_deliveries')->sole();
        $this->assertSame('uncertain', $row->status);
        $this->assertSame('handoff_unconfirmed', $row->failure_code);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertNull($row->sent_at);
        $this->assertSame(1, Artisan::call('abm:security-alerts', ['--retry-blocked'=>$row->id]));
        $this->travel(1)->hours();
        $this->runWorker();
        $this->assertEquals($row, DB::table('security_alert_deliveries')->sole());
        $this->assertSyntheticRecord($event);
    }

    public function test_untrusted_peer_certificate_delivers_nothing_and_fails_closed(): void
    {
        $this->startFixture('accept', 'untrusted');
        $event = $this->incident();
        $this->runWorker();
        $this->assertDatabaseHas('security_alert_deliveries', [
            'event_id'=>$event->id, 'status'=>'uncertain',
            'failure_code'=>'handoff_unconfirmed','attempts'=>1,'sent_at'=>null,
        ]);
        $this->runWorker();
        $this->assertSame([], $this->records());
        $deadline = microtime(true) + 2;
        while (! str_contains($this->stages(), 'tls_rejected') && microtime(true) < $deadline) {
            usleep(25000);
        }
        $this->assertStringContainsString('tls_rejected', $this->stages());
        $this->assertDatabaseCount('security_alert_deliveries', 1);
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }
}
