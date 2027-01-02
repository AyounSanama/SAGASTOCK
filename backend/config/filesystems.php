<?php

return [

    /*
     * L'endroit où l'on range les fichiers au départ.
     */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
     * Tous les endroits possibles pour ranger les fichiers.
     * Choix possibles : « local », « ftp », « sftp », « s3 ».
     */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Aucune adresse Internet ne mène aux fichiers privés (photos d'ordonnances).
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
     * Les raccourcis créés par la commande « storage:link » :
     * à gauche le raccourci, à droite le vrai dossier.
     */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
