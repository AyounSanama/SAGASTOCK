<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditService;
use App\Services\LoginGuardService;
use Illuminate\Console\Command;

/** Débloque un compte depuis le serveur. Utile surtout pour l'Admin Sago : personne n'est au-dessus de lui. */
class UnlockAccount extends Command
{
    protected $signature = 'pharmacare:debloquer {identifiant : l’identifiant ou l’e-mail du compte}';

    protected $description = 'Débloque un compte après 5 erreurs de connexion';

    /** Cherche le compte, rouvre sa porte, et l'écrit au journal. */
    public function handle(LoginGuardService $guard, AuditService $audit): int
    {
        $login = mb_strtolower(trim($this->argument('identifiant')));
        $user = User::where('email', $login)->orWhere('username', $login)->first();
        if (! $user) {
            $this->error('Aucun compte ne porte cet identifiant.');

            return self::FAILURE;
        }
        if (! $guard->unlock($user)) {
            $this->line('Ce compte n’est pas bloqué.');

            return self::SUCCESS;
        }
        $audit->record(request(), 'user.unlocked', $user);
        $this->info('Compte débloqué. La personne peut se reconnecter.');

        return self::SUCCESS;
    }
}
