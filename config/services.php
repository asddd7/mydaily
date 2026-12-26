<?php

return [
    'bot_api' => [
        'token' => env('BOT_API_TOKEN'),
    ],
    'whatsapp' => [
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'graph_api_version' => env('WHATSAPP_GRAPH_API_VERSION'),
    ],
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],
    'cloudflare_push' => [
        'url' => env('CLOUDFLARE_PUSH_WORKER_URL'),
        'secret' => env('CLOUDFLARE_PUSH_SYNC_SECRET'),
    ],
];
