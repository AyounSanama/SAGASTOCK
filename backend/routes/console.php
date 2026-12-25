<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dernier secours : une personne a perdu son téléphone ET ses codes. À lancer sur le serveur seulement.
Artisan::command('pharmacare:retirer-double-authentification {login : identifiant ou e-mail}', function (\App\Services\TwoFactorService $twoFactor) {
    // On cherche la personne par son identifiant ou son e-mail.
    $login = (string) $this->argument('login');
    $user = \App\Models\User::where('username', strtolower($login))->orWhere('email', $login)->first();
    if (! $user) {
        $this->error('Compte introuvable.');

        return 1;
    }
    $twoFactor->disable($user);
    // On laisse une trace dans le journal d'audit.
    \App\Models\AuditLog::create(['event' => 'two_factor.reset', 'auditable_type' => \App\Models\User::class, 'auditable_id' => (string) $user->id, 'user_agent' => 'serveur']);
    $this->info("Double authentification retirée pour {$user->username}.");

    return 0;
})->purpose('Retirer la double authentification d’un compte');

// Donne leur origine (ONG/Bailleur) aux anciens lots, quand il n'y a qu'une réponse possible.
Artisan::command('pharmacare:origine-des-lots', function (\App\Services\StockOriginService $origins) {
    $result = $origins->fillOldBatches();
    $this->info("Lots complétés : {$result['filled']}.");
    foreach ($result['left'] as $batch) {
        $this->line("À compléter dans « Gérer les lots » : {$batch->organization?->name}, {$batch->product?->name}, lot {$batch->batch_number}.");
    }

    return 0;
})->purpose('Compléter l’origine (ONG/Bailleur) des anciens lots');
