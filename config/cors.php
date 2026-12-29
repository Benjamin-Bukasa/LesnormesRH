<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PATCH'],
    // Seules ces interfaces web peuvent appeler l'API depuis un navigateur.
    'allowed_origins' => array_values(array_filter(array_map(
        fn (string $origin) => rtrim(trim($origin), '/'),
        explode(',', (string) (env('CORS_ALLOWED_ORIGINS') ?: env('FRONTEND_URL', 'http://localhost:3000')))
    ))),
    // Une adresse par entreprise, par exemple : #^https://[a-z0-9-]+\.lesnormesrh\.com$#
    'allowed_origins_patterns' => array_filter([env('CORS_ALLOWED_ORIGIN_PATTERN')]),
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type'],
    'exposed_headers' => ['Retry-After'],
    'max_age' => 3600,
    'supports_credentials' => false,
];
