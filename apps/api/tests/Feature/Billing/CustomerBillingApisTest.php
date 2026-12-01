<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Domain\Billing\SslCommerz\Services\SslCommerzSubscriptionActivationService;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\BillingSslcommerzPayment;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerBillingApisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('saas_billing.supported_currencies', ['BDT', 'USD']);
    }

    /** @return array{User, Workspace} */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Billing Workspace',
            'slug' => 'bill-' . strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return [$owner, Workspace::query()->findOrFail($id)];
    }

    private function addMember(Workspace $workspace, User $user, string $role = 'editor'): void
    {
        DB::table('workspace_members')->insert([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => $role,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param array<int, array{0: string, 1: string, 2: int}> $prices [currency, interval, amount_minor]
     * @return array{Plan, list<PlanPrice>}
     */
    private function createPlan(
        string $name,
        int $trialDays = 0,
        int $sortOrder = 0,
        array $prices = [['BDT', 'monthly', 4900]],
    ): array {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => Str::slug($name, '_') . '_' . strtolower(Str::random(6)),
            'name' => $name,
            'trial_days' => $trialDays,
            'sort_order' => $sortOrder,
        ]));
        $created = [];
        foreach ($prices as [$currency, $interval, $amount]) {
            $created[] = app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
                'currency' => $currency, 'billing_interval' => $interval, 'amount_minor' => $amount,
            ]));
        }
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 5],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 300],
        ]);
        app(PlanLifecycleService::class)->publish($plan);
        return [$plan->refresh(), $created];
    }

    private function createDraftPlan(string $name): Plan
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => Str::slug($name, '_') . '_' . strtolower(Str::random(6)),
            'name' => $name,
        ]));
        app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'monthly', 'amount_minor' => 4900,
        ]));
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 5],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 300],
        ]);
        return $plan->refresh();
    }

    /** @return array{User, Workspace, WorkspaceSubscription, BillingSslcommerzPayment} */
    private function paidWorkspace(): array
    {
        [$owner, $workspace] = $this->createWorkspace();
        [, $prices] = $this->createPlan('Professional');
        $price = $prices[0];
        $payment = BillingSslcommerzPayment::query()->create([
            'tran_id' => 'SC' . (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'plan_price_id' => $price->getKey(),
            'initiated_by' => $owner->getKey(),
            'status' => 'verified',
            'amount_minor' => $price->amount_minor,
            'currency' => 'BDT',
            'validation_id' => 'VAL' . (string) Str::ulid(),
            'risk_level' => 0,
            'verified_at' => now(),
        ]);
        $this->assertSame('activated', app(SslCommerzSubscriptionActivationService::class)->activateVerified($payment));
        $sub = WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        return [$owner, $workspace, $sub, $payment];
    }

    private function makePayment(Workspace $workspace, User $owner, ?PlanPrice $price, string $status, int $amountMinor = 4900): BillingSslcommerzPayment
    {
        return BillingSslcommerzPayment::query()->create([
            'tran_id' => 'SC' . (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'plan_price_id' => $price?->getKey(),
            'initiated_by' => $owner->getKey(),
            'status' => $status,
            'amount_minor' => $amountMinor,
            'currency' => 'BDT',
            'risk_level' => 0,
            'verified_at' => $status === 'verified' ? now() : null,
        ]);
    }

    // ---- Catalog ----

    public function test_catalog_requires_authentication(): void
    {
        $this->getJson('/api/v1/billing/plans')->assertUnauthorized();
    }

    public function test_catalog_lists_only_active_public_plans_with_active_prices(): void
    {
        [$planA] = $this->createPlan('Alpha Plan', 0, 1, [
            ['BDT', 'monthly', 4900],
            ['USD', 'monthly', 4900],
        ]);
        // Draft (never activated) price on the published plan: hidden.
        app(PlanPriceCatalogService::class)->createDraft($planA, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'yearly', 'amount_minor' => 49900,
        ]));
        [$planB] = $this->createPlan('Beta Plan', 0, 2, [['BDT', 'monthly', 500]]);
        $this->createDraftPlan('Draft Plan');
        [$hidden] = $this->createPlan('Hidden Plan');
        app(PlanLifecycleService::class)->hide($hidden);
        [$archived] = $this->createPlan('Archived Plan');
        app(PlanLifecycleService::class)->archive($archived);

        $owner = User::factory()->create();
        $response = $this->actingAs($owner)->getJson('/api/v1/billing/plans')
            ->assertOk()
            ->assertJsonCount(2, 'plans');
        $response->assertJsonPath('plans.0.name', 'Alpha Plan')
            ->assertJsonPath('plans.1.name', 'Beta Plan')
            ->assertJsonCount(2, 'plans.0.prices')
            ->assertJsonCount(1, 'plans.1.prices')
            ->assertJsonPath('plans.0.prices.0.currency', 'BDT')
            ->assertJsonPath('plans.0.prices.0.purchasable', true)
            ->assertJsonPath('plans.0.prices.1.currency', 'USD')
            ->assertJsonPath('plans.0.prices.1.purchasable', false)
            ->assertJsonPath('plans.1.prices.0.amount_minor', 500)
            ->assertJsonPath('plans.1.prices.0.purchasable', false);
        $this->assertSame('social_accounts.max', $response->json('plans.0.entitlements.0.feature_key'));
        $this->assertSame(5, $response->json('plans.0.entitlements.0.limit_value'));
        // No gateway internals leak through the catalog.
        $this->assertStringNotContainsString('provider_session_key', $response->getContent());
        $this->assertStringNotContainsString('gateway_url', $response->getContent());
    }

    // ---- Subscription ----

    public function test_owner_sees_current_subscription(): void
    {
        [$owner, $workspace, $sub] = $this->paidWorkspace();
        $response = $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertOk()
            ->assertJsonPath('data.reference', $sub->public_id)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.plan.name', 'Professional')
            ->assertJsonPath('data.price.amount_minor', 4900)
            ->assertJsonPath('data.price.currency', 'BDT')
            ->assertJsonPath('data.price.billing_interval', 'monthly')
            ->assertJsonPath('trial_available', false)
            // The subscription snapshots every plan feature (8 PlanFeature
            // cases); only the two enabled ones carry allowances.
            ->assertJsonCount(8, 'data.entitlements');
        $entitlements = collect($response->json('data.entitlements'));
        $this->assertSame(5, $entitlements->firstWhere('feature_key', 'social_accounts.max')['limit_value']);
        $this->assertTrue($entitlements->firstWhere('feature_key', 'social_accounts.max')['is_enabled']);
        $this->assertFalse($entitlements->firstWhere('feature_key', 'brands.max')['is_enabled']);
    }

    public function test_member_and_foreign_user_cannot_see_subscription(): void
    {
        [$owner, $workspace] = $this->paidWorkspace();
        $member = User::factory()->create();
        $this->addMember($workspace, $member);
        $this->actingAs($member)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertForbidden();
        [$stranger] = $this->createWorkspace();
        $this->actingAs($stranger)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertForbidden();
        $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertOk();
    }

    public function test_subscription_without_history_returns_null_with_trial_available(): void
    {
        $this->createPlan('Trial Plan', 14);
        [$owner, $workspace] = $this->createWorkspace();
        $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('trial_available', true);
    }

    public function test_subscription_without_any_trial_plan_is_not_trial_available(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('trial_available', false);
    }

    public function test_archived_plan_subscription_still_shows_plan_name_and_price(): void
    {
        [$owner, $workspace, $sub, $payment] = $this->paidWorkspace();
        $plan = $sub->plan;
        app(PlanLifecycleService::class)->archive($plan);
        $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertOk()
            ->assertJsonPath('data.plan.name', 'Professional')
            ->assertJsonPath('data.price.amount_minor', 4900);
    }

    // ---- Payments ----

    public function test_owner_sees_paginated_payments_newest_first(): void
    {
        [$owner, $workspace, $sub, $firstPayment] = $this->paidWorkspace();
        $older = $this->makePayment($workspace, $owner, $sub->planPrice, 'pending');
        $newer = $this->makePayment($workspace, $owner, $sub->planPrice, 'failed');

        $response = $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/payments')
            ->assertOk()
            ->assertJsonPath('payments.total', 3)
            ->assertJsonPath('payments.per_page', 15)
            ->assertJsonPath('payments.current_page', 1)
            ->assertJsonPath('payments.last_page', 1)
            ->assertJsonCount(3, 'payments.data');
        // Newest first: the failed payment created last is first.
        $this->assertSame($newer->tran_id, $response->json('payments.data.0.transaction_id'));
        $this->assertSame('failed', $response->json('payments.data.0.fulfillment_status'));
        $this->assertSame('Professional', $response->json('payments.data.0.plan_name'));
        $this->assertSame($older->tran_id, $response->json('payments.data.1.transaction_id'));
        $this->assertSame('pending', $response->json('payments.data.1.fulfillment_status'));
        // First purchase was fulfilled and receipted: applied.
        $this->assertSame($firstPayment->tran_id, $response->json('payments.data.2.transaction_id'));
        $this->assertSame('applied', $response->json('payments.data.2.fulfillment_status'));
        $this->assertNotNull($response->json('payments.data.2.verified_at'));
    }

    public function test_payments_held_fulfillment_is_reported(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        [, $prices] = $this->createPlan('Professional');
        $payment = $this->makePayment($workspace, $owner, $prices[0], 'verified');
        (new BillingSslcommerzFulfillment())->forceFill([
            'payment_id' => $payment->getKey(),
            'workspace_id' => $workspace->getKey(),
            'workspace_subscription_id' => null,
            'status' => 'held',
            'reason' => 'renewal_amount_mismatch',
        ])->save();

        $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/payments')
            ->assertOk()
            ->assertJsonPath('payments.data.0.fulfillment_status', 'held');
    }

    public function test_payments_paginate_at_fifteen_per_page(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        [, $prices] = $this->createPlan('Professional');
        for ($i = 0; $i < 16; $i++) {
            $this->makePayment($workspace, $owner, $prices[0], 'pending');
        }
        $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/payments')
            ->assertOk()
            ->assertJsonPath('payments.total', 16)
            ->assertJsonPath('payments.last_page', 2)
            ->assertJsonCount(15, 'payments.data');
        $this->actingAs($owner)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/payments?page=2')
            ->assertOk()
            ->assertJsonPath('payments.current_page', 2)
            ->assertJsonCount(1, 'payments.data');
    }

    public function test_member_and_foreign_user_cannot_see_payments(): void
    {
        [$owner, $workspace] = $this->paidWorkspace();
        $member = User::factory()->create();
        $this->addMember($workspace, $member);
        $this->actingAs($member)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/payments')
            ->assertForbidden();
        [$stranger] = $this->createWorkspace();
        $this->actingAs($stranger)
            ->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/payments')
            ->assertForbidden();
    }

    // ---- Trial ----

    public function test_owner_can_start_trial_on_eligible_plan(): void
    {
        [, $prices] = $this->createPlan('Trial Plan', 14);
        [$owner, $workspace] = $this->createWorkspace();
        $response = $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $prices[0]->getKey(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'trialing')
            ->assertJsonPath('data.source', 'trial')
            ->assertJsonPath('data.plan.name', 'Trial Plan')
            ->assertJsonPath('data.price.amount_minor', 4900)
            ->assertJsonPath('trial_available', false);
        $this->assertSame(
            now()->addDays(14)->toDateString(),
            Carbon::parse($response->json('data.trial_ends_at'))->toDateString()
        );
        $this->assertSame(5, collect($response->json('data.entitlements'))
            ->firstWhere('feature_key', 'social_accounts.max')['limit_value']);
        $this->assertDatabaseHas('workspace_subscriptions', [
            'workspace_id' => $workspace->getKey(),
            'status' => 'trialing',
        ]);
    }

    public function test_second_trial_attempt_fails(): void
    {
        [, $prices] = $this->createPlan('Trial Plan', 14);
        [$owner, $workspace] = $this->createWorkspace();
        $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $prices[0]->getKey(),
            ])->assertCreated();
        $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $prices[0]->getKey(),
            ])->assertUnprocessable();
        $this->assertSame(1, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_trial_on_plan_without_trial_days_fails(): void
    {
        [, $prices] = $this->createPlan('No Trial Plan', 0);
        [$owner, $workspace] = $this->createWorkspace();
        $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $prices[0]->getKey(),
            ])->assertUnprocessable();
        $this->assertSame(0, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_trial_on_hidden_or_archived_plan_fails(): void
    {
        [$hidden] = $this->createPlan('Hidden Trial', 14);
        $hiddenPrice = $hidden->prices()->where('status', 'active')->firstOrFail();
        app(PlanLifecycleService::class)->hide($hidden);
        [$archived] = $this->createPlan('Archived Trial', 14);
        $archivedPrice = $archived->prices()->where('status', 'active')->firstOrFail();
        app(PlanLifecycleService::class)->archive($archived);

        [$owner, $workspace] = $this->createWorkspace();
        $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $hiddenPrice->getKey(),
            ])->assertUnprocessable();
        $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $archivedPrice->getKey(),
            ])->assertUnprocessable();
        $this->assertSame(0, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_trial_with_draft_price_or_unknown_price_fails(): void
    {
        [$plan] = $this->createPlan('Trial Plan', 14);
        $draftPrice = app(PlanPriceCatalogService::class)->createDraft($plan, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'yearly', 'amount_minor' => 49900,
        ]));
        [$owner, $workspace] = $this->createWorkspace();
        // Draft (not active) price of an otherwise eligible plan.
        $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $draftPrice->getKey(),
            ])->assertUnprocessable();
        // Price id that does not exist at all.
        $this->actingAs($owner)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => 999999,
            ])->assertUnprocessable();
        $this->assertSame(0, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_member_cannot_start_trial(): void
    {
        [, $prices] = $this->createPlan('Trial Plan', 14);
        [$owner, $workspace] = $this->createWorkspace();
        $member = User::factory()->create();
        $this->addMember($workspace, $member);
        $this->actingAs($member)
            ->postJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/trial', [
                'plan_price_id' => $prices[0]->getKey(),
            ])->assertForbidden();
        $this->assertSame(0, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
    }
}
