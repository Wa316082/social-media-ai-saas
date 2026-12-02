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
use App\Models\BusinessProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Module 11 slice 1 (business profile): one brand-voice row per
 * workspace — GET/PUT, owner-only, validation — and the profile's
 * context prepended to the prompt the AI driver sees (the stored
 * ai_generations row keeps the user's original prompt).
 */
class BusinessProfileTest extends TestCase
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
            'name' => 'Business Workspace',
            'slug' => 'business-'.strtolower(Str::random(9)),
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
            'code' => 'business_'.strtolower(Str::random(6)),
            'name' => 'Business Plan',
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

    private function profileUrl(Workspace $workspace): string
    {
        return '/api/v1/workspaces/'.$workspace->public_id.'/business-profile';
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

    public function test_get_returns_null_fields_when_no_profile_exists(): void
    {
        [$owner, $workspace] = $this->createWorkspace();

        $res = $this->actingAs($owner)->getJson($this->profileUrl($workspace));

        $res->assertOk();
        $res->assertJsonPath('data.business_name', null);
        $res->assertJsonPath('data.description', null);
        $res->assertJsonPath('data.tone', null);
        $res->assertJsonPath('data.target_audience', null);
        $this->assertSame(0, BusinessProfile::query()->count());
    }

    public function test_put_creates_then_updates_one_row_per_workspace(): void
    {
        [$owner, $workspace] = $this->createWorkspace();

        $res = $this->actingAs($owner)->putJson($this->profileUrl($workspace), [
            'business_name' => 'Sunny Café',
            'description' => 'A neighbourhood café serving handmade pastries.',
            'tone' => 'warm and friendly',
            'target_audience' => 'Local families and remote workers',
        ]);

        $res->assertOk();
        $res->assertJsonPath('data.business_name', 'Sunny Café');
        $res->assertJsonPath('data.description', 'A neighbourhood café serving handmade pastries.');
        $res->assertJsonPath('data.tone', 'warm and friendly');
        $res->assertJsonPath('data.target_audience', 'Local families and remote workers');
        $this->assertSame(1, BusinessProfile::query()->count());

        $res = $this->actingAs($owner)->putJson($this->profileUrl($workspace), [
            'business_name' => 'Sunny Café & Bakery',
            'description' => 'A neighbourhood café serving handmade pastries.',
            'tone' => 'warm and friendly',
            'target_audience' => 'Local families and remote workers',
        ]);

        $res->assertOk();
        $res->assertJsonPath('data.business_name', 'Sunny Café & Bakery');
        // Still one row — the second PUT updated, not created.
        $this->assertSame(1, BusinessProfile::query()->count());
        $this->assertSame(1, BusinessProfile::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_put_clears_a_field_back_to_null(): void
    {
        [$owner, $workspace] = $this->createWorkspace();

        $this->actingAs($owner)->putJson($this->profileUrl($workspace), [
            'business_name' => 'Sunny Café',
            'tone' => 'playful',
        ])->assertOk();

        $res = $this->actingAs($owner)->putJson($this->profileUrl($workspace), [
            'business_name' => 'Sunny Café',
            'tone' => '',
        ]);

        $res->assertOk();
        $res->assertJsonPath('data.tone', null);
        $this->assertNull(BusinessProfile::query()->firstOrFail()->tone);
    }

    public function test_non_owner_gets_403_and_unknown_workspace_gets_404(): void
    {
        [$owner, $workspace] = $this->createWorkspace();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->getJson($this->profileUrl($workspace))->assertForbidden();
        $this->actingAs($stranger)->putJson($this->profileUrl($workspace), [
            'business_name' => 'Hijack',
        ])->assertForbidden();

        $this->actingAs($owner)->getJson('/api/v1/workspaces/'.Str::ulid().'/business-profile')->assertNotFound();
        $this->assertSame(0, BusinessProfile::query()->count());
    }

    public function test_put_rejects_overlong_fields_with_422(): void
    {
        [$owner, $workspace] = $this->createWorkspace();

        $res = $this->actingAs($owner)->putJson($this->profileUrl($workspace), [
            'business_name' => str_repeat('a', 256),
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors('business_name');
        $this->assertSame(0, BusinessProfile::query()->count());

        $this->actingAs($owner)->putJson($this->profileUrl($workspace), [
            'tone' => str_repeat('b', 101),
        ])->assertStatus(422);
        $this->assertSame(0, BusinessProfile::query()->count());
    }

    public function test_profile_context_is_prepended_to_the_driver_request(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        $this->fakeGeminiSuccess();

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $this->actingAs($owner)->putJson($this->profileUrl($workspace), [
            'business_name' => 'Sunny Café',
            'description' => 'A neighbourhood café serving handmade pastries.',
            'tone' => 'warm and friendly',
            'target_audience' => 'Local families',
        ])->assertOk();

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/ai/generate-text',
            ['prompt' => 'Announce our new summer menu', 'tone' => 'playful', 'length' => 'short'],
        );

        $res->assertCreated();
        $res->assertJsonPath('data.provider', 'gemini');

        Http::assertSent(function ($request) {
            $text = $request->data()['contents'][0]['parts'][0]['text'] ?? '';

            return str_contains($request->url(), 'generativelanguage.googleapis.com')
                && str_contains($text, 'Business context')
                && str_contains($text, 'Sunny Café')
                && str_contains($text, 'A neighbourhood café serving handmade pastries.')
                && str_contains($text, 'warm and friendly')
                && str_contains($text, 'Local families')
                && str_contains($text, 'Announce our new summer menu')
                // The context comes first — the user prompt follows it.
                && str_starts_with($text, 'You are a social media copywriter.')
                && str_contains($text, "Business context — Name: Sunny Café.");
        });

        // The stored row keeps the USER's prompt, not the enriched one.
        $generation = AiGeneration::query()->firstOrFail();
        $this->assertSame('Announce our new summer menu', $generation->prompt);
        $this->assertStringNotContainsString('Sunny Café', $generation->prompt);
    }

    public function test_generation_still_works_with_no_profile(): void
    {
        config()->set('ai.gemini.api_key', 'test-gemini-key');
        $this->fakeGeminiSuccess();

        [$owner, $workspace] = $this->createWorkspace();
        $this->createSubscription($workspace);

        $res = $this->actingAs($owner)->postJson(
            '/api/v1/workspaces/'.$workspace->public_id.'/ai/generate-text',
            ['prompt' => 'Announce our new summer menu', 'tone' => 'playful', 'length' => 'short'],
        );

        $res->assertCreated();
        $res->assertJsonPath('data.text', 'Fresh summer flavours are here!');

        Http::assertSent(function ($request) {
            $text = $request->data()['contents'][0]['parts'][0]['text'] ?? '';

            return str_contains($request->url(), 'generativelanguage.googleapis.com')
                && !str_contains($text, 'Business context')
                && str_contains($text, 'Announce our new summer menu');
        });

        $this->assertSame('Announce our new summer menu', AiGeneration::query()->firstOrFail()->prompt);
    }
}
