<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'ultramsg' => [
        'token' => env('ULTRAMSG_TOKEN'),
        'instance_id' => env('ULTRAMSG_INSTANCE_ID'),
    ],

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
    ],

    'apns' => [
        'key_id' => env('APNS_KEY_ID'),
        'team_id' => env('APNS_TEAM_ID'),
        'bundle_id' => env('APNS_BUNDLE_ID'),
        'private_key_path' => env('APNS_PRIVATE_KEY_PATH'),
        'private_key_base64' => env('APNS_PRIVATE_KEY_BASE64'),
        'production' => filter_var(env('APNS_PRODUCTION', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'wa_web' => [
        'url' => env('WA_WEB_SERVICE_URL', 'http://127.0.0.1:3001'),
        'secret' => env('WA_WEB_SERVICE_SECRET', ''),
    ],

];
