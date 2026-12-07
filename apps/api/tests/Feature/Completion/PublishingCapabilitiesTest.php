<?php

namespace Tests\Feature\Completion;

use App\Domain\Social\PublishingCapabilities;
use App\Domain\Social\Providers\InstagramProvider;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PublishingCapabilitiesTest extends TestCase
{
    public function test_other_networks_cannot_be_scheduled_as_supported(): void
    {
        $account = new SocialAccount(['provider' => 'linkedin']);

        $this->expectException(ValidationException::class);

        PublishingCapabilities::assertCanPublish($account, 0, 0);
    }

    public function test_instagram_rejects_text_only_content(): void
    {
        $account = new SocialAccount(['provider' => 'instagram']);

        $this->expectException(ValidationException::class);

        PublishingCapabilities::assertCanPublish($account, 0, 0);
    }

    public function test_instagram_single_image_flow_uses_media_publish(): void
    {
        Http::fake([
            '*/media_publish' => Http::response(['id' => 'IG_POST_123'], 200),
            '*/media' => Http::response(['id' => 'IG_CONTAINER_456'], 200),
            '*/IG_POST_123*' => Http::response(['permalink' => 'https://www.instagram.com/p/example/'], 200),
        ]);

        $account = new SocialAccount([
            'provider' => 'instagram',
            'provider_account_id' => 'IG_ACCOUNT_1',
            'access_token' => 'test-token-only',
        ]);
        $post = new Post([
            'text' => 'A product update',
            'media' => [[
                'kind' => 'image',
                'url' => 'https://cdn.example.test/photo.jpg',
                'path' => 'social-media/test/photo.jpg',
            ]],
        ]);

        $driver = new InstagramProvider([
            'graph_base_url' => 'https://graph.facebook.com/v24.0',
        ], 'instagram');

        $result = $driver->publish($account, $post);
        $this->assertSame('IG_POST_123', $result->providerPostId);

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/IG_ACCOUNT_1/media')
        );
        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/IG_ACCOUNT_1/media_publish')
        );
        Http::assertNotSent(fn ($request) =>
            str_ends_with($request->url(), '/IG_ACCOUNT_1/feed')
        );
    }
}
