<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\PenugasanPeranan;
use App\Models\Ptj;
use App\Models\User;
use Database\Seeders\OrganisationalReferenceSeeder;
use Database\Seeders\TempatBertugasReferenceSeeder;
use Database\Seeders\OsReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function signedIn(int $age = 0): int
    {
        $this->seed([OrganisationalReferenceSeeder::class, TempatBertugasReferenceSeeder::class, OsReferenceSeeder::class]);
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'google_subject' => 'session-test-subject',
            'ptj_id' => Ptj::where('kategori', 'JPNT')->firstOrFail()->id])->save();
        PenugasanPeranan::create(['user_id' => $user->id, 'peranan' => Peranan::Superadmin]);
        $this->freezeTime();
        $start = now()->timestamp - $age;
        $this->actingAs($user->fresh())->withSession(['abm_access_revision' => $user->fresh()->access_revision,
            'abm_authenticated_at' => $start, 'abm_last_activity' => now()->timestamp]);

        return $start;
    }

    public function test_background_requests_cannot_keep_a_session_alive(): void
    {
        $start = $this->signedIn();
        $this->travel(20)->minutes();
        $this->getJson('/sesi/status')->assertOk()->assertJsonPath('deadline', $start + 1800);
        $this->get('/utama', ['Sec-Fetch-Mode' => 'cors'])->assertOk()->assertSessionHas('abm_last_activity', $start);
        // Even without Fetch Metadata or a JSON Accept header, these routes
        // are background draft endpoints. Invalid input never touches drafts.
        $this->put('/bida-peruntukan/1/gaji-emolumen/draf', [])->assertSessionHas('abm_last_activity', $start);
        $this->get('/bida-peruntukan/1/gaji-emolumen/draf?tempat_bertugas_id=invalid')
            ->assertSessionHas('abm_last_activity', $start);
        $this->travel(10)->minutes();
        $this->getJson('/sesi/status')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_navigation_and_explicit_renewal_use_server_deadline_without_resetting_absolute_limit(): void
    {
        $start = $this->signedIn(7 * 3600 + 30 * 60);
        $this->travel(20)->minutes();
        $this->get('/utama', ['Sec-Fetch-Mode' => 'navigate'])->assertOk()
            ->assertSessionHas('abm_last_activity', now()->timestamp)
            ->assertSee('data-deadline="'.($start + 28800).'"', false);
        $this->travel(5)->minutes();
        $this->postJson('/sesi/teruskan')->assertOk()->assertJsonPath('deadline', $start + 28800)
            ->assertSessionHas('abm_authenticated_at', $start)
            ->assertSessionHas('abm_last_activity', now()->timestamp);
        $this->getJson('/sesi/status')->assertOk()->assertJsonPath('deadline', $start + 28800);
        $this->travel(5)->minutes();
        $this->postJson('/sesi/teruskan')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_explicit_renewal_cannot_resurrect_an_idle_session(): void
    {
        $start = $this->signedIn();
        $this->travel(25)->minutes();
        $this->postJson('/sesi/teruskan')->assertOk()->assertJsonPath('deadline', $start + 3300);
        $this->travel(30)->minutes();
        $this->postJson('/sesi/teruskan')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_future_session_timestamp_is_rejected_before_any_renewal(): void
    {
        $this->signedIn();
        $this->withSession(['abm_last_activity' => now()->timestamp + 1])
            ->postJson('/sesi/teruskan')->assertRedirect('/login');
        $this->assertGuest();
    }
}
