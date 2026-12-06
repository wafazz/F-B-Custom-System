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

    'payment' => [
        'driver' => env('PAYMENT_DRIVER', 'stub'),
    ],

    'billplz' => [
        'api_key' => env('BILLPLZ_API_KEY'),
        'collection_id' => env('BILLPLZ_COLLECTION_ID'),
        'x_signature' => env('BILLPLZ_X_SIGNATURE'),
        'sandbox' => env('BILLPLZ_SANDBOX', true),
    ],

    'webpush' => [
        'subject' => env('VAPID_SUBJECT', 'mailto:admin@example.com'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    // Expo push for the customer mobile app (sends to stored DeviceTokens via
    // https://exp.host). Toggle off to disable mobile fan-out entirely.
    'expo' => [
        'push_enabled' => (bool) env('EXPO_PUSH_ENABLED', true),
    ],

    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials_path' => env('FCM_CREDENTIALS_PATH', storage_path('app/fcm/service-account.json')),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'sender_email' => env('BREVO_SENDER_EMAIL', env('MAIL_FROM_ADDRESS')),
        'sender_name' => env('BREVO_SENDER_NAME', env('MAIL_FROM_NAME')),
    ],

    'onsend' => [
        'enabled' => (bool) env('ONSEND_ENABLED', false),
        'api_token' => env('ONSEND_API_TOKEN'),
        'send_delay_seconds' => (int) env('ONSEND_SEND_DELAY_SECONDS', 5),
        // [{phone, name}] — managed in admin: WhatsApp (OnSend) → Order alert recipients.
        'alert_recipients' => [],
        // [threshold minutes => template text]; missing keys use the default message.
        'alert_templates' => [],
        // Customer follow-up ~1 hour after a paid order. Off by default; enabled in HQ settings.
        'followup_enabled' => (bool) env('ONSEND_FOLLOWUP_ENABLED', false),
        // Empty string uses CustomerFollowUpService::DEFAULT_TEMPLATE.
        'followup_template' => '',
        // Sent to walk-in guests who did NOT tick marketing consent. Transactional only.
        // Empty string uses CustomerFollowUpService::NEUTRAL_TEMPLATE.
        'followup_neutral_template' => '',
    ],

    'referral' => [
        'referrer_bonus_points' => (int) env('REFERRAL_REFERRER_BONUS', 100),
        'referee_bonus_points' => (int) env('REFERRAL_REFEREE_BONUS', 100),
    ],

    // Abandoned-cart reminder: how long a logged-in customer's cart must sit
    // untouched (no checkout) before we nudge them, plus the push copy.
    'abandoned_cart' => [
        'delay_minutes' => (int) env('ABANDONED_CART_DELAY_MINUTES', 15),
        'title' => env('ABANDONED_CART_TITLE', 'Your coffee is waiting ☕'),
        'body' => env('ABANDONED_CART_BODY', 'You left items in your cart — complete your order & enjoy fresh bakes 🥐'),
    ],

];
