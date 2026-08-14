<?php

/*
| Fix (CFG-02): this config was never published, so Laravel's packaged default of
| allowed_origins: ['*'] applied to every API route by inheritance rather than by
| decision. That is not an active vulnerability — a wildcard origin cannot be
| combined with credentialed requests — but a token-authenticated API should
| state its policy explicitly. Set CORS_ALLOWED_ORIGINS in .env for deployment.
*/

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*')),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => false,

];
