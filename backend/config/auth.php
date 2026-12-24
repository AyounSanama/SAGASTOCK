<?php

use App\Models\User;

return [

    /*
     * La façon normale de se connecter, et celle de changer un mot de passe oublié.
     */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
     * Les gardiens : ils vérifient qui est connecté. Le site utilise la session.
     * Choix possible : « session ».
     */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
     * Où l'on trouve les utilisateurs : dans la base, avec le modèle User.
     * Choix possibles : « database », « eloquent ».
     */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
     * Le mot de passe oublié : la table des codes, leur durée en minutes (expire),
     * et l'attente en secondes avant d'en demander un autre (throttle).
     */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
     * Combien de secondes avant de redemander le mot de passe (3 heures au départ).
     */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
