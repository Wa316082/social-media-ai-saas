<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        return $user->createToken('customer-web')->plainTextToken;
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create(['email' => 'customer@example.com']);
        $token = $this->tokenFor($user);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Signed out.')
            ->assertJsonPath('data', null);

        // The test app reuses one container across requests, and the
        // sanctum guard memoizes the resolved user on its guard instance —
        // a fresh HTTP request in production boots a fresh app, so the
        // guard must be forgotten here to re-resolve authentication.
        auth()->forgetGuards();

        // The same token no longer authenticates.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/user')
            ->assertUnauthorized();
    }

    public function test_logout_without_a_token_is_unauthorized(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_logout_does_not_revoke_the_users_other_tokens(): void
    {
        $user = User::factory()->create(['email' => 'customer@example.com']);
        $tokenA = $this->tokenFor($user);
        $tokenB = $this->tokenFor($user);

        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        // See the note above: forget the memoized guard so the next
        // request re-resolves authentication from the (deleted) token.
        auth()->forgetGuards();

        // Token A is dead, token B (another device/browser) still works.
        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->getJson('/api/v1/user')
            ->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer '.$tokenB)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('id', $user->getKey());
    }
}
