<?php

return [

    // Optional: lets the Messenger button work on desktop and enables Facebook insights for shared links.
    'facebook' => [
        'app_id' => env('FACEBOOK_APP_ID'),
    ],


    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key'    => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel'              => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateways (bKash & Nagad)
    |--------------------------------------------------------------------------
    */

    'bkash' => [
        'sandbox'     => env('BKASH_SANDBOX', true),
        'base_url'    => env('BKASH_SANDBOX', true)
            ? env('BKASH_SANDBOX_BASE_URL', 'https://tokenized.sandbox.bKash.com/v1.2.0-beta')
            : env('BKASH_LIVE_BASE_URL', 'https://tokenized.pay.bKash.com/v1.2.0-beta'),
        'app_key'     => env('BKASH_APP_KEY'),
        'app_secret'  => env('BKASH_APP_SECRET'),
        'username'    => env('BKASH_USERNAME'),
        'password'    => env('BKASH_PASSWORD'),
        'callback_url'=> env('BKASH_CALLBACK_URL'),
    ],

    'nagad' => [
        'sandbox'         => env('NAGAD_SANDBOX', true),
        'base_url'        => env('NAGAD_SANDBOX', true)
            ? env('NAGAD_SANDBOX_BASE_URL', 'https://sandbox.mynagad.com:20002/api/dfs')
            : env('NAGAD_LIVE_BASE_URL', 'https://api.mynagad.com/api/dfs'),
        'merchant_id'     => env('NAGAD_MERCHANT_ID'),
        'merchant_number' => env('NAGAD_MERCHANT_NUMBER'),
        'public_key'      => env('NAGAD_PUBLIC_KEY'),
        'private_key'     => env('NAGAD_PRIVATE_KEY'),
        'callback_url'    => env('NAGAD_CALLBACK_URL'),
    ],

    'sslcommerz' => [
        'sandbox'        => env('SSLCOMMERZ_SANDBOX', true),
        'store_id'       => env('SSLCOMMERZ_STORE_ID', ''),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google reCAPTCHA v2 Configuration
    |--------------------------------------------------------------------------
    */
    'recaptcha' => [
        'enabled'    => env('RECAPTCHA_ENABLED', true),
        'site_key'   => env('RECAPTCHA_SITE_KEY', '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY', '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe'),
        'threshold'  => (int) env('LOGIN_FAILED_ATTEMPTS_FOR_CAPTCHA', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google AdSense Configuration
    |--------------------------------------------------------------------------
    | auto_ads: Set to false to disable intrusive full-screen Offerwalls / 
    | Rewarded popups ('আরও কন্টেন্ট আনলক করুন') while keeping manual ad units.
    */
    'google_adsense' => [
        'enabled'   => env('GOOGLE_ADSENSE_ENABLED', true),
        'client_id' => env('GOOGLE_ADSENSE_CLIENT_ID', 'ca-pub-4534355865737776'),
        'auto_ads'  => env('GOOGLE_ADSENSE_AUTO_ADS', false),
        'slots'     => [
            'sidebar'        => env('GOOGLE_ADSENSE_SLOT_SIDEBAR', '1234567890'),
            'video_shorts'   => env('GOOGLE_ADSENSE_SLOT_VIDEO_SHORTS', '1234567890'),
            'in_article'     => env('GOOGLE_ADSENSE_SLOT_IN_ARTICLE', '1234567890'),
            'sticky_anchor'  => env('GOOGLE_ADSENSE_SLOT_STICKY_ANCHOR', '1234567890'),
            'multiplex'      => env('GOOGLE_ADSENSE_SLOT_MULTIPLEX', '1234567890'),
            'compact_banner' => env('GOOGLE_ADSENSE_SLOT_COMPACT_BANNER', '1234567890'),
        ],
    ],

    'admin_auth' => [
        'username' => env('ADMIN_USERNAME', 'admin'),
        'email'    => env('ADMIN_EMAIL', 'adideabd@gmail.com'),
        'phone'    => env('ADMIN_PHONE', '01726976982'),
    ],

    'page_cache' => [
        'enabled' => env('PAGE_CACHE', true),
    ],

    'sms' => [
        'provider'  => env('SMS_GATEWAY_PROVIDER', 'bulksmsbd'),
        'url'       => env('SMS_GATEWAY_URL'),
        'api_key'   => env('SMS_GATEWAY_API_KEY', env('BULKSMSBD_API_KEY')),
        'sender_id' => env('SMS_GATEWAY_SENDER_ID', env('BULKSMSBD_SENDER_ID', '')),
        'client_id' => env('ALAAP_SMS_CLIENT_ID', ''),
    ],

];