<?php

return [
    'demo' => env('DEMO_MODE', false),
    'retention_days' => (int) env('DATA_RETENTION_DAYS', 90),
    'public_sources' => [
        'instagram_approved' => (bool) env('INSTAGRAM_PUBLIC_CONTENT_APPROVED', false),
        'threads_approved' => (bool) env('THREADS_KEYWORD_SEARCH_APPROVED', false),
    ],
    'meta' => ['client_id' => env('META_CLIENT_ID'), 'client_secret' => env('META_CLIENT_SECRET'), 'redirect_uri' => env('META_REDIRECT_URI'),
        'login_mode' => env('META_LOGIN_MODE', 'instagram'), 'config_id' => env('META_CONFIG_ID'), 'instagram_account_id' => env('META_INSTAGRAM_ACCOUNT_ID')],
    'threads' => ['client_id' => env('THREADS_CLIENT_ID'), 'client_secret' => env('THREADS_CLIENT_SECRET'), 'redirect_uri' => env('THREADS_REDIRECT_URI')],
    'ai_url' => env('AI_ENGINE_URL', 'http://127.0.0.1:8001'),
];
