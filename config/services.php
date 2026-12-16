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

    'whatsapp' => [
        'app_id' => env('WHATSAPP_APP_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'config_id' => env('WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v27.0'),
        'verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'order_accepted_template' => env('WHATSAPP_ORDER_ACCEPTED_TEMPLATE', 'tableleaf_order_accepted'),
        'item_ready_template' => env('WHATSAPP_ITEM_READY_TEMPLATE', 'tableleaf_item_ready'),
        'bill_ready_template' => env('WHATSAPP_BILL_READY_TEMPLATE', 'tableleaf_bill_ready'),
        'payment_confirmed_template' => env('WHATSAPP_PAYMENT_CONFIRMED_TEMPLATE', 'tableleaf_payment_confirmed'),
        'template_locale' => env('WHATSAPP_TEMPLATE_LOCALE', 'en'),
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
    ],

];
