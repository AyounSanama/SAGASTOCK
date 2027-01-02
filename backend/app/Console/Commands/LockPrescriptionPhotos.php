<?php

namespace App\Console\Commands;

use App\Services\PrescriptionPhotos;
use Illuminate\Console\Command;

/** Ferme à clé les anciennes photos d'ordonnances. On peut la relancer : une photo déjà fermée ne change pas. */
class LockPrescriptionPhotos extends Command
{
    protected $signature = 'pharmacare:photos:chiffrer';

    protected $description = 'Ferme à clé les photos d’ordonnances qui ne le sont pas encore';

    /** Ferme les photos, puis dit combien. */
    public function handle(PrescriptionPhotos $photos): int
    {
        $this->info('Photos fermées à clé : '.$photos->lockOldPhotos().'.');

        return self::SUCCESS;
    }
}
