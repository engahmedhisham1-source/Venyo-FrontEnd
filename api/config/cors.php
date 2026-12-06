<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'broadcasting/auth'],

    'allowed_methods' => ['*'],

    // SAFETY (Release 1): only Venyo's own website may call the engine from a browser.
    // Before this, '*' let ANY website do so. To add another site (for example a test
    // subdomain) set CORS_ALLOWED_ORIGINS in .env, comma separated, no trailing slash.
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('CORS_ALLOWED_ORIGINS', 'https://venyo.site,https://www.venyo.site'))
    ))),

    // Local test copies (localhost / 127.0.0.1 on any port) are allowed ONLY when
    // the engine is not running in production.
    'allowed_origins_patterns' => env('APP_ENV', 'production') === 'production'
        ? []
        : ['#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#'],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
