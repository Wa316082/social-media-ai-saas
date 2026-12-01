<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dev-only test payments
    |--------------------------------------------------------------------------
    |
    | When true, customers may complete a checkout with a fake payment that
    | runs through the SAME server-side fulfillment chain as a verified
    | SSLCOMMERZ payment (SslCommerzPaymentFinalizer). No gateway call is
    | made and no real money moves, so the whole product can be tested
    | end-to-end while it is still being built.
    |
    | This is DEV-ONLY. App\Support\TestPayments::enabled() additionally
    | requires APP_ENV to be `local` or `testing`, so a true flag in
    | production (or any other environment) is silently ignored and the
    | test endpoints answer 404 as if they did not exist.
    |
    */
    'test_mode' => filter_var(env('PAYMENTS_TEST_MODE', false), FILTER_VALIDATE_BOOLEAN),
];
