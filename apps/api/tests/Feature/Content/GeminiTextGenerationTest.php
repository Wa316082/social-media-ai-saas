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
 * Module 10.1 (docs 6.1): Gemini text driver — request shape, token
 * recording, 429/401/malformed handling, and resolution precedence
 * (stub > Gemini > OpenAI). All Gemini HTTP is faked — no real model
 * call is ever made, and no real key exists in this repo.
 */
class GeminiTextGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('ai.stub', false);
        config()->set('ai.gemini.api_key', null);
        config()->set('ai.gemini.model', 'gemini-3.8-flash');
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
            'name' => 'Gemini Workspace',
            'slug' => 'gemini-'.strtolower(Str::random(9)),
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
            'code' => 'gemini_'.strtolower(Str::random(6)),
            'name' => 'Gemini Plan',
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

    private function fakeGeminiSuccess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Fresh summer flavours are here!']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 32, 'totalTokenCount' => 42],
                'modelVersion' => 'gemini-3.8-flash',
            ], 200),
        ]);
    }

    public function test_gemini_driver_sends_exact_request_and_records_tokens(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        $this->fakeGeminiSuccess();

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Announce our new summer menu',
            'tone' => 'playful',
            'length' => 'short',
        ]);

        $res->assertCreated();
        $res->assertJsonPath('data.text', 'Fresh summer flavours are here!');
        $res->assertJsonPath('data.provider', 'gemini');
        $res->assertJsonPath('data.is_test', false);
        $res->assertJsonPath('data.model', 'gemini-3.8-flash');
        // The key must never leak into a response body.
        $this->assertStringNotContainsString('test-gemini-key', json_encode($res->json()));

        Http::assertSent(function ($request) {
            $body = $request->data();

            return str_contains($request->url(), 'generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent')
                && !str_contains($request->url(), 'test-gemini-key')
                && in_array('test-gemini-key', (array) $request->header('x-goog-api-key'), true)
                && str_contains($body['contents'][0]['parts'][0]['text'] ?? '', 'Announce our new summer menu')
                && str_contains($body['contents'][0]['parts'][0]['text'] ?? '', 'social media copywriter')
                && str_contains($body['contents'][0]['parts'][0]['text'] ?? '', 'playful')
                && ($body['generationConfig']['maxOutputTokens'] ?? null) === 200;
        });

        $generation = AiGeneration::findOrFail($res->json('data.generation_id'));
        $this->assertSame('gemini', $generation->provider);
        $this->assertSame('gemini-3.8-flash', $generation->model);
        $this->assertSame(42, $generation->tokens);
        $this->assertSame('completed', $generation->status);
        $this->assertFalse((bool) $generation->is_test);
    }

    public function test_missing_both_keys_returns_422_not_configured(): void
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

    public function test_gemini_rate_limit_answers_429_and_records_failed(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['code' => 429, 'message' => 'Quota exceeded.', 'status' => 'RESOURCE_EXHAUSTED'],
            ], 429),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hello',
        ]);

        $res->assertStatus(429);
        $this->assertStringContainsString('free-tier limit', json_encode($res->json()));

        $generation = AiGeneration::query()->firstOrFail();
        $this->assertSame('gemini', $generation->provider);
        $this->assertSame('failed', $generation->status);
        $this->assertNull($generation->result_text);
    }

    public function test_gemini_unauthorized_answers_502_with_config_hint(): void
    {
        config()->set('ai.gemini.api_key', 'bad-key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['code' => 401, 'message' => 'API key not valid.', 'status' => 'UNAUTHENTICATED'],
            ], 401),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hello',
        ]);

        $res->assertStatus(502);
        $this->assertStringContainsString('GEMINI_API_KEY', json_encode($res->json()));
        // Google's own wording is passed through, not swallowed.
        $this->assertStringContainsString('API key not valid.', json_encode($res->json()));
        // The bad key must never leak into the response.
        $this->assertStringNotContainsString('bad-key', json_encode($res->json()));

        $generation = AiGeneration::query()->firstOrFail();
        $this->assertSame('gemini', $generation->provider);
        $this->assertSame('failed', $generation->status);
    }

    public function test_gemini_malformed_response_answers_502(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([], 200),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hello',
        ]);

        $res->assertStatus(502);
        $generation = AiGeneration::query()->firstOrFail();
        $this->assertSame('gemini', $generation->provider);
        $this->assertSame('failed', $generation->status);
    }

    public function test_stub_wins_when_enabled_even_with_gemini_key(): void
    {
        config()->set('ai.stub', true);
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        $this->fakeGeminiSuccess();

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Announce our new summer menu',
        ]);

        $res->assertCreated();
        $res->assertJsonPath('data.provider', 'stub');
        $res->assertJsonPath('data.is_test', true);

        Http::assertNotSent(function ($request) {
            return str_contains($request->url(), 'generativelanguage.googleapis.com');
        });
    }

    public function test_openai_still_works_when_only_its_key_is_set(): void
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
        $res->assertJsonPath('data.provider', 'openai');
        $res->assertJsonPath('data.is_test', false);
    }

    public function test_gemini_wins_when_both_keys_are_set(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        config()->set('ai.openai.api_key', 'sk-test-key');
        $this->fakeGeminiSuccess();
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'OpenAI text']]],
                'usage' => ['total_tokens' => 1],
            ], 200),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Announce our new summer menu',
        ]);

        $res->assertCreated();
        $res->assertJsonPath('data.provider', 'gemini');

        Http::assertNotSent(function ($request) {
            return str_contains($request->url(), 'api.openai.com');
        });
    }

    public function test_gemini_model_not_found_names_the_model_and_googles_message(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['code' => 404, 'message' => 'models/gemini-3.8-flash is not found for API version v1beta.', 'status' => 'NOT_FOUND'],
            ], 404),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hello',
        ]);

        $res->assertStatus(502);
        $body = json_encode($res->json());
        $this->assertStringContainsString('not found', $body);
        $this->assertStringContainsString('gemini-3.8-flash', $body);
        $this->assertStringContainsString('not found for API version', $body);
        $this->assertStringNotContainsString('test-gemini-key', $body);

        $generation = AiGeneration::query()->firstOrFail();
        $this->assertSame('gemini', $generation->provider);
        $this->assertSame('failed', $generation->status);
    }

    public function test_gemini_server_error_is_reported_as_temporary(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['code' => 503, 'message' => 'The service is currently unavailable.', 'status' => 'UNAVAILABLE'],
            ], 503),
        ]);

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson($this->generateUrl($workspace), [
            'prompt' => 'Hello',
        ]);

        $res->assertStatus(502);
        $body = json_encode($res->json());
        $this->assertStringContainsString('temporary server error', $body);
        $this->assertStringContainsString('503', $body);
        $this->assertStringContainsString('currently unavailable', $body);

        $generation = AiGeneration::query()->firstOrFail();
        $this->assertSame('failed', $generation->status);
    }

    public function test_gemini_generation_counts_toward_monthly_credit(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        $this->fakeGeminiSuccess();

        // Limit of 1: first Gemini generation ok, second 422.
        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace, aiLimit: 1);
        $this->actingAs($owner)->postJson($this->generateUrl($workspace), ['prompt' => 'One'])
            ->assertCreated();
        $this->actingAs($owner)->postJson($this->generateUrl($workspace), ['prompt' => 'Two'])
            ->assertStatus(422);
    }
}
