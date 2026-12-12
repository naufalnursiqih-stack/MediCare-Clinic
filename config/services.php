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

    /*
    | Backend API MEIDAC (Fase 1). Semua data pasien, perusahaan, paket MCU,
    | dan pemeriksaan diambil dari API ini lewat App\Services\Meidac\MeidacApi.
    */
    // Rahasia untuk endpoint Vercel Cron (Authorization: Bearer <CRON_SECRET>).
    'cron_secret' => env('CRON_SECRET', ''),

    /*
    | WhatsApp otomatis ke pasien lewat gateway Fonnte (https://fonnte.com).
    | Token kosong = pesan hanya dicatat di riwayat, tidak dikirim.
    */
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN', ''),
        'url' => env('WHATSAPP_API_URL', 'https://api.fonnte.com/send'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 5),
        'clinic_name' => env('CLINIC_NAME', 'Klinik Klinika Medika Utama'),
    ],

    'meidac' => [
        'url' => env('MEIDAC_API_URL', 'https://meidac.ftr-lab.web.id'),
        'timeout' => (int) env('MEIDAC_API_TIMEOUT', 20),

        // Mode uji coba: link verifikasi email ditampilkan di layar setelah pendaftaran (backend belum mengirim email).
        // Set ke false saat go-live, setelah backend bisa mengirim email verifikasi.
        'show_verification_link' => (bool) env('MEIDAC_SHOW_VERIFICATION_LINK', true),
    ],

];
