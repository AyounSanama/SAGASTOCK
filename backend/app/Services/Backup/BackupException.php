<?php

namespace App\Services\Backup;

use RuntimeException;

/** Une sauvegarde n'a pas marché. Le message peut être montré : il ne contient jamais de secret. */
class BackupException extends RuntimeException {}
