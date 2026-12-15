<?php

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'CORS_ALLOWED_ORIGINS',
            'http://localhost:3000,http://127.0.0.1:3000,https://pic.ldrhumanresources.com,https://testcursos.ldrhumanresources.com,https://ldrhsys.ldrhumanresources.com'
        ))
    ))),

    'allowed_origins_patterns' => [
        '#^https?://([a-z0-9-]+\.)?ldrhumanresources\.com$#i',
        '#^http://192\.168\.\d+\.\d+(:\d+)?$#',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
