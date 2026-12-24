<?php

use Illuminate\Support\Str;

return [

    /*
     * Où l'on garde les visites ouvertes.
     * Choix possibles : « file », « cookie », « database », « memcached », « redis »,
     * « dynamodb », « array ».
     */

    'driver' => env('SESSION_DRIVER', 'database'),

    /*
     * Combien de minutes sans rien faire avant de fermer la visite.
     * expire_on_close : la fermer aussi quand on ferme le navigateur.
     */

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    /*
     * Vrai : le contenu des visites est chiffré.
     */

    'encrypt' => env('SESSION_ENCRYPT', false),

    /*
     * Le dossier des visites, si elles sont gardées dans des fichiers.
     */

    'files' => storage_path('framework/sessions'),

    /*
     * La base des visites, si elles sont gardées dans une base.
     */

    'connection' => env('SESSION_CONNECTION'),

    /*
     * La table des visites, si elles sont gardées dans la base.
     */

    'table' => env('SESSION_TABLE', 'sessions'),

    /*
     * La mémoire rapide des visites, si elles y sont gardées.
     * Sert avec : « dynamodb », « memcached », « redis ».
     */

    'store' => env('SESSION_STORE'),

    /*
     * Le ménage des vieilles visites : 2 chances sur 100 à chaque page.
     */

    'lottery' => [2, 100],

    /*
     * Le nom du cookie de visite.
     */

    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')).'-session'
    ),

    /*
     * Les pages où le cookie est envoyé : toutes.
     */

    'path' => env('SESSION_PATH', '/'),

    /*
     * Le nom de site qui reçoit le cookie.
     */

    'domain' => env('SESSION_DOMAIN'),

    /*
     * Vrai : le cookie voyage seulement sur une connexion protégée (HTTPS).
     */

    // En production, le cookie de connexion ne voyage qu'en HTTPS.
    'secure' => env('SESSION_SECURE_COOKIE', env('APP_ENV', 'production') === 'production' ? true : null),

    /*
     * Vrai : un programme dans la page ne peut pas lire le cookie. À garder ainsi.
     */

    'http_only' => env('SESSION_HTTP_ONLY', true),

    /*
     * Le cookie n'est pas envoyé quand la demande vient d'un autre site.
     * Choix possibles : « lax », « strict », « none », null.
     */

    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    /*
     * Vrai : le cookie reste attaché au site principal quand la page est
     * affichée à l'intérieur d'un autre site.
     */

    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

];
