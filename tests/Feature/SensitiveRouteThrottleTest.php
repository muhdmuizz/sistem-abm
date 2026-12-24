<?php

namespace Tests\Feature;

use App\Enums\Peranan;
use App\Models\Bidaan;
use App\Models\PenugasanPeranan;
use App\Models\Ptj;
use App\Models\User;
use Database\Seeders\OrganisationalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SensitiveRouteThrottleTest extends TestCase
{
    use RefreshDatabase;

    private function actor(Ptj $ptj, string $subject): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true, 'google_subject' => $subject, 'ptj_id' => $ptj->id])->save();
        PenugasanPeranan::create(['user_id' => $user->id, 'peranan' => Peranan::Superadmin]);

        return $user->fresh();
    }

    private function asActor(User $actor): void
    {
        $this->actingAs($actor)->withSession(['abm_access_revision' => $actor->access_revision,
            'abm_authenticated_at' => now()->timestamp, 'abm_last_activity' => now()->timestamp]);
    }

    public function test_sensitive_route_limits_are_per_actor_and_independent_without_writes(): void
    {
        $this->assertContains('throttle:30,1,abm-bid-submit:', Route::getRoutes()->getByName('bids.submit')->gatherMiddleware());
        $this->assertContains('throttle:30,1,org-reference-update:', Route::getRoutes()->getByName('organisational-references.update')->gatherMiddleware());

        $this->seed(OrganisationalReferenceSeeder::class);
        $ptj = Ptj::where('kategori', 'JPNT')->firstOrFail();
        $first = $this->actor($ptj, 'throttle-first');
        $second = $this->actor($ptj, 'throttle-second');
        $this->freezeTime();
        $this->asActor($first);
        $before = $ptj->getRawOriginal();
        $bidCount = Bidaan::count();

        // Missing required fields cause validation failures before any business mutation.
        $submit = route('bids.submit', ['bid' => 1]);
        $update = route('organisational-references.update', ['section' => 'ptj', 'record' => $ptj->id]);
        for ($i = 0; $i < 30; $i++) {
            $this->postJson($submit, [])->assertUnprocessable()->assertJsonValidationErrors(['semakan', 'semakan_gaji']);
        }
        $this->postJson($submit, [])->assertTooManyRequests()->assertHeader('Retry-After');

        // The exhausted submission limit must not consume the reference-update limit.
        for ($i = 0; $i < 30; $i++) {
            $this->putJson($update, [])->assertUnprocessable()->assertJsonValidationErrors(['semakan', 'alasan']);
        }
        $this->putJson($update, [])->assertTooManyRequests()->assertHeader('Retry-After');

        // A different authorised actor is not blocked by the first actor's limit.
        $this->asActor($second);
        $this->postJson($submit, [])->assertUnprocessable();
        $this->putJson($update, [])->assertUnprocessable();

        // Both first-actor limits remain exhausted until their one-minute window resets.
        $this->asActor($first);
        $this->postJson($submit, [])->assertTooManyRequests();
        $this->putJson($update, [])->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->postJson($submit, [])->assertUnprocessable();
        $this->putJson($update, [])->assertUnprocessable();

        $this->assertSame($bidCount, Bidaan::count());
        $this->assertSame($before, $ptj->fresh()->getRawOriginal());
    }
}
