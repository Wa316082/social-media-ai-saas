<?php

return [
    // One-time SSLCOMMERZ payment, not automatic card charging.
    'open_days_before_expiry' => (int) env('SAAS_RENEW_OPEN_DAYS', 14),
    'reactivation_grace_days' => (int) env('SAAS_RENEW_GRACE_DAYS', 30),
    'checkout_expiry_minutes' => 30,
    'reminder_days' => [7, 1],
    // Future Next.js route; optional. Do not link customers to admin panel.
    'customer_billing_url' => env('SAAS_CUSTOMER_BILLING_URL', ''),
    'merchant_name' => env('SAAS_LEGAL_MERCHANT_NAME', env('APP_NAME', 'Socirova')),
];
