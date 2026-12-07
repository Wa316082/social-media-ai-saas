<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * End-to-end proof for the 4.7.5 customer flow, as far as it can go
 * without a live SSLCOMMERZ sandbox (no store credentials are configured
 * in this environment): register → verify → login → plans → trial → status.
 * The paid-checkout leg (checkout → sandbox pay → IPN verification →
 * status shows active) is NOT covered here; it needs sandbox credentials
 * and a real gateway session — see the module report.
 */
class CustomerBillingEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_login_plans_trial_and_status_flow(): void
    {
        // 1. Register (issues no token). MustVerifyEmail: the account
        // must verify its email before it can sign in, so verify via
        // the signed route first, then log in.
        $this->postJson('/api/v1/auth/register', [
            'name' => 'E2E Customer',
            'email' => 'e2e@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated();

        $user = User::query()->where('email', 'e2e@example.com')->firstOrFail();
        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())]
        );
        $this->getJson($verifyUrl)->assertOk();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'e2e@example.com',
            'password' => 'secret123',
        ])->assertOk();

        $token = $login->json('data.token');
        $this->assertIsString($token);
        $headers = ['Authorization' => 'Bearer '.$token];

        // 2. A brand-new account has no workspace yet — the web app must
        // show that instead of inventing one (workspace creation is 5.1).
        $this->withHeaders($headers)->getJson('/api/v1/workspaces')
            ->assertOk()
            ->assertJsonPath('data', []);

        // 3. Give the user a workspace (as the admin/5.1 flow would) and a
        // published trial plan with a BDT price.
        $userId = $login->json('data.user.id');
        $workspaceId = DB::table('workspaces')->insertGetId([
            'owner_id' => $userId,
            'public_id' => (string) Str::ulid(),
            'name' => 'E2E Workspace',
            'slug' => 'e2e-'.strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $workspace = Workspace::query()->findOrFail($workspaceId);

        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'e2e_pro_'.strtolower(Str::random(6)),
            'name' => 'E2E Pro',
            'trial_days' => 14,
            'sort_order' => 1,
        ]));
        $price = app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'monthly', 'amount_minor' => 4900,
        ]));
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 5],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 300],
        ]);
        app(PlanLifecycleService::class)->publish($plan);

        // 4. Plans catalog lists the plan, purchasable in BDT.
        $this->withHeaders($headers)->getJson('/api/v1/billing/plans')
            ->assertOk()
            ->assertJsonPath('plans.0.name', 'E2E Pro')
            ->assertJsonPath('plans.0.trial_days', 14)
            ->assertJsonPath('plans.0.prices.0.purchasable', true);

        // 5. Subscription is empty, trial is available.
        $this->withHeaders($headers)
            ->getJson("/api/v1/workspaces/{$workspace->public_id}/billing/subscription")
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('trial_available', true);

        // 6. Start the trial.
        $this->withHeaders($headers)->postJson(
            "/api/v1/workspaces/{$workspace->public_id}/billing/trial",
            ['plan_price_id' => $price->getKey()],
        )->assertCreated()
            ->assertJsonPath('data.status', 'trialing')
            ->assertJsonPath('data.plan.name', 'E2E Pro');

        // 7. Status page data now shows the trialing subscription, and a
        // second trial is refused.
        $this->withHeaders($headers)
            ->getJson("/api/v1/workspaces/{$workspace->public_id}/billing/subscription")
            ->assertOk()
            ->assertJsonPath('data.status', 'trialing')
            ->assertJsonPath('data.trial_available', false)
            ->assertJsonPath('data.plan.name', 'E2E Pro');

        $this->withHeaders($headers)->postJson(
            "/api/v1/workspaces/{$workspace->public_id}/billing/trial",
            ['plan_price_id' => $price->getKey()],
        )->assertStatus(422);
    }
}
