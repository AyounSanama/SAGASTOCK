<?php

return [

    /*
     * Le nom de l'application. On le voit dans les messages envoyés.
     */

    'name' => env('APP_NAME', 'Laravel'),

    /*
     * Où tourne l'application : « local » sur notre ordinateur, « production » en vrai.
     */

    'env' => env('APP_ENV', 'production'),

    /*
     * Vrai : les erreurs sont montrées en détail. Toujours faux en production.
     */

    // En production, le détail des erreurs reste caché, même si on a oublié APP_DEBUG=true.
    'debug' => (bool) env('APP_DEBUG', false) && env('APP_ENV', 'production') !== 'production',

    /*
     * L'adresse du site. Elle sert à fabriquer les liens dans les messages.
     */

    'url' => env('APP_URL', 'http://localhost'),

    /*
     * Le fuseau horaire utilisé pour garder les dates.
     */

    'timezone' => 'UTC',

    /*
     * L'heure du pays, pour « aujourd'hui » et pour l'affichage (LocalTime).
     */

    'local_timezone' => env('APP_LOCAL_TIMEZONE', 'Africa/Douala'),

    /*
     * La langue de départ et la langue de secours.
     */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
     * La clé qui chiffre les secrets. Elle est dans le fichier .env, jamais dans Git.
     */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
     * Où l'on note que le site est en pause.
     * Choix possibles : « file », « cache ».
     */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
