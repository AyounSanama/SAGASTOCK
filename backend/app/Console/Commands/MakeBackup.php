<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupException;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

/** Fait une sauvegarde chiffrée. La pièce « sauvegarde » de Docker la lance toute seule. */
class MakeBackup extends Command
{
    protected $signature = 'pharmacare:sauvegarder
        {--si-besoin : ne fait rien si la dernière copie a moins de 4 heures}
        {--manuelle : garde cette copie pour toujours}';

    protected $description = 'Sauvegarde la base, les photos d’ordonnances et les logos dans un fichier chiffré';

    /** Fait la copie, ou remet seulement la copie 2 si la copie 1 est encore fraîche. */
    public function handle(BackupService $backups): int
    {
        try {
            if ($this->option('si-besoin') && ! $backups->needed()) {
                // OneDrive ou le disque était absent tout à l'heure : on réessaie la copie 2.
                return $backups->checkSecondFolder() ? self::SUCCESS : self::FAILURE;
            }
            $name = $backups->create($this->option('manuelle') ? 'manuelle' : null);
        } catch (BackupException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }
        $this->info("Sauvegarde faite et vérifiée : {$name}");

        return self::SUCCESS;
    }
}
