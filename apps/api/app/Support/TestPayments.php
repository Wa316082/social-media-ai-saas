<?php

namespace App\Support;

/**
 * Single place that decides whether dev-only test payments are on.
 *
 * Test mode is ON only when the PAYMENTS_TEST_MODE flag is true AND the
 * app runs in `local` or `testing`. A true flag in production (or any
 * other environment) is silently OFF — test payments can never run in
 * production, even by misconfiguration. No client-side code ever decides
 * this; the API tells the web app via the checkout response.
 */
final class TestPayments
{
    public static function enabled(): bool
    {
        return (bool) config('payments.test_mode')
            && app()->environment('local', 'testing');
    }
}
