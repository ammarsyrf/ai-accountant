<?php

return [
    'base_currency' => env('APP_CURRENCY', 'IDR'),
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Asia/Jakarta'),
    'private_documents_disk' => 'documents',
    'ai_enabled' => filter_var(env('AI_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'allow_registration' => filter_var(env('ACCOUNTANT_ALLOW_REGISTRATION', false), FILTER_VALIDATE_BOOLEAN),
];
