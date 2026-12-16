<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    // Browser clients (AlMadar Bank UI / auth SPA). Add deployed origins
    // through FRONTEND_URL (comma-separated) instead of editing this file.
    'allowed_origins' => array_values(array_filter(array_merge(
        ['http://localhost:5173', 'http://127.0.0.1:5173', 'http://localhost:8080', 'http://127.0.0.1:8080'],
        explode(',', (string) env('FRONTEND_URL', ''))
    ))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
