<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\BillingInvoiceService;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Domain\Billing\SslCommerz\Services\SslCommerzPaymentFinalizer;
use App\Domain\Billing\SslCommerz\Services\SslCommerzRenewalCheckoutService;
use App\Domain\Billing\SslCommerz\Services\SslCommerzSubscriptionActivationService;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\BillingInvoice;
use App\Models\BillingRenewalOrder;
use App\Models\BillingSslcommerzPayment;
use App\Models\PlanPrice;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FakeGatewayForRenewalTest implements SslCommerzGateway
{
    public array $lastPayload = [];
    public int $sessionCalls = 0;
    public array $validationResponse = [];

    public function createSession(array $payload): array
    {
        $this->lastPayload = $payload;
        $this->sessionCalls++;
        return [
            'status' => 'SUCCESS',
            'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?Q=fake',
            'sessionkey' => 'fake_session_' . $payload['tran_id'],
        ];
    }

    public function validate(string $validationId): array
    {
        return array_merge(['val_id' => $validationId], $this->validationResponse);
    }
}

class SslCommerzRenewalsAndReceiptsTest extends TestCase
{
    use RefreshDatabase;

    private FakeGatewayForRenewalTest $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeGatewayForRenewalTest();
        $this->app->instance(SslCommerzGateway::class, $this->fake);
        config()->set('sslcommerz_billing.sandbox', true);
        config()->set('sslcommerz_billing.store_id', 'teststore');
        config()->set('sslcommerz_billing.callback_base_url', 'https://example-public-tunnel.test');
        config()->set('saas_billing.supported_currencies', ['BDT', 'USD']);
        config()->set('saas_renewals.open_days_before_expiry', 14);
        config()->set('saas_renewals.reactivation_grace_days', 30);
    }

    /** @return array{User, Workspace} */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Subscription Workspace',
            'slug' => 'renew-' . strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return [$owner, Workspace::query()->findOrFail($id)];
    }

    private function createPlanPrice(): PlanPrice
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'renew_' . strtolower(Str::random(9)),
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

    /** @return array{User, Workspace, WorkspaceSubscription, BillingSslcommerzPayment} */
    private function paidWorkspace(): array
    {
        [$owner, $workspace] = $this->createWorkspace();
        $price = $this->createPlanPrice();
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
        $result = app(SslCommerzSubscriptionActivationService::class)->activateVerified($firstPayment);
        $this->assertSame('activated', $result);
        $sub = WorkspaceSubscription::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        return [$owner, $workspace, $sub, $firstPayment];
    }

    private function contact(): array
    {
        return [
            'name' => 'Example Owner', 'email' => 'owner@example.test',
            'phone' => '01711111111', 'address' => 'Road 1',
            'city' => 'Dhaka', 'postcode' => '1200', 'country' => 'Bangladesh',
        ];
    }

    private function dueSoon(WorkspaceSubscription $sub): void
    {
        $sub->forceFill(['current_period_ends_at' => now()->addDays(5)])->save();
    }

    private function makeRenewal(): array
    {
        [$owner, $workspace, $sub] = $this->paidWorkspace();
        $this->dueSoon($sub);
        $attempt = app(SslCommerzRenewalCheckoutService::class)
            ->begin($workspace, $owner, $this->contact());
        return [$owner, $workspace, $sub->refresh(), $attempt];
    }

    private function verifyPayment(BillingSslcommerzPayment $payment, string $status = 'verified'): void
    {
        $payment->forceFill([
            'status' => $status,
            'validation_id' => 'VAL' . (string) Str::ulid(),
            'risk_level' => $status === 'verified' ? 0 : 1,
            'verified_at' => $status === 'verified' ? now() : null,
        ])->save();
    }

    public function test_renewal_checkout_uses_agreed_price_and_does_not_grant_access(): void
    {
        [$owner, $workspace, $sub, $payment] = $this->makeRenewal();
        $this->assertSame(4900, $payment->amount_minor);
        $this->assertSame('49.00', $this->fake->lastPayload['total_amount']);
        $this->assertSame('redirect_ready', $payment->status);
        $this->assertSame(1, WorkspaceSubscription::query()->where('workspace_id', $workspace->id)->count());
        $this->assertDatabaseHas('billing_renewal_orders', [
            'payment_id' => $payment->id, 'subscription_id' => $sub->id, 'status' => 'pending',
        ]);
    }

    public function test_existing_checkout_reuses_same_session_without_second_charge_attempt(): void
    {
        [$owner, $workspace, $sub, $first] = $this->makeRenewal();
        $second = app(SslCommerzRenewalCheckoutService::class)->begin($workspace, $owner, $this->contact());
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, $this->fake->sessionCalls);
    }

    public function test_early_renewal_is_denied(): void
    {
        [$owner, $workspace] = $this->paidWorkspace();
        $this->expectException(ValidationException::class);
        app(SslCommerzRenewalCheckoutService::class)->begin($workspace, $owner, $this->contact());
    }

    public function test_non_owner_cannot_renew(): void
    {
        [, $workspace, $sub] = $this->paidWorkspace();
        $this->dueSoon($sub);
        $this->expectException(ValidationException::class);
        app(SslCommerzRenewalCheckoutService::class)->begin(
            $workspace, User::factory()->create(), $this->contact()
        );
    }

    public function test_unverified_payment_never_extends_term(): void
    {
        [, , $sub, $payment] = $this->makeRenewal();
        $before = $sub->current_period_ends_at->toDateTimeString();
        $this->assertSame('not_verified', app(SslCommerzPaymentFinalizer::class)->activateVerified($payment));
        $this->assertSame($before, $sub->fresh()->current_period_ends_at->toDateTimeString());
        $this->assertSame(0, BillingInvoice::query()->count());
    }

    public function test_verified_renewal_extends_once_and_issues_receipt(): void
    {
        [, $workspace, $sub, $payment] = $this->makeRenewal();
        $oldEnd = $sub->current_period_ends_at->copy();
        $this->verifyPayment($payment);
        $this->assertSame('activated', app(SslCommerzPaymentFinalizer::class)->activateVerified($payment));
        $this->assertSame(1, WorkspaceSubscription::query()->where('workspace_id', $workspace->id)->count());
        $this->assertTrue($sub->fresh()->current_period_ends_at->greaterThan($oldEnd));
        $this->assertDatabaseHas('billing_renewal_orders', ['payment_id' => $payment->id, 'status' => 'paid']);
        $this->assertDatabaseHas('billing_invoices', ['payment_id' => $payment->id, 'amount_minor' => 4900]);
        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', [
            'payment_id' => $payment->id, 'status' => 'applied', 'workspace_subscription_id' => $sub->id,
        ]);
    }

    public function test_verified_ipn_runs_the_complete_renewal_fulfillment_chain(): void
    {
        [, , $sub, $payment] = $this->makeRenewal();
        $oldEnd = $sub->current_period_ends_at->copy();
        $this->fake->validationResponse = [
            'status' => 'VALID',
            'tran_id' => $payment->tran_id,
            'amount' => '49.00',
            'currency' => 'BDT',
            'currency_type' => 'BDT',
            'store_id' => 'teststore',
            'risk_level' => '0',
            'bank_tran_id' => 'BANK_TXN_RENEW',
        ];
        $this->postJson('/api/v1/billing/sslcommerz/ipn', [
            'tran_id' => $payment->tran_id,
            'val_id' => 'VALIDATION_RENEW_001',
            'status' => 'VALID',
        ])->assertOk();
        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertTrue($sub->fresh()->current_period_ends_at->greaterThan($oldEnd));
        $this->assertDatabaseHas('billing_renewal_orders', [
            'payment_id' => $payment->id, 'status' => 'paid',
        ]);
        $this->assertDatabaseHas('billing_invoices', [
            'payment_id' => $payment->id, 'amount_minor' => 4900,
        ]);
    }

    public function test_duplicate_fulfillment_does_not_add_another_term_or_receipt(): void
    {
        [, , $sub, $payment] = $this->makeRenewal();
        $this->verifyPayment($payment);
        $service = app(SslCommerzPaymentFinalizer::class);
        $this->assertSame('activated', $service->activateVerified($payment));
        $end = $sub->fresh()->current_period_ends_at->toDateTimeString();
        $this->assertSame('already_activated', $service->activateVerified($payment));
        $this->assertSame($end, $sub->fresh()->current_period_ends_at->toDateTimeString());
        $this->assertSame(1, BillingInvoice::query()->where('payment_id', $payment->id)->count());
    }

    public function test_tampered_amount_is_held_without_extension(): void
    {
        [, , $sub, $payment] = $this->makeRenewal();
        $originalEnd = $sub->current_period_ends_at->toDateTimeString();
        $this->verifyPayment($payment);
        DB::table('billing_sslcommerz_payments')->where('id', $payment->id)->update(['amount_minor' => 3900]);
        $this->assertSame('held', app(SslCommerzPaymentFinalizer::class)->activateVerified($payment));
        $this->assertSame($originalEnd, $sub->fresh()->current_period_ends_at->toDateTimeString());
        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', ['payment_id' => $payment->id, 'reason' => 'renewal_amount_mismatch']);
        $this->assertSame(0, BillingInvoice::query()->count());
    }

    public function test_second_paid_order_for_same_period_is_held_instead_of_extending_twice(): void
    {
        [$owner, $workspace, $sub, $first] = $this->makeRenewal();
        $anchor = $sub->current_period_ends_at->copy();
        $second = BillingSslcommerzPayment::query()->create([
            'tran_id' => 'SC' . (string) Str::ulid(),
            'workspace_id' => $workspace->id,
            'plan_price_id' => $sub->plan_price_id,
            'initiated_by' => $owner->id,
            'status' => 'pending',
            'amount_minor' => $sub->amount_minor,
            'currency' => 'BDT',
        ]);
        (new BillingRenewalOrder())->forceFill([
            'payment_id' => $second->id,
            'workspace_id' => $workspace->id,
            'subscription_id' => $sub->id,
            'status' => 'pending',
            'checkout_expires_at' => now()->addMinutes(30),
            'expected_period_ends_at' => $anchor,
        ])->save();
        $this->verifyPayment($first);
        $this->verifyPayment($second);
        $service = app(SslCommerzPaymentFinalizer::class);
        $this->assertSame('activated', $service->activateVerified($first));
        $end = $sub->fresh()->current_period_ends_at->toDateTimeString();
        $this->assertSame('held', $service->activateVerified($second));
        $this->assertSame($end, $sub->fresh()->current_period_ends_at->toDateTimeString());
        $this->assertDatabaseHas('billing_sslcommerz_fulfillments', [
            'payment_id' => $second->id,
            'status' => 'held',
            'reason' => 'period_already_changed',
        ]);
        $this->assertSame(1, BillingInvoice::query()->count());
    }

    public function test_risky_payment_does_not_renew(): void
    {
        [, , $sub, $payment] = $this->makeRenewal();
        $this->verifyPayment($payment, 'risky');
        $this->assertSame('not_verified', app(SslCommerzPaymentFinalizer::class)->activateVerified($payment));
        $this->assertDatabaseMissing('billing_sslcommerz_fulfillments', ['payment_id' => $payment->id]);
    }

    public function test_first_purchase_receipt_is_recovered_idempotently(): void
    {
        [, , $sub, $firstPayment] = $this->paidWorkspace();
        $service = app(BillingInvoiceService::class);
        $one = $service->issueFromAppliedPayment($firstPayment);
        $two = $service->issueFromAppliedPayment($firstPayment);
        $this->assertNotNull($one);
        $this->assertSame($one->id, $two->id);
        $this->assertSame(1, BillingInvoice::query()->count());
    }

    public function test_customer_billing_history_is_scoped_to_owned_workspace(): void
    {
        [$owner, $workspace, $sub, $payment] = $this->paidWorkspace();
        app(BillingInvoiceService::class)->issueFromAppliedPayment($payment);
        [$stranger] = $this->createWorkspace();
        $this->actingAs($stranger)->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/history')
            ->assertForbidden();
        $this->actingAs($owner)->getJson('/api/v1/workspaces/' . $workspace->public_id . '/billing/history')
            ->assertOk()->assertJsonCount(1, 'receipts.data');
    }

    public function test_unauthed_renewal_endpoint_is_protected(): void
    {
        $this->postJson('/api/v1/workspaces/' . (string) Str::ulid() . '/billing/renewals/checkout', [])
            ->assertUnauthorized();
    }

    public function test_expired_paid_term_is_marked_expired_by_command(): void
    {
        [, , $sub] = $this->paidWorkspace();
        $sub->forceFill(['current_period_ends_at' => now()->subDay()])->save();
        $this->artisan('billing:subscriptions:expire')->assertExitCode(0);
        $this->assertSame(WorkspaceSubscriptionStatus::Expired, $sub->fresh()->status);
    }

    public function test_verified_success_return_runs_the_complete_renewal_fulfillment_chain(): void
    {
        [, , $sub, $payment] = $this->makeRenewal();
        $oldEnd = $sub->current_period_ends_at->copy();
        $this->fake->validationResponse = [
            'status' => 'VALID',
            'tran_id' => $payment->tran_id,
            'amount' => '49.00',
            'currency' => 'BDT',
            'currency_type' => 'BDT',
            'store_id' => 'teststore',
            'risk_level' => '0',
            'bank_tran_id' => 'BANK_TXN_RENEW_SUCCESS',
        ];
        $this->postJson('/api/v1/billing/sslcommerz/success', [
            'tran_id' => $payment->tran_id,
            'val_id' => 'VALIDATION_RENEW_SUCCESS_001',
            'status' => 'VALID',
        ])->assertOk()
            ->assertJsonPath('payment_verification', 'verified')
            ->assertJsonPath('subscription_fulfillment', 'activated');
        $this->assertTrue($sub->fresh()->current_period_ends_at->greaterThan($oldEnd));
        $this->assertDatabaseHas('billing_renewal_orders', [
            'payment_id' => $payment->id, 'status' => 'paid',
        ]);
        $this->assertDatabaseHas('billing_invoices', [
            'payment_id' => $payment->id, 'amount_minor' => 4900,
        ]);
    }

    public function test_reconcile_recovers_verified_renewal_without_duplicate_term_or_receipt(): void
    {
        [, , $sub, $payment] = $this->makeRenewal();
        $oldEnd = $sub->current_period_ends_at->copy();
        $this->verifyPayment($payment);
        $this->artisan('billing:sslcommerz:reconcile-verified')->assertExitCode(0);
        $this->assertTrue($sub->fresh()->current_period_ends_at->greaterThan($oldEnd));
        $this->assertDatabaseHas('billing_renewal_orders', [
            'payment_id' => $payment->id, 'status' => 'paid',
        ]);
        $this->assertDatabaseHas('billing_invoices', [
            'payment_id' => $payment->id, 'amount_minor' => 4900,
        ]);
        $this->artisan('billing:sslcommerz:reconcile-verified')->assertExitCode(0);
        $this->assertSame(1, BillingInvoice::query()->where('payment_id', $payment->id)->count());
    }
}
