<?php

return [
    // Test only until live merchant onboarding, reconciliation and access
    // provisioning have been reviewed.
    'sandbox' => env('SSLCOMMERZ_SANDBOX', true),
    'store_id' => env('SSLCOMMERZ_STORE_ID'),
    'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
    'callback_base_url' => env('SSLCOMMERZ_CALLBACK_BASE_URL', env('APP_URL')),
    'min_amount_minor' => 1000,     // BDT 10.00 per gateway documentation.
    'max_amount_minor' => 50000000, // BDT 500,000.00.
];
