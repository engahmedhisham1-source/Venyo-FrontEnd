<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Paymob Payouts (Disbursement) Configuration
    |--------------------------------------------------------------------------
    | Used to disburse the restaurant's share of the online deposit (deposit
    | minus Venyo commission on the order total) after an order is paid.
    | NEVER commit real credentials — they live in .env only.
    */

    // Master switch. When false, no disbursement API calls are made (records are
    // still created as 'skipped' so nothing is lost).
    'enabled' => env('PAYOUT_ENABLED', false),

    // Which environment to hit: 'staging' or 'production'.
    'environment' => env('PAYOUT_ENV', 'staging'),

    'base_urls' => [
        'staging' => 'https://stagingpayouts.paymobsolutions.com/api/secure',
        'production' => 'https://payouts.paymobsolutions.com/api/secure',
    ],

    'staging' => [
        'client_id' => env('PAYOUT_STAGING_CLIENT_ID'),
        'client_secret' => env('PAYOUT_STAGING_CLIENT_SECRET'),
        'username' => env('PAYOUT_STAGING_USERNAME'),
        'password' => env('PAYOUT_STAGING_PASSWORD'),
    ],

    'production' => [
        'client_id' => env('PAYOUT_PROD_CLIENT_ID'),
        'client_secret' => env('PAYOUT_PROD_CLIENT_SECRET'),
        'username' => env('PAYOUT_PROD_USERNAME'),
        'password' => env('PAYOUT_PROD_PASSWORD'),
    ],

    // Legacy ratio — actual payout amount comes from Order::restaurant_share
    // (online deposit minus commission on the full order total).
    'restaurant_share_ratio' => 0.60,

    // Whether the customer bears Paymob's disbursement fees (false => Venyo bears them).
    'customer_bears_fees' => env('PAYOUT_CUSTOMER_BEARS_FEES', false),

    // HTTP timeout (seconds) for payout API calls.
    'timeout' => 30,
];
