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

    // Pembayaran online (PRD-006 §6): kunci HANYA di .env, tidak pernah di kode atau database.
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    ],

    // Notifikasi WhatsApp lewat Kapso (PRD-010 DM-16). Kosong = WhatsApp nonaktif (pesan dicatat NONAKTIF).
    'kapso' => [
        'api_key' => env('KAPSO_API_KEY'),
        'phone_number_id' => env('KAPSO_PHONE_NUMBER_ID'),
        // WhatsApp Business Account ID: hanya untuk whatsapp:templates (cek/ajukan template).
        'business_account_id' => env('KAPSO_BUSINESS_ACCOUNT_ID'),
        // Perkiraan biaya per pesan terkirim (Rupiah) di halaman Pemantauan WhatsApp (DM-16b).
        'price_per_message' => (float) env('WHATSAPP_PRICE_PER_MESSAGE', 357),
        'webhook_secret' => env('KAPSO_WEBHOOK_SECRET'),
        'base_url' => env('KAPSO_BASE_URL', 'https://api.kapso.ai/meta/whatsapp/v24.0'),
        'language' => env('KAPSO_TEMPLATE_LANGUAGE', 'id'),
    ],

    // Push notifikasi (PRD-016 NT-1). Kosong = push nonaktif, kotak notifikasi tetap jalan.
    'webpush' => [
        'public_key' => env('WEBPUSH_PUBLIC_KEY'),
        'private_key' => env('WEBPUSH_PRIVATE_KEY'),
        // Kontak pengelola untuk layanan push: alamat https situs atau mailto:.
        'subject' => env('WEBPUSH_SUBJECT', env('APP_URL')),
    ],

    // WA Web lewat WAHA self-host (PRD-010 DM-17): jalur utama, Kapso cadangan. Kosong = semua pesan lewat Kapso.
    'waha' => [
        'base_url' => env('WAHA_BASE_URL'),
        'api_key' => env('WAHA_API_KEY'),
        'session' => env('WAHA_SESSION', 'default'),
        // Kunci HMAC webhook (sama dengan hmac.key di pengaturan webhook sesi WAHA).
        'webhook_secret' => env('WAHA_WEBHOOK_SECRET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
