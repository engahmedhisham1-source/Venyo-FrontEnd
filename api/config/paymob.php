<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Paymob API Credentials
    |--------------------------------------------------------------------------
    | These credentials are obtained from your Paymob merchant dashboard.
    | NEVER commit real credentials to version control.
    */
    'api_key' => env('PAYMOB_API_KEY'),
    'secret_key' => env('PAYMOB_SECRET_KEY'),
    'public_key' => env('PAYMOB_PUBLIC_KEY'),
    'hmac_secret' => env('PAYMOB_HMAC_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Integration Settings
    |--------------------------------------------------------------------------
    | Integration ID: Controls which payment method (Card, Wallet, etc.)
    | IFrame ID: The specific payment form to display
    */
    'integration_id' => env('PAYMOB_INTEGRATION_ID'),
    'iframe_id' => env('PAYMOB_IFRAME_ID'),

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    | Options: 'sandbox' (for testing), 'production' (for live payments)
    */
    'environment' => env('PAYMOB_ENVIRONMENT', 'sandbox'),

    /*
    |--------------------------------------------------------------------------
    | API URLs
    |--------------------------------------------------------------------------
    | Base URL for Paymob API calls (same for sandbox and production)
    */
    'base_url' => 'https://accept.paymob.com/api',

    /*
    |--------------------------------------------------------------------------
    | Callback URLs
    |--------------------------------------------------------------------------
    | These URLs must be configured in your Paymob dashboard
    */
    'callback_url' => env('APP_URL') . '/api/v1/payment/callback',
    'return_url' => env('FRONTEND_URL') . '/restaurant/payment-result.html',

    /*
    |--------------------------------------------------------------------------
    | Transaction Settings
    |--------------------------------------------------------------------------
    */
    'currency' => 'EGP',
    'lock_order_when_paid' => true,

    /*
    |--------------------------------------------------------------------------
    | Payment Key Expiration
    |--------------------------------------------------------------------------
    | Time in seconds before a payment key expires (default: 1 hour)
    */
    'payment_key_expiration' => 3600,
];
