<?php

namespace App\Support;

/**
 * Single place that decides whether the dev-only test social provider is on.
 *
 * Mirrors App\Support\TestPayments exactly: ON only when the
 * SOCIAL_TEST_PROVIDER flag is true AND the app runs in `local` or
 * `testing`. A true flag in production (or any other environment) is
 * silently OFF — the "test" provider never appears in the list and its
 * connect endpoint answers 404 there. The test provider performs no
 * external HTTP calls and its accounts are plainly fake (is_test=true,
 * 'test-access-token').
 */
final class TestSocialProvider
{
    public static function enabled(): bool
    {
        return (bool) config('social.test_provider')
            && app()->environment('local', 'testing');
    }
}
