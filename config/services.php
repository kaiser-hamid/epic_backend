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

    /*
    | EPRS, the payment gateway relay. Its API is `{base_url}/api/v1/...` and the patient link `{base_url}/i/{uuid}`.
    | Every request is signed with the shared secret (EPRS's `LIS_SHARED_SECRET`).
    */
    'eprs' => [
        'base_url' => env('EPRS_BASE_URL', 'http://127.0.0.1:8010'),
        'shared_secret' => env('EPRS_SHARED_SECRET', ''),
        'timeout' => (int) env('EPRS_TIMEOUT', 10),
    ],

    /*
    | SMS. `driver` picks the provider behind `SmsSender`: `log` (written to the app log, nothing sent) or
    | `sms_net_bd`. A new provider is a class implementing `SmsSender`, a block here, and one entry in
    | `SharedServiceProvider::SMS_DRIVERS`. `sender_id` is optional: empty uses the account's default sender.
    */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),

        'sms_net_bd' => [
            'base_url' => env('SMS_URL') ?: 'https://api.sms.net.bd',
            'api_key' => (string) env('SMS_API_KEY', ''),
            'sender_id' => env('SMS_SENDER_ID') ?: null,
            'timeout' => (int) (env('SMS_TIMEOUT') ?: 10),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],

        // Error alerts (the `slack_alerts` log channel): the app's bot, scope `chat:write`, invited to the channel.
        'alerts' => [
            'enabled' => (bool) env('SLACK_ALERTS_ENABLED', false),
            'bot_token' => (string) env('SLACK_BOT_USER_OAUTH_TOKEN', ''),
            'channel' => (string) env('SLACK_ALERT_CHANNEL', ''),
            'dedupe_minutes' => (int) (env('SLACK_ALERT_DEDUPE_MINUTES') ?: 10),
            'timeout' => (int) (env('SLACK_ALERT_TIMEOUT') ?: 5),
        ],
    ],

];
