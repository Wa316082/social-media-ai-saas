<?php

namespace App\Domain\Social;

use App\Models\SocialAccount;
use Illuminate\Validation\ValidationException;

/**
 * Publishing capabilities actually supported by this build.
 * Connection/OAuth availability alone is NOT evidence of publishing support.
 */
final class PublishingCapabilities
{
    public static function assertCanPublish(
        SocialAccount $account,
        int $imageCount,
        int $videoCount
    ): void {
        if ($account->provider === 'facebook') {
            return;
        }

        if ($account->provider === 'test' && $account->is_test && app()->environment(['local', 'testing'])) {
            return;
        }

        if ($account->provider === 'instagram' && $imageCount === 1 && $videoCount === 0) {
            return;
        }

        throw ValidationException::withMessages([
            'social_account_ids' => [
                "Publishing this media format to {$account->provider} is not available. "
                .'Use a supported account or format.',
            ],
        ]);
    }

    /** Network/format metadata suitable for future customer UI. */
    public static function matrix(): array
    {
        return [
            'facebook' => ['text' => true, 'image' => true, 'multi_image' => true, 'video' => true],
            'instagram' => ['text' => false, 'image' => true, 'multi_image' => false, 'video' => false],
            'linkedin' => ['text' => false, 'image' => false, 'multi_image' => false, 'video' => false],
            'x' => ['text' => false, 'image' => false, 'multi_image' => false, 'video' => false],
            'pinterest' => ['text' => false, 'image' => false, 'multi_image' => false, 'video' => false],
            'tiktok' => ['text' => false, 'image' => false, 'multi_image' => false, 'video' => false],
            'youtube' => ['text' => false, 'image' => false, 'multi_image' => false, 'video' => false],
        ];
    }
}
