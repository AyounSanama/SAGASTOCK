<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Avant d'ouvrir le site au public : dit quels réglages sont dangereux. N'affiche jamais un secret et ne change rien. */
class CheckProduction extends Command
{
    protected $signature = 'pharmacare:production:check';

    protected $description = 'Vérifie les réglages de sécurité avant la mise en production (lecture seule)';

    /** Regarde chaque réglage, puis dit « bon » ou ce qu'il faut écrire dans le fichier .env. */
    public function handle(): int
    {
        $mailer = config('mail.default');
        $mailHost = (string) config("mail.mailers.{$mailer}.host");

        // Chaque ligne : ce qu'on vérifie, si c'est bon, et quoi faire sinon.
        $checks = [
            ['Mode production', app()->isProduction(), 'APP_ENV=production'],
            ['Détail des erreurs caché', ! config('app.debug'), 'APP_DEBUG=false'],
            ['Clé secrète présente', filled(config('app.key')), 'APP_KEY : lancer « php artisan key:generate »'],
            ['Adresse du site en HTTPS', str_starts_with((string) config('app.url'), 'https://'), 'APP_URL=https://votre-adresse'],
            ['Cookie de connexion en HTTPS seulement', config('session.secure') === true, 'SESSION_SECURE_COOKIE=true'],
            ['Cookie invisible pour les scripts', config('session.http_only') === true, 'SESSION_HTTP_ONLY=true'],
            ['Visites chiffrées', config('session.encrypt') === true, 'SESSION_ENCRYPT=true'],
            ['Règle CSP active', ! config('security.csp_report_only'), 'CSP_REPORT_ONLY=false'],
            ['Aucun autre site libre d’appeler l’API', ! in_array('*', config('cors.allowed_origins'), true), 'CORS_ALLOWED_ORIGINS vide, ou des adresses précises'],
            ['Portier (proxy) précis', ! in_array(config('trustedproxy.proxies'), ['*', '**'], true), 'TRUSTED_PROXIES : l’adresse du portier, jamais « * »'],
            ['Journal sans détails privés', config('logging.channels.single.level') !== 'debug', 'LOG_LEVEL=warning'],
            ['Vrai envoi d’e-mails', $mailer === 'smtp' && ! in_array($mailHost, ['', 'tls', 'ssl', 'courrier', '127.0.0.1', 'localhost', 'mailpit'], true), 'MAIL_MAILER=smtp et MAIL_HOST : le vrai serveur d’e-mails'],
            ['Aucun compte d’essai', ! User::where('email', 'like', '%.test')->exists(), 'Archiver les comptes dont l’adresse finit par « .test »'],
        ];

        $wrong = 0;
        foreach ($checks as [$name, $good, $todo]) {
            $wrong += $good ? 0 : 1;
            $good ? $this->line("  <info>BON</info>        {$name}") : $this->line("  <error>À CORRIGER</error> {$name} → {$todo}");
        }

        $this->newLine();
        if ($wrong > 0) {
            $this->error("{$wrong} réglage(s) à corriger dans le fichier .env avant d’ouvrir le site au public.");

            return self::FAILURE;
        }
        $this->info('Tous les réglages vérifiés sont bons.');

        return self::SUCCESS;
    }
}
