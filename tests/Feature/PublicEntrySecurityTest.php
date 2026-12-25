<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicEntrySecurityTest extends TestCase
{
    use RefreshDatabase;

    private function configureGoogle(): void
    {
        config([
            'google.client_id' => 'synthetic-client',
            'google.client_secret' => 'synthetic-secret',
            'google.redirect_uri' => 'http://localhost/auth/google/callback',
            'google.workspace_domains' => ['example.test'],
        ]);
        Http::preventStrayRequests();
        Http::fake();
    }

    public function test_malformed_callbacks_reject_before_provider_access(): void
    {
        $this->configureGoogle();
        $queries = [
            ['state' => ['x'], 'code' => 'abc'],
            ['state' => 'valid-state', 'code' => ['x']],
            ['state' => 'valid-state', 'code' => str_repeat('a', 4097)],
            ['state' => 'valid-state', 'code' => ''],
            ['code' => 'abc'],
            ['state' => 'unexpected-value', 'code' => 'abc'],
        ];

        foreach ($queries as $query) {
            $response = $this->withSession([
                'google_flow' => [
                    'state' => 'valid-state',
                    'verifier' => str_repeat('a', 64),
                    'issued_at' => now()->timestamp,
                ],
            ])->get('/auth/google/callback?'.http_build_query($query));

            $this->assertContains($response->getStatusCode(), [302, 400, 422]);
            if ($response->getStatusCode() === 302) {
                $response->assertRedirect('/login');
            }
            $this->assertGuest();
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_anonymous_scope_entry_points_fail_closed(): void
    {
        foreach ([
            '/utama', '/analisis-bidaan', '/ekstrak-excel', '/jana-laporan', '/bida-peruntukan',
            '/bida-peruntukan/1', '/semakan-bidaan', '/semakan-bidaan/1',
            '/uji-peranan', '/pentadbiran/rujukan/ptj', '/sesi/status',
        ] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach ([
            '/ekstrak-excel', '/jana-laporan/pdf', '/tahun-perbandingan', '/uji-peranan', '/bida-peruntukan/1/hantar',
            '/semakan-bidaan/1/keputusan', '/sesi/teruskan',
        ] as $url) {
            $response = $this->postJson($url, []);
            $this->assertContains($response->getStatusCode(), [302, 401, 403, 419]);
            if ($response->getStatusCode() === 302) {
                $response->assertRedirect('/login');
            }
        }

        $this->assertGuest();
        $this->assertDatabaseCount('rekod_audit', 0);
    }

    public function test_oauth_initiation_and_callback_are_throttled(): void
    {
        $this->configureGoogle();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.21']);

        for ($i = 0; $i < 10; $i++) {
            $response = $this->get('/auth/google')->assertRedirect();
            $this->assertStringStartsWith('https://accounts.google.com/', $response->headers->get('Location'));
        }
        $this->get('/auth/google')->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.22']);
        for ($i = 0; $i < 20; $i++) {
            $this->get('/auth/google/callback?code=synthetic&state=invalid')->assertRedirect('/login');
        }
        $this->get('/auth/google/callback?code=synthetic&state=invalid')->assertStatus(429);

        Http::assertNothingSent();
    }

    public function test_public_landing_ignores_untrusted_query_display(): void
    {
        $marker = '<b>ABM-SYNTHETIC-MARKER</b>';
        $this->get('/login?'.http_build_query([
            'status' => $marker,
            'error' => $marker,
            'redirect' => 'https://example.test/',
        ]))->assertOk()
            ->assertDontSee($marker, false)
            ->assertDontSee('ABM-SYNTHETIC-MARKER');

        $this->assertGuest();
    }

    public function test_cross_site_mutation_requires_valid_csrf_token_with_test_bypass_disabled(): void
    {
        // Laravel skips its request-forgery middleware in the testing environment.
        // Change only the test container's environment label, not runtime configuration.
        $this->app->instance('env', 'local');
        try {
            $this->withSession(['_token' => 'synthetic-csrf-token'])
                ->post('/logout', [], ['Sec-Fetch-Site' => 'cross-site'])
                ->assertStatus(419);

            $this->withSession(['_token' => 'synthetic-csrf-token'])
                ->post('/logout', ['_token' => 'wrong-token'], ['Sec-Fetch-Site' => 'cross-site'])
                ->assertStatus(419);

            $this->withSession(['_token' => 'synthetic-csrf-token'])
                ->post('/logout', ['_token' => 'synthetic-csrf-token'], ['Sec-Fetch-Site' => 'same-origin'])
                ->assertRedirect('/login');
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertGuest();
        $this->assertDatabaseCount('rekod_audit', 0);
    }
}
