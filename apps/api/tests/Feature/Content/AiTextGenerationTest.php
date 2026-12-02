<?php

namespace Tests\Feature\Content;

use App\Domain\Billing\Data\CreatePlanData;
use App\Domain\Billing\Data\CreatePlanPriceData;
use App\Domain\Billing\Services\PlanCatalogService;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Billing\Services\PlanLifecycleService;
use App\Domain\Billing\Services\PlanPriceCatalogService;
use App\Enums\BillingInterval;
use App\Enums\PlanFeature;
use App\Enums\WorkspaceSubscriptionStatus;
use App\Models\AiGeneration;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Module 10 (docs 6.1): AI text generation — stub driver, OpenAI
 * driver, missing-key 422, monthly credit entitlement.
 * All OpenAI HTTP is faked — no real model call is ever made.
 */
class AiTextGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('ai.stub', false);
        config()->set('ai.openai.api_key', null);
        config()->set('ai.openai.model', 'gpt-4o-mini');
    }

    /** @return array{User, Workspace} */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $id = \Illuminate\Support\Facades\DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'AI Workspace',
            'slug' => 'ai-'.strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, Workspace::query()->findOrFail($id)];
    }

    private function createSubscription(Workspace $workspace, ?int $aiLimit = 100): WorkspaceSubscription
    {
        $plan = app(PlanCatalogService::class)->createDraft(CreatePlanData::fromArray([
            'code' => 'ai_'.strtolower(Str::random(6)),
            'name' => 'AI Plan',
        ]));
        $price = app(PlanPriceCatalogService::class)->replaceActive($plan, CreatePlanPriceData::fromArray([
            'currency' => 'BDT', 'billing_interval' => 'monthly', 'amount_minor' => 4900,
        ]));
        app(PlanEntitlementService::class)->updateDraft($plan, [
            ['feature_key' => 'social_accounts.max', 'is_enabled' => true, 'limit_value' => 10],
            ['feature_key' => 'scheduled_posts.monthly', 'is_enabled' => true, 'limit_value' => 300],
            ['feature_key' => 'ai_text_credits.monthly', 'is_enabled' => true, 'limit_value' => $aiLimit],
        ]);
        app(PlanLifecycleService::class)->publish($plan);
        /** @var \App\Models\PlanPrice $price */
        $price = $price->refresh();

        $subscription = WorkspaceSubscription::create([
            'workspace_id' => $workspace->getKey(),
            'plan_id' => $plan->getKey(),
            'plan_price_id' => $price->getKey(),
            'status' => WorkspaceSubscriptionStatus::Active,
            'source' => 'provider',
            'currency' => 'BDT',
            'amount_minor' => 4900,
            'billing_interval' => BillingInterval::Monthly,
            'started_at' => now(),
            'current_period_starts_at' => now(),
            'current_period_ends_at' => now()->addDays(30),
        ]);
        $subscription->entitlements()->create([
            'feature_key' => PlanFeature::AITextCredits,
            'is_enabled' => true,
            'limit_value' => $aiLimit,
        ]);

        return $subscription;
    }

    private function generateUrl(Workspace $workspace): string
    {
        return '/api/v1/workspaces/'.$workspace->public_id.'/ai/generate-text';
    }

    public function test_stub_generation_returns_template_draft_and_records_is_test(): void
    {
        config()->set('ai.stub', true);
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Announce our new summer menu',
            'tone' => 'playful',
            'length' => 'short',
        ]);

        $res->assertCreated();
        $res->assertJsonPath('data.provider', 'stub');
        $res->assertJsonPath('data.is_test', true);
        $res->assertJsonPath('data.model', null);
        $this->assertStringContainsString('Announce our new summer menu', $res->json('data.text'));
        $this->assertStringContainsString('[Stub draft', $res->json('data.text'));

        $generation = AiGeneration::findOrFail($res->json('data.generation_id'));
        $this->assertSame('stub', $generation->provider);
        $this->assertTrue((bool) $generation->is_test);
        $this->assertSame('completed', $generation->status);
        $this->assertSame('Announce our new summer menu', $generation->prompt);
    }

    public function test_openai_driver_returns_model_text_and_records_generation(): void
    {
        config()->set('ai.openai.api_key', 'sk-test-key');

        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Fresh summer flavours are here!']]],
                'usage' => ['total_tokens' => 42],
                'model' => 'gpt-4o-mini',
            ], 200),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Announce our new summer menu',
        ]);

        $res->assertCreated();
        $res->assertJsonPath('data.text', 'Fresh summer flavours are here!');
        $res->assertJsonPath('data.provider', 'openai');
        $res->assertJsonPath('data.is_test', false);
        $res->assertJsonPath('data.model', 'gpt-4o-mini');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.openai.com/v1/chat/completions')
                && ($request->data()['model'] ?? null) === 'gpt-4o-mini'
                && ($request->data()['messages'][1]['content'] ?? null) === 'Announce our new summer menu';
        });

        $generation = AiGeneration::findOrFail($res->json('data.generation_id'));
        $this->assertSame('openai', $generation->provider);
        $this->assertSame(42, $generation->tokens);
        $this->assertSame('completed', $generation->status);
    }

    public function test_missing_openai_key_returns_422_not_configured(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hello',
        ]);

        $res->assertStatus(422);
        $this->assertStringContainsString(
            'AI text generation is not configured',
            json_encode($res->json())
        );
        $this->assertSame(0, AiGeneration::query()->count());
    }

    public function test_openai_failure_records_failed_generation_and_answers_502(): void
    {
        config()->set('ai.openai.api_key', 'sk-test-key');
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => ['message' => 'boom']], 500),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hello',
        ]);

        $res->assertStatus(502);
        // Module 11 slice 2: OpenAI's own message is surfaced, not
        // swallowed into the old generic "provider rejected" line.
        $body = json_encode($res->json());
        $this->assertStringContainsString('boom', $body);
        $this->assertStringContainsString('temporary server error', $body);
        $this->assertStringNotContainsString('The AI provider rejected the request.', $body);
        $generation = AiGeneration::query()->firstOrFail();
        $this->assertSame('failed', $generation->status);
        $this->assertNull($generation->result_text);
    }

    public function test_ai_credit_entitlement_blocks_over_limit_and_without_subscription(): void
    {
        config()->set('ai.stub', true);

        // Limit of 1: first generation ok, second 422.
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, aiLimit: 1);
        $this->actingAs($owner)->postJson($this->generateUrl($workspace), ['prompt' => 'One'])
            ->assertCreated();
        $this->actingAs($owner)->postJson($this->generateUrl($workspace), ['prompt' => 'Two'])
            ->assertStatus(422);

        // No subscription at all → 422 with the subscription message
        // (in the errors payload — the top-level message is generic).
        [$owner2, $workspace2] = $this->createWorkspace();
        $res = $this->actingAs($owner2)->postJson($this->generateUrl($workspace2), ['prompt' => 'Hi']);
        $res->assertStatus(422);
        $this->assertStringContainsString('active subscription or trial', json_encode($res->json('errors')));
    }

    public function test_generate_validates_prompt_and_auth_rules(): void
    {
        config()->set('ai.stub', true);
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        // Auth rules first — actingAs() persists for the rest of the test.
        $this->postJson($this->generateUrl($workspace), ['prompt' => 'Hi'])->assertUnauthorized();
        [$otherOwner] = $this->createWorkspace();
        $this->actingAs($otherOwner)->postJson($this->generateUrl($workspace), ['prompt' => 'Hi'])
            ->assertForbidden();

        $this->actingAs($owner)->postJson($this->generateUrl($workspace), [])->assertStatus(422);
        $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => str_repeat('x', 2001),
        ])->assertStatus(422);
        $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hi', 'tone' => 'angry',
        ])->assertStatus(422);
    }
}
