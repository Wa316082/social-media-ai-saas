<?php

namespace Tests\Feature\Completion;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CustomerAuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_customer_cannot_receive_api_token(): void
    {
        User::factory()->create([
            'email' => 'unverified@example.test',
            'email_verified_at' => null,
            'password' => 'ValidPassword123!',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'unverified@example.test',
            'password' => 'ValidPassword123!',
        ])->assertForbidden();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_verified_customer_receives_expiring_token(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => 'ValidPassword123!',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
        ])->assertOk();

        $this->assertNotNull($user->tokens()->first()?->expires_at);
    }

    public function test_signed_email_link_verifies_account(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $this->getJson($url)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_unsigned_email_link_is_rejected(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->getJson("/api/v1/auth/email/verify/{$user->id}/".sha1($user->email))
            ->assertForbidden();
    }
}
