<?php

declare(strict_types=1);

return [
    'enabled' => filter_var(env('AI_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'provider' => env('AI_PROVIDER', 'gemini'),
    'prompt_version' => 'v1',
    'schema_version' => '1.0',
    'redact_sensitive_inputs' => true,

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', 30),
        'max_retries' => (int) env('AI_MAX_RETRIES', 2),
    ],

    'budget' => [
        'daily_request_limit' => (int) env('AI_DAILY_REQUEST_LIMIT', 100),
        'daily_token_limit' => (int) env('AI_DAILY_TOKEN_LIMIT', 250000),
    ],

    'supported_currencies' => [
        'IDR',
        'USD',
        'SGD',
        'EUR',
        'GBP',
        'JPY',
        'MYR',
        'AUD',
    ],
];
