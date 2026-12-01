<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Domain\Billing\SslCommerz\Services\SslCommerzSubscriptionActivationService;
use App\Models\BillingInvoice;
use App\Models\BillingRenewalOrder;
use App\Models\BillingSslcommerzFulfillment;
use App\Models\BillingSslcommerzPayment;
use App\Models\PlanPrice;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Dev-only test payments (Module 8): the whole subscribe flow without
 * the gateway and without real money, through the real fulfillment chain.
 *
 * The gateway fake below THROWS if called: any test-mode checkout that
 * touched the gateway fails loudly instead of silently succeeding.
 */
final class ThrowingGatewayForTestPayments implements SslCommerzGateway
{
    public int $sessionCalls = 0;

    public function createSession(array $payload): array
    {
        $this->sessionCalls++;

        throw new RuntimeException('Gateway must not be called in test mode.');
    }

    public function validate(string $validationId): array
    {
        return ['val_id' => $validationId];
    }
}

final class CountingGatewayForTestPayments implements SslCommerzGateway
{
    public int $sessionCalls = 0;

    public function createSession(array $payload): array
    {
        $this->sessionCalls++;

        return [
            'status' => 'SUCCESS',
            'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?Q=fake',
            'sessionkey' => 'fake_session_' . $payload['tran_id'],
        ];
    }

    public function validate(string $validationId): array
    {
        return ['val_id' => $validationId];
    }
}

class TestPaymentTest extends TestCase
{
    use RefreshDatabase;

    private ThrowingGatewayForTestPayments $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new ThrowingGatewayForTestPayments();
        $this->app->instance(SslCommerzGateway::class, $this->gateway);
        config()->set('sslcommerz_billing.sandbox', true);
        config()->set('sslcommerz_billing.store_id', 'teststore');
        config()->set('sslcommerz_billing.callback_base_url', 'https://example-public-tunnel.test');
        config()->set('saas_billing.supported_currencies', ['BDT', 'USD']);
        config()->set('saas_renewals.open_days_before_expiry', 14);
        config()->set('saas_renewals.reactivation_grace_days', 30);
        config()->set('saas_renewals.checkout_expiry_minutes', 30);
        // Test mode ON by default here (APP_ENV is `testing`, so the
        // environment half of the gate is satisfied). Individual tests
        // turn it off or fake production to prove the gate fails closed.
        config()->set('payments.test_mode', true);
    }

    protected function tearDown(): void
    {
        // The production-env test re-detects the environment; put it back.
        app()->detectEnvironment(fn () => 'testing');
        parent::tearDown();
    }

    /** @return array{User, Workspace} */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Test Payments Workspace',
            'slug' => 'testpay-' . strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, Workspace::query()->findOrFail($id)];
    }

    /**
     * Builds a plan exactly as the Filament admin loop would: draft plan,
     * active BDT price, required entitlements enabled, then publish.
     * Publish itself refuses a plan without an active price or without the
     * required entitlements, so a plan that reaches this state is one a
     * staff member could actually have produced in the admin panel.
     */
    private function createPurchasablePlan(string $code): PlanPrice
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => $code,
            'name' => 'Professional',
        ]));
        $price = app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'monthly', 'amount_minor' => 4900,
        ]));
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 5],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 300],
        ]);
        app(PlanLifecycleService::class)->publish($plan);

        return $price->refresh();
    }

    private function contact(): array
    {
        return [
            'name' => 'Example Owner', 'email' => 'owner@example.test',
            'phone' => '01711111111', 'address' => 'Road 1',
            'city' => 'Dhaka', 'postcode' => '1200', 'country' => 'Bangladesh',
        ];
    }

    /** @return array{string, string} [transaction_id, test_pay_url] */
    private function checkout(User $owner, Workspace $workspace, PlanPrice $price): array
    {
        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/billing/sslcommerz/checkout',
            array_merge(['plan_price_id' => $price->getKey()], $this->contact())
        );
        $res->assertCreated()
            ->assertJsonPath('test_mode', true)
            ->assertJsonPath('status', 'redirect_ready')
            ->assertJsonPath('checkout_url', null);

        return [$res->json('transaction_id'), $res->json('test_pay_url')];
    }

    private function testPay(User $owner, Workspace $workspace, string $transactionId)
    {
        return $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/billing/test-pay',
            ['transaction_id' => $transactionId]
        );
    }

    public function test_checkout_in_test_mode_does_not_call_the_gateway(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('testpay_' . strtolower(Str::random(9)));

        [$tranId, $testPayUrl] = $this->checkout($owner, $workspace, $price);

        $this->assertSame(0, $this->gateway->sessionCalls);
        $this->assertSame('/workspaces/' . $workspace->public_id . '/billing/test-pay', $testPayUrl);
        $this->assertDatabaseHas('billing_sslcommerz_payments', [
            'tran_id' => $tranId, 'status' => 'redirect_ready', 'is_test' => true,
            'gateway_url' => null, 'amount_minor' => 4900,
        ]);
    }

    public function test_checkout_in_real_mode_still_calls_the_gateway(): void
    {
        config()->set('payments.test_mode', false);
        $counting = new CountingGatewayForTestPayments();
        $this->app->instance(SslCommerzGateway::class, $counting);
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('real_' . strtolower(Str::random(9)));

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/billing/sslcommerz/checkout',
            array_merge(['plan_price_id' => $price->getKey()], $this->contact())
        );

        $res->assertCreated()
            ->assertJsonPath('test_mode', false)
            ->assertJsonPath('status', 'redirect_ready')
            ->assertJsonMissingPath('test_pay_url');
        $this->assertStringStartsWith('https://sandbox.sslcommerz.com/', (string) $res->json('checkout_url'));
        $this->assertSame(1, $counting->sessionCalls);
        $this->assertDatabaseHas('billing_sslcommerz_payments', [
            'tran_id' => $res->json('transaction_id'), 'is_test' => false,
        ]);
    }

    public function test_test_pay_activates_subscription_and_issues_one_receipt(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('full_' . strtolower(Str::random(9)));
        [$tranId] = $this->checkout($owner, $workspace, $price);

        $this->testPay($owner, $workspace, $tranId)
            ->assertOk()
            ->assertJsonPath('is_test', true)
            ->assertJsonPath('fulfillment_status', 'applied')
            ->assertJsonPath('fulfillment', 'activated')
            ->assertJsonPath('subscription.status', 'active');

        $this->assertSame(1, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(1, BillingInvoice::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(1, BillingSslcommerzFulfillment::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertDatabaseHas('billing_sslcommerz_payments', [
            'tran_id' => $tranId, 'status' => 'verified', 'is_test' => true,
            'risk_level' => 0, 'validation_id' => 'TEST-' . $tranId,
        ]);

        // The status page reads these two endpoints: both must show the
        // test payment as applied and flagged TEST.
        $this->actingAs($owner)->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/subscription')
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->actingAs($owner)->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/payments')
            ->assertOk()
            ->assertJsonPath('payments.data.0.is_test', true)
            ->assertJsonPath('payments.data.0.fulfillment_status', 'applied');
        $this->actingAs($owner)->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/history')
            ->assertOk()
            ->assertJsonPath('payments.data.0.is_test', true)
            ->assertJsonPath('receipts.data.0.is_test', true);
        $receiptNumber = BillingInvoice::query()->firstOrFail()->invoice_number;
        $this->actingAs($owner)->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/receipts/' . $receiptNumber)
            ->assertOk()->assertJsonPath('is_test', true);
    }

    public function test_double_test_pay_is_idempotent(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('idem_' . strtolower(Str::random(9)));
        [$tranId] = $this->checkout($owner, $workspace, $price);

        $this->testPay($owner, $workspace, $tranId)->assertOk()
            ->assertJsonPath('fulfillment', 'activated');
        $end = WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->firstOrFail()
            ->current_period_ends_at->toDateTimeString();

        // Second call: already-applied state, no new term or receipt.
        $this->testPay($owner, $workspace, $tranId)->assertOk()
            ->assertJsonPath('fulfillment', 'already_activated')
            ->assertJsonPath('fulfillment_status', 'applied');

        $this->assertSame(1, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame($end, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->firstOrFail()
            ->current_period_ends_at->toDateTimeString());
        $this->assertSame(1, BillingInvoice::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(1, BillingSslcommerzFulfillment::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_test_pay_returns_404_when_test_mode_off(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('off_' . strtolower(Str::random(9)));
        [$tranId] = $this->checkout($owner, $workspace, $price);

        config()->set('payments.test_mode', false);

        $this->testPay($owner, $workspace, $tranId)->assertNotFound();
        // Untouched: still an unfinished redirect_ready test payment.
        $this->assertDatabaseHas('billing_sslcommerz_payments', [
            'tran_id' => $tranId, 'status' => 'redirect_ready',
        ]);
        $this->assertSame(0, WorkspaceSubscription::query()->count());
    }

    public function test_test_pay_returns_404_in_production_even_with_flag_true(): void
    {
        // NOTE: config('app.env') does NOT drive app()->environment() —
        // the environment is the app instance's `env` binding, so the
        // production simulation here uses detectEnvironment(), the same
        // override the framework itself uses at boot.
        app()->detectEnvironment(fn () => 'production');
        $this->assertTrue(app()->environment('production'));

        $counting = new CountingGatewayForTestPayments();
        $this->app->instance(SslCommerzGateway::class, $counting);
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('prod_' . strtolower(Str::random(9)));

        // With the flag true in production, test mode is silently OFF:
        // checkout goes to the real gateway and announces test_mode false.
        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/billing/sslcommerz/checkout',
            array_merge(['plan_price_id' => $price->getKey()], $this->contact())
        );
        $res->assertCreated()->assertJsonPath('test_mode', false);
        $this->assertSame(1, $counting->sessionCalls);
        $tranId = (string) $res->json('transaction_id');

        $this->testPay($owner, $workspace, $tranId)->assertNotFound();
        $this->assertSame(0, WorkspaceSubscription::query()->count());
    }

    public function test_non_owner_gets_403_and_unknown_transaction_gets_404(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('auth_' . strtolower(Str::random(9)));
        [$tranId] = $this->checkout($owner, $workspace, $price);

        [$stranger] = $this->createWorkspace();
        $this->testPay($stranger, $workspace, $tranId)->assertForbidden();

        // A tran_id from another workspace must not leak its existence —
        // the caller owns the other workspace, so the 404 comes from the
        // scoped payment lookup, not from workspace access.
        [$otherOwner, $otherWorkspace] = $this->createWorkspace();
        $this->testPay($otherOwner, $otherWorkspace, $tranId)->assertNotFound();

        $this->testPay($owner, $workspace, 'SC' . (string) Str::ulid())->assertNotFound();
        $this->assertSame(0, WorkspaceSubscription::query()->count());
    }

    public function test_verified_real_payment_is_never_re_marked_by_test_pay(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('real2_' . strtolower(Str::random(9)));
        $payment = BillingSslcommerzPayment::query()->create([
            'tran_id' => 'SC' . (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'plan_price_id' => $price->getKey(),
            'initiated_by' => $owner->getKey(),
            'status' => 'verified',
            'is_test' => false,
            'amount_minor' => $price->amount_minor,
            'currency' => 'BDT',
            'validation_id' => 'VAL' . (string) Str::ulid(),
            'risk_level' => 0,
            'verified_at' => now(),
        ]);

        $this->testPay($owner, $workspace, $payment->tran_id)->assertUnprocessable();
        $this->assertSame(0, BillingSslcommerzFulfillment::query()->count());
        $this->assertSame(0, WorkspaceSubscription::query()->count());
        $this->assertSame('verified', $payment->fresh()->status);
    }

    public function test_renewal_test_pay_extends_term_and_retry_reuses_payment(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('ren_' . strtolower(Str::random(9)));

        // Paid workspace first, via the real activation service.
        $firstPayment = BillingSslcommerzPayment::query()->create([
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
        $this->assertSame('activated', app(SslCommerzSubscriptionActivationService::class)->activateVerified($firstPayment));
        $sub = WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $sub->forceFill(['current_period_ends_at' => now()->addDays(5)])->save();
        $oldEnd = $sub->fresh()->current_period_ends_at->copy();

        // Renewal checkout in test mode: no gateway call, test_pay_url given.
        $renewal = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/billing/renewals/checkout',
            $this->contact()
        );
        $renewal->assertCreated()
            ->assertJsonPath('test_mode', true)
            ->assertJsonPath('status', 'redirect_ready')
            ->assertJsonPath('checkout_url', null);
        $this->assertSame(0, $this->gateway->sessionCalls);
        $renewalTranId = (string) $renewal->json('transaction_id');
        $this->assertDatabaseHas('billing_renewal_orders', [
            'payment_id' => BillingSslcommerzPayment::query()->where('tran_id', $renewalTranId)->firstOrFail()->getKey(),
            'status' => 'pending',
        ]);

        // Retry before paying: must reuse the same test payment, not error
        // with "session is being prepared".
        $retry = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/' . $workspace->public_id . '/billing/renewals/checkout',
            $this->contact()
        );
        $retry->assertCreated()->assertJsonPath('transaction_id', $renewalTranId);
        $this->assertSame(0, $this->gateway->sessionCalls);

        // Test-pay the renewal: term extended, order paid, one receipt.
        $this->testPay($owner, $workspace, $renewalTranId)->assertOk()
            ->assertJsonPath('fulfillment', 'activated')
            ->assertJsonPath('fulfillment_status', 'applied');
        $this->assertTrue($sub->fresh()->current_period_ends_at->greaterThan($oldEnd));
        $this->assertSame(1, WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertDatabaseHas('billing_renewal_orders', [
            'payment_id' => BillingSslcommerzPayment::query()->where('tran_id', $renewalTranId)->firstOrFail()->getKey(),
            'status' => 'paid',
        ]);
        $this->assertSame(1, BillingInvoice::query()
            ->where('payment_id', BillingSslcommerzPayment::query()->where('tran_id', $renewalTranId)->firstOrFail()->getKey())
            ->count());

        // Second test-pay: idempotent, term unchanged.
        $end = $sub->fresh()->current_period_ends_at->toDateTimeString();
        $this->testPay($owner, $workspace, $renewalTranId)->assertOk()
            ->assertJsonPath('fulfillment', 'already_activated');
        $this->assertSame($end, $sub->fresh()->current_period_ends_at->toDateTimeString());
    }

    public function test_admin_loop_published_plan_appears_purchasable_and_draft_does_not(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPurchasablePlan('loop_' . strtolower(Str::random(9)));

        // A second plan left as a draft (never published) must stay hidden.
        $draft = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'draft_' . strtolower(Str::random(9)),
            'name' => 'Draft Only',
        ]));

        $res = $this->actingAs($owner)->getJson('/api/v1/billing/plans');
        $res->assertOk();
        $plans = collect($res->json('plans'));
        $published = $plans->firstWhere('code', $price->plan->code);
        $this->assertNotNull($published, 'Published plan missing from the customer catalog.');
        $listedPrice = collect($published['prices'])->firstWhere('id', $price->getKey());
        $this->assertNotNull($listedPrice);
        $this->assertTrue((bool) $listedPrice['purchasable']);
        $this->assertSame(4900, $listedPrice['amount_minor']);
        $this->assertNull($plans->firstWhere('code', $draft->code));
    }

    public function test_unauthenticated_test_pay_is_unauthorized(): void
    {
        $this->postJson('/api/v1/workspaces/' . (string) Str::ulid() . '/billing/test-pay', [
            'transaction_id' => 'SC' . (string) Str::ulid(),
        ])->assertUnauthorized();
    }
}
