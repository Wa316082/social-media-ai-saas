<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Domain\Billing\SslCommerz\Contracts\SslCommerzGateway;
use App\Domain\Billing\SslCommerz\Services\SslCommerzCheckoutService;
use App\Domain\Billing\SslCommerz\Services\SslCommerzVerificationService;
use App\Models\BillingSslcommerzPayment;
use App\Models\PlanPrice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FakeSslCommerzGateway implements SslCommerzGateway
{
    public array $payload = [];
    public array $validation = [];
    public int $validationCalls = 0;

    public function createSession(array $payload): array
    {
        $this->payload = $payload;
        return [
            'status' => 'SUCCESS',
            'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?Q=fake',
            'sessionkey' => 'session_fake_' . $payload['tran_id'],
        ];
    }

    public function validate(string $validationId): array
    {
        $this->validationCalls++;
        return array_merge(['val_id' => $validationId], $this->validation);
    }
}

class SslCommerzGatewayTest extends TestCase
{
    use RefreshDatabase;

    private FakeSslCommerzGateway $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeSslCommerzGateway();
        $this->app->instance(SslCommerzGateway::class, $this->fake);
        config()->set('sslcommerz_billing.sandbox', true);
        config()->set('sslcommerz_billing.store_id', 'teststore');
        config()->set('sslcommerz_billing.callback_base_url', 'https://public-tunnel.example.test');
    }

    private function workspace(): array
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Example Workspace',
            'slug' => 'billing-' . strtolower(Str::random(10)),
            'timezone' => 'UTC', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$owner, Workspace::query()->findOrFail($id)];
    }

    private function price(string $currency = 'BDT', int $minor = 4900, bool $publish = true): PlanPrice
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'starter_' . strtolower(Str::random(8)),
            'name' => 'Starter',
        ]));
        $price = app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
            'currency' => $currency,
            'billing_interval' => 'monthly',
            'amount_minor' => $minor,
        ]));
        if ($publish) {
            app(PlanEntitlementService::class)->updateDraft($plan, [
                ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 3],
                ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 100],
            ]);
            app(PlanLifecycleService::class)->publish($plan);
        }
        return $price;
    }

    private function contact(): array
    {
        return [
            'name' => 'Test Buyer', 'email' => 'buyer@example.test',
            'phone' => '01711111111', 'address' => '123 Main Road',
            'city' => 'Dhaka', 'postcode' => '1200', 'country' => 'Bangladesh',
        ];
    }

    private function createPaymentSession(): BillingSslcommerzPayment
    {
        [$owner, $workspace] = $this->workspace();
        return app(SslCommerzCheckoutService::class)->begin($workspace, $owner, $this->price(), $this->contact());
    }

    private function validation(BillingSslcommerzPayment $attempt, string $risk = '0'): array
    {
        return [
            'status' => 'VALID', 'tran_id' => $attempt->tran_id,
            'amount' => '49.00', 'currency' => 'BDT', 'currency_type' => 'BDT',
            'store_id' => 'teststore', 'risk_level' => $risk,
            'bank_tran_id' => 'BNK_123',
        ];
    }

    public function test_creates_sandbox_checkout_from_server_price(): void
    {
        $attempt = $this->createPaymentSession();
        $this->assertSame('redirect_ready', $attempt->status);
        $this->assertSame(4900, $attempt->amount_minor);
        $this->assertSame('49.00', $this->fake->payload['total_amount']);
        $this->assertSame($attempt->tran_id, $this->fake->payload['tran_id']);
        $this->assertStringStartsWith('https://public-tunnel.example.test/api/', $this->fake->payload['ipn_url']);
        $this->assertSame(0, DB::table('workspace_subscriptions')->count());
    }

    public function test_customer_cannot_checkout_another_workspace(): void
    {
        [, $workspace] = $this->workspace();
        $stranger = User::factory()->create();
        $this->expectException(ValidationException::class);
        app(SslCommerzCheckoutService::class)->begin($workspace, $stranger, $this->price(), $this->contact());
    }

    public function test_draft_plan_is_not_purchasable(): void
    {
        [$owner, $workspace] = $this->workspace();
        $this->expectException(ValidationException::class);
        app(SslCommerzCheckoutService::class)->begin($workspace, $owner, $this->price(publish: false), $this->contact());
    }

    public function test_non_bdt_price_is_rejected_without_fx_verification(): void
    {
        [$owner, $workspace] = $this->workspace();
        $this->expectException(ValidationException::class);
        app(SslCommerzCheckoutService::class)->begin($workspace, $owner, $this->price('USD'), $this->contact());
    }

    public function test_amount_below_gateway_minimum_is_rejected(): void
    {
        [$owner, $workspace] = $this->workspace();
        $this->expectException(ValidationException::class);
        app(SslCommerzCheckoutService::class)->begin($workspace, $owner, $this->price('BDT', 999), $this->contact());
    }

    public function test_validated_ipn_records_verified_payment_without_granting_access(): void
    {
        $attempt = $this->createPaymentSession();
        $this->fake->validation = $this->validation($attempt);
        $result = app(SslCommerzVerificationService::class)->process([
            'tran_id' => $attempt->tran_id, 'val_id' => 'VAL_123', 'status' => 'VALID',
        ], 'ipn');
        $this->assertSame('verified', $result);
        $this->assertSame('verified', $attempt->fresh()->status);
        $this->assertNotNull($attempt->fresh()->verified_at);
        $this->assertSame(0, DB::table('workspace_subscriptions')->count());
        $this->assertDatabaseHas('billing_sslcommerz_callbacks', ['payment_id' => $attempt->id, 'result' => 'verified']);
    }

    public function test_tampered_amount_cannot_verify_payment(): void
    {
        $attempt = $this->createPaymentSession();
        $this->fake->validation = array_merge($this->validation($attempt), ['amount' => '39.00']);
        $result = app(SslCommerzVerificationService::class)->process([
            'tran_id' => $attempt->tran_id, 'val_id' => 'VAL_123',
        ], 'ipn');
        $this->assertSame('rejected', $result);
        $this->assertSame('redirect_ready', $attempt->fresh()->status);
    }

    public function test_wrong_provider_transaction_id_is_rejected(): void
    {
        $attempt = $this->createPaymentSession();
        $this->fake->validation = array_merge($this->validation($attempt), ['tran_id' => 'wrong']);
        $this->assertSame('rejected', app(SslCommerzVerificationService::class)->process([
            'tran_id' => $attempt->tran_id, 'val_id' => 'VAL_123',
        ], 'ipn'));
    }

    public function test_high_risk_payment_is_held(): void
    {
        $attempt = $this->createPaymentSession();
        $this->fake->validation = $this->validation($attempt, '1');
        $this->assertSame('risky', app(SslCommerzVerificationService::class)->process([
            'tran_id' => $attempt->tran_id, 'val_id' => 'VAL_123',
        ], 'ipn'));
        $this->assertSame('risky', $attempt->fresh()->status);
        $this->assertNull($attempt->fresh()->verified_at);
    }

    public function test_duplicate_ipn_does_not_repeat_external_validation(): void
    {
        $attempt = $this->createPaymentSession();
        $this->fake->validation = $this->validation($attempt);
        $service = app(SslCommerzVerificationService::class);
        $data = ['tran_id' => $attempt->tran_id, 'val_id' => 'VAL_123'];
        $this->assertSame('verified', $service->process($data, 'ipn'));
        $this->assertSame('duplicate', $service->process($data, 'ipn'));
        $this->assertSame(1, $this->fake->validationCalls);
    }

    public function test_unknown_transaction_is_ignored(): void
    {
        $this->assertSame('ignored', app(SslCommerzVerificationService::class)->process([
            'tran_id' => 'SCUNKNOWN', 'val_id' => 'VAL_123',
        ], 'ipn'));
        $this->assertSame(0, $this->fake->validationCalls);
    }

    public function test_unauthenticated_checkout_route_denied(): void
    {
        $this->postJson('/api/v1/workspaces/invalid/billing/sslcommerz/checkout', [])
            ->assertUnauthorized();
    }
}
