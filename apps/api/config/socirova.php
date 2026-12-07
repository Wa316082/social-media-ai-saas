<?php

return [
    'customer_token_days' => max(1, min(30, (int) env('CUSTOMER_TOKEN_DAYS', 7))),
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),
    'support_email' => env('SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS')),
];
