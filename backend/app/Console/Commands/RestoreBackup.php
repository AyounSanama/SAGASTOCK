<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupException;
use App\Services\Backup\BackupService;
use App\Support\LocalTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Remet une sauvegarde en place. Jamais automatique : une personne la lance sur le serveur et confirme. */
class RestoreBackup extends Command
{
    protected $signature = 'pharmacare:restaurer
        {fichier? : le nom de la sauvegarde ; vide, on montre la liste}
        {--verifier : ouvre et contrôle la sauvegarde, sans rien changer}
        {--autre-mot-de-passe : demande le mot de passe au lieu de lire celui du fichier .env}';

    protected $description = 'Vérifie ou remet en place une sauvegarde de PharmaCare';

    /** Montre la liste, vérifie, ou remet en place après confirmation. */
    public function handle(BackupService $backups): int
    {
        $name = $this->argument('fichier');
        if ($name === null) {
            return $this->showList($backups);
        }
        // On accepte seulement un nom de la liste, jamais un chemin.
        if (! isset($backups->all()[$name])) {
            $this->error('Cette sauvegarde n’est pas dans le dossier des sauvegardes.');

            return self::FAILURE;
        }
        $file = config('backups.folder').'/'.$name;
        $password = $this->option('autre-mot-de-passe') ? (string) $this->secret('Mot de passe de cette sauvegarde (rien ne s’affiche)') : null;

        try {
            $card = $backups->check($file, $password);
            $this->info("Sauvegarde lisible et complète : {$card['users']} compte(s), {$card['files']} fichier(s) en plus de la base.");
            if ($this->option('verifier')) {
                return self::SUCCESS;
            }
            $this->warn('Tout ce qui a été saisi après le '.$this->when($backups, $name).' va disparaître du site.');
            $this->line('La base actuelle est d’abord sauvegardée.');
            if ($this->ask('Écrivez RESTAURER pour continuer') !== 'RESTAURER') {
                $this->line('Rien n’a été changé.');

                return self::FAILURE;
            }

            return $this->restore($backups, $file, $password);
        } catch (BackupException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }
    }

    /** Ferme le site, remet la copie, puis rouvre le site. */
    private function restore(BackupService $backups, string $file, #[\SensitiveParameter] ?string $password): int
    {
        // Personne ne doit écrire pendant l'échange.
        $this->callSilently('down', ['--retry' => 60]);
        // On lâche la base qui va être remplacée.
        if (DB::connection()->getDatabaseName() === config('backups.database')) {
            DB::purge();
        }
        // On laisse finir les demandes déjà commencées.
        if (! app()->runningUnitTests()) {
            sleep(5);
        }
        try {
            $rescue = $backups->restore($file, $password);
        } catch (BackupException $problem) {
            // On ne rouvre pas un site à moitié restauré : c'est à une personne de décider.
            $this->error($problem->getMessage());
            $this->warn('Le site reste fermé. Quand le problème est réglé, relancez la restauration, ou rouvrez avec : php artisan up');

            return self::FAILURE;
        }
        // Une vieille copie reçoit les cases ajoutées depuis. Les réglages gardés en mémoire sont relus.
        $updated = $this->callSilently('migrate', ['--force' => true]);
        $this->callSilently('cache:clear');
        // Une vieille copie peut contenir des photos sans cadenas : on les ferme à clé.
        $locked = $this->callSilently('pharmacare:photos:chiffrer');
        if ($updated !== self::SUCCESS || $locked !== self::SUCCESS) {
            $this->error('La sauvegarde est en place, mais sa mise à jour a échoué. Le site reste fermé.');

            return self::FAILURE;
        }
        $this->callSilently('up');
        $this->info('Sauvegarde remise en place. Le site est rouvert.');
        if ($rescue !== null) {
            $this->line("L’ancienne base est gardée : {$rescue}");
        }

        return self::SUCCESS;
    }

    /** La liste des sauvegardes, la plus récente d'abord. */
    private function showList(BackupService $backups): int
    {
        $all = $backups->all();
        if ($all === []) {
            $this->warn('Aucune sauvegarde pour le moment.');

            return self::SUCCESS;
        }
        $this->table(['Sauvegarde', 'Date (heure du pays)', 'Taille'], array_map(
            fn (string $name, int $size) => [$name, $this->when($backups, $name), number_format($size / 1048576, 1, ',', ' ').' Mo'],
            array_keys($all), $all,
        ));

        return self::SUCCESS;
    }

    /** La date de la copie, à l'heure du pays. */
    private function when(BackupService $backups, string $name): string
    {
        return $backups->dateOf($name)->setTimezone(LocalTime::zone())->format('d/m/Y à H:i');
    }
}
