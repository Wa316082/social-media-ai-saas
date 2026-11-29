<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Domain\Billing\Services\WorkspaceEntitlementService;
use App\Domain\Billing\Services\WorkspaceSubscriptionService;
use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Domain\Billing\SslCommerz\Services\SslCommerzSubscriptionActivationService;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\BillingSslcommerzPayment;
use App\Models\PlanPrice;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FakeGatewayForActivationTest implements SslCommerzGateway
{
    public array $validation = [];
    public int $validationCalls = 0;

    public function createSession(array $payload): array
    {
        throw new \LogicException('This test should not create a checkout session.');
    }

    public function validate(string $validationId): array
    {
        $this->validationCalls++;
        return array_merge(['val_id' => $validationId], $this->validation);
    }
}

class SslCommerzActivationTest extends TestCase
{
    use RefreshDatabase;

    private FakeGatewayForActivationTest $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new FakeGatewayForActivationTest();
        $this->app->instance(SslCommerzGateway::class, $this->gateway);
        config()->set('sslcommerz_billing.store_id', 'teststore');
        config()->set('sslcommerz_billing.sandbox', true);
        config()->set('saas_billing.supported_currencies', ['USD', 'BDT']);
    }

    private function workspace(): Workspace
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Billing Workspace',
            'slug' => 'billing-' . strtolower(Str::random(10)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return Workspace::query()->findOrFail($id);
    }

    private function price(int $trialDays = 0, string $interval = 'monthly'): PlanPrice
    {
        $plan = app(PlanCatalogService::class)->createDraft(
            CreatePlanData::fromArray([
                'code' => 'tier_' . strtolower(Str::random(10)),
                'name' => 'Professional',
                'trial_days' => $trialDays,
            ])
        );
        $price = app(PlanPriceCatalogService::class)->replaceActive(
            $plan,
            CreatePlanPriceData::fromArray([
                'currency' => 'BDT',
                'billing_interval' => $interval,
                'amount_minor' => 4900,
            ])
        );
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 5],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 300],
            ['feature_key' => 'ai_text_credits.monthly', 'is_enabled' => true, 'limit_value' => 500],
        ]);
        app(PlanLifecycleService::class)->publish($plan);
        return $price->fresh();
    }

    private function payment(
        Workspace $workspace,
        PlanPrice $price,
        string $status = 'verified'
    ): BillingSslcommerzPayment {
        $verified = $status === 'verified';
        return BillingSslcommerzPayment::query()->create([
            'tran_id' => 'SC' . (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'plan_price_id' => $price->getKey(),
            'initiated_by' => $workspace->owner_id,
            'status' => $status,
            'amount_minor' => $price->amount_minor,
            'currency' => 'BDT',
            'validation_id' => $verified ? 'VAL_' . (string) Str::ulid() : null,
            'bank_transaction_id' => $verified ? 'BNK_' . (string) Str::ulid() : null,
            'risk_level' => $status === 'risky' ? 1 : ($verified ? 0 : null),
            'verified_at' => $verified ? now() : null,
        ]);
    }

    private function activate(BillingSslcommerzPayment $payment): string
    {
        return app(SslCommerzSubscriptionActivationService::class)
            ->activateVerified($payment);
    }

    public function test_verified_payment_creates_paid_subscription_and_snapshot(): void
    {
        $workspace = $this->workspace();
        $price = $this->price();
        $payment = $this->payment($workspace, $price);

        $this->assertSame('activated', $this->activate($payment));
        $subscription = WorkspaceSubscription::query()->where('workspace_id', $workspace->id)->firstOrFail();

        $this->assertSame(WorkspaceSubscriptionStatus::Active, $subscription->status);
        $this->assertSame('sslcommerz', $subscription->provider);
        $this->assertSame('provider', $subscription->source);
        $this->assertSame($price->id, $subscription->plan_price_id);
        $this->assertSame(4900, $subscription->amount_minor);
        $this->assertTrue($subscription->current_period_ends_at->isFuture());
        $this->assertGreaterThan(27, now()->diffInDays($subscription->current_period_ends_at));
        $this->assertSame($price->plan->entitlements()->count(), $subscription->entitlements()->count());

        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', [
            'payment_id' => $payment->id,
            'workspace_subscription_id' => $subscription->id,
            'status' => 'applied',
        ]);
        $this->assertSame(5, app(WorkspaceEntitlementService::class)
            ->allowance($workspace, PlanFeature::SocialAccounts)->limit);
    }

    public function test_duplicate_processing_is_idempotent(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price());
        $this->assertSame('activated', $this->activate($payment));
        $this->assertSame('already_activated', $this->activate($payment));
        $this->assertSame(1, WorkspaceSubscription::query()->where('workspace_id', $workspace->id)->count());
        $this->assertSame(1, DB::table('billing_sslcommerz_fulfillments')->count());
    }

    public function test_pending_attempt_cannot_grant_paid_access(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price(), 'redirect_ready');
        $this->assertSame('not_verified', $this->activate($payment));
        $this->assertSame(0, WorkspaceSubscription::query()->count());
        $this->assertSame(0, DB::table('billing_sslcommerz_fulfillments')->count());
    }

    public function test_high_risk_attempt_cannot_grant_paid_access(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price(), 'risky');
        $this->assertSame('not_verified', $this->activate($payment));
        $this->assertSame(0, WorkspaceSubscription::query()->count());
    }

    public function test_workspace_suspension_holds_verified_payment(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price());
        DB::table('workspaces')->where('id', $workspace->id)->update(['status' => 'suspended']);

        $this->assertSame('held', $this->activate($payment));
        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', [
            'payment_id' => $payment->id,
            'status' => 'held',
            'reason' => 'workspace_not_active',
            'workspace_subscription_id' => null,
        ]);
        $this->assertSame(0, WorkspaceSubscription::query()->count());
    }

    public function test_price_mismatch_is_held_for_manual_review(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price());
        // Simulate corrupt server-side data (not provider callback input).
        DB::table('billing_sslcommerz_payments')
            ->where('id', $payment->id)
            ->update(['amount_minor' => 3900]);

        $this->assertSame('held', $this->activate($payment));
        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', [
            'payment_id' => $payment->id,
            'status' => 'held',
            'reason' => 'price_snapshot_mismatch',
        ]);
        $this->assertSame(0, WorkspaceSubscription::query()->count());
    }

    public function test_second_verified_payment_for_active_term_is_held(): void
    {
        $workspace = $this->workspace();
        $price = $this->price();
        $one = $this->payment($workspace, $price);
        $two = $this->payment($workspace, $price);

        $this->assertSame('activated', $this->activate($one));
        $this->assertSame('held', $this->activate($two));
        $this->assertSame('held', $this->activate($two));
        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', [
            'payment_id' => $two->id,
            'status' => 'held',
            'reason' => 'active_paid_subscription_exists',
        ]);
        $this->assertSame(1, WorkspaceSubscription::query()->count());
    }

    public function test_active_trial_can_convert_to_paid_immediately(): void
    {
        $workspace = $this->workspace();
        $price = $this->price(trialDays: 7);
        $trial = app(WorkspaceSubscriptionService::class)
            ->startTrial($workspace, $price->plan, $price);
        $payment = $this->payment($workspace, $price);

        $this->assertSame('activated', $this->activate($payment));
        $this->assertSame(WorkspaceSubscriptionStatus::Canceled, $trial->fresh()->status);
        $this->assertNotNull($trial->fresh()->ended_at);
        $this->assertSame(2, WorkspaceSubscription::query()->count());
        $this->assertSame(WorkspaceSubscriptionStatus::Active,
            WorkspaceSubscription::query()->where('workspace_id', $workspace->id)->latest('id')->firstOrFail()->status);
    }

    public function test_archived_price_still_honors_paid_checkout(): void
    {
        $workspace = $this->workspace();
        $oldPrice = $this->price();
        $payment = $this->payment($workspace, $oldPrice);

        app(PlanPriceCatalogService::class)->replaceActive(
            $oldPrice->plan,
            CreatePlanPriceData::fromArray([
                'currency' => 'BDT',
                'billing_interval' => 'monthly',
                'amount_minor' => 5900,
            ])
        );

        $this->assertSame('activated', $this->activate($payment));
        $subscription = WorkspaceSubscription::query()->firstOrFail();
        $this->assertSame($oldPrice->id, $subscription->plan_price_id);
        $this->assertSame(4900, $subscription->amount_minor);
    }

    public function test_yearly_price_creates_one_year_term(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price(interval: 'yearly'));
        $this->assertSame('activated', $this->activate($payment));
        $subscription = WorkspaceSubscription::query()->firstOrFail();
        $this->assertGreaterThan(360, now()->diffInDays($subscription->current_period_ends_at));
    }

    public function test_reconciliation_recovers_verified_but_unfulfilled_payment(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price());

        $this->assertSame(0, DB::table('billing_sslcommerz_fulfillments')->count());
        $this->assertSame(0, Artisan::call('billing:sslcommerz:reconcile-verified'));
        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', [
            'payment_id' => $payment->id,
            'status' => 'applied',
        ]);
        $this->assertSame(0, Artisan::call('billing:sslcommerz:reconcile-verified'));
        $this->assertSame(1, WorkspaceSubscription::query()->count());
    }

    public function test_real_ipn_controller_activates_only_after_server_validation(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price(), 'redirect_ready');
        $this->gateway->validation = [
            'status' => 'VALID',
            'tran_id' => $payment->tran_id,
            'amount' => '49.00',
            'currency' => 'BDT',
            'currency_type' => 'BDT',
            'store_id' => 'teststore',
            'risk_level' => '0',
            'bank_tran_id' => 'BNK_ABC',
        ];

        $payload = ['tran_id' => $payment->tran_id, 'val_id' => 'VALIDATION_ABC'];
        $this->postJson('/api/v1/billing/sslcommerz/ipn', $payload)->assertOk();
        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertSame(1, WorkspaceSubscription::query()->count());

        $this->postJson('/api/v1/billing/sslcommerz/ipn', $payload)->assertOk();
        $this->assertSame(1, $this->gateway->validationCalls);
        $this->assertSame(1, WorkspaceSubscription::query()->count());
    }

    public function test_invalid_provider_amount_does_not_activate_via_ipn(): void
    {
        $workspace = $this->workspace();
        $payment = $this->payment($workspace, $this->price(), 'redirect_ready');
        $this->gateway->validation = [
            'status' => 'VALID',
            'tran_id' => $payment->tran_id,
            'amount' => '12.00',
            'currency' => 'BDT',
            'currency_type' => 'BDT',
            'store_id' => 'teststore',
            'risk_level' => '0',
        ];

        $this->postJson('/api/v1/billing/sslcommerz/ipn', [
            'tran_id' => $payment->tran_id,
            'val_id' => 'VALIDATION_ABC',
        ])->assertStatus(422);
        $this->assertSame(0, WorkspaceSubscription::query()->count());
        $this->assertSame(0, DB::table('billing_sslcommerz_fulfillments')->count());
    }
}
