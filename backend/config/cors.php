<?php

/*
 * CORS : quels AUTRES sites Web peuvent parler à l'API depuis un navigateur.
 * Par défaut : aucun. Notre site et l'application du téléphone n'en ont pas besoin.
 */
return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],

    // Pour en autoriser un : CORS_ALLOWED_ORIGINS=https://exemple.org (séparés par des virgules). Jamais « * ».
    'allowed_origins' => array_values(array_diff(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')))), ['*'])),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'Idempotency-Key'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
