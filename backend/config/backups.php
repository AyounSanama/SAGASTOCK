<?php

// Les réglages des sauvegardes automatiques (lot S1).
return [
    // La base à copier.
    'database' => env('DB_DATABASE'),

    // Le mot de passe qui ferme les copies. Le porteur l'écrit lui-même dans backend/.env.
    // Perdu, il rend les copies illisibles pour toujours.
    'password' => env('SAUVEGARDE_MOT_DE_PASSE'),
    'password_min' => 12,

    // La copie 1 : un dossier de l'ordinateur, hors de Docker.
    'folder' => env('SAUVEGARDE_DOSSIER', '/sauvegardes'),
    // La copie 2 : un autre appareil ou OneDrive. Vide : pas de copie 2.
    'second_folder' => env('SAUVEGARDE_DOSSIER_2'),

    // Le petit carnet lu par la page de Sago : « la dernière bonne copie date de… ».
    'status_file' => env('SAUVEGARDE_CARNET', '/data/sauvegardes-carnet.json'),

    // Les fichiers à copier avec la base : le nom dans la copie, puis le dossier.
    'files' => [
        'ordonnances' => storage_path('app/private/private'),
        'logos' => storage_path('app/public'),
    ],

    // Une copie toutes les 4 heures.
    'every_hours' => 4,
    // On garde tout 2 jours, puis une par jour 30 jours, puis une par mois 12 mois.
    'keep_all_hours' => 48,
    'keep_daily_days' => 30,
    'keep_monthly_months' => 12,

    // Sago est prévenu en rouge après 24 heures, et après 7 jours pour la copie 2.
    'alert_hours' => 24,
    'alert_second_days' => 7,

    // La force du cadenas : plus c'est lent, plus il est dur de deviner le mot de passe.
    'key_ops' => SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE,
    'key_memory' => SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE,
];
