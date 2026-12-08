<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | "sandbox" uses apitest.cybersource.com, "production" uses
    | api.cybersource.com. You may also set CYBERSOURCE_HOST to any other
    | host (for example a regional endpoint) and it will take precedence.
    |
    */

    'environment' => env('CYBERSOURCE_ENV', 'sandbox'),

    'host' => env('CYBERSOURCE_HOST'),

    'merchant_id' => env('CYBERSOURCE_MERCHANT_ID'),

    /*
    |--------------------------------------------------------------------------
    | REST API authentication
    |--------------------------------------------------------------------------
    |
    | "http_signature" uses a REST shared-secret key (key id + secret).
    | "jwt" uses a .p12 certificate generated in the Business Center.
    |
    */

    'auth' => [
        'type' => env('CYBERSOURCE_AUTH_TYPE', 'http_signature'),

        'http_signature' => [
            'key_id' => env('CYBERSOURCE_KEY_ID'),
            'secret_key' => env('CYBERSOURCE_SECRET_KEY'),
        ],

        'jwt' => [
            // Directory that contains the .p12 file, and the file name without extension.
            'keys_directory' => env('CYBERSOURCE_KEYS_DIRECTORY', storage_path('cybersource')),
            'key_file_name' => env('CYBERSOURCE_KEY_FILE_NAME'),
            'key_alias' => env('CYBERSOURCE_KEY_ALIAS'),
            'key_password' => env('CYBERSOURCE_KEY_PASSWORD'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | SDK logging
    |--------------------------------------------------------------------------
    |
    | The CyberSource SDK writes its own log files. Masking hides card data
    | and other sensitive fields; leave it on.
    |
    */

    'logging' => [
        'enabled' => (bool) env('CYBERSOURCE_LOG', false),
        'directory' => storage_path('logs'),
        'level' => env('CYBERSOURCE_LOG_LEVEL', 'info'),
        'masking' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Secure Acceptance (Hosted Checkout)
    |--------------------------------------------------------------------------
    |
    | Profile credentials from Business Center > Payment Configuration >
    | Secure Acceptance Settings. These are separate from the REST keys.
    |
    */

    'secure_acceptance' => [
        'profile_id' => env('CYBERSOURCE_SA_PROFILE_ID'),
        'access_key' => env('CYBERSOURCE_SA_ACCESS_KEY'),
        'secret_key' => env('CYBERSOURCE_SA_SECRET_KEY'),
        'locale' => env('CYBERSOURCE_SA_LOCALE', 'en'),

        // Leave null to derive from "environment".
        'endpoint' => env('CYBERSOURCE_SA_ENDPOINT'),

        // Optional replay guard: reject signed replies whose signed_date_time is older
        // than this many seconds (e.g. 3600). Off (null) by default. Test it against your
        // profile first so slow checkouts aren't rejected. Making your receipt handler
        // process each order only once is the main protection either way.
        'max_reply_age' => env('CYBERSOURCE_SA_MAX_REPLY_AGE'),
    ],

];
