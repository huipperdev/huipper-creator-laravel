<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'agora' => [
        'app_id' => env('AGORA_APP_ID', 'agora_sandbox_app'),
        'app_certificate' => env('AGORA_APP_CERTIFICATE'),
    ],

    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
    ],

    'apns' => [
        'bundle_id' => env('APNS_BUNDLE_ID'),
    ],

    'media' => [
        'ffmpeg_bin' => env('FFMPEG_BIN', 'ffmpeg'),
        'ffprobe_bin' => env('FFPROBE_BIN', 'ffprobe'),
        'clamav_enabled' => env('CLAMAV_ENABLED', false),
        'clamav_bin' => env('CLAMAV_BIN', 'clamdscan'),
    ],

    'mobile_links' => [
        'android_sha256' => env('ANDROID_APP_LINK_SHA256'),
        'apple_team_id' => env('APPLE_TEAM_ID'),
    ],

];
