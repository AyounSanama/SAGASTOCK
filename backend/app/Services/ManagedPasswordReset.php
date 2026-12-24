<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ChoosePasswordNotification;
use App\Support\OfflinePasswordHash;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Un responsable réinitialise le mot de passe d'un compte (site et téléphone).
 *
 * Décision du porteur (22/12/2026) : en ligne, personne ne fabrique le
 * nouveau mot de passe à la place de la personne. On bloque l'ancien, puis
 * on envoie à la personne un e-mail pour qu'elle choisisse le sien.
 * Sans Internet (règle H-2), le téléphone du responsable fabrique un mot de
 * passe remis en main propre : on garde alors seulement son empreinte.
 */
class ManagedPasswordReset
{
    /** Ce qui s'est passé : e-mail parti, mot de passe remis en main propre, ou e-mail en panne. */
    public const MAILED = 'mailed';

    public const HANDED = 'handed';

    public const MAIL_FAILED = 'mail_failed';

    /** Réinitialise, et dit ce qui s'est passé (voir les trois cas ci-dessus). */
    public function reset(User $user, ?string $handedPasswordHash = null): string
    {
        // L'ancien mot de passe ne marche plus ; le nouveau, inconnu de tous,
        // sera remplacé par celui que la personne choisit.
        $user->update(['password' => Hash::make(Str::password(32, symbols: true)), 'must_change_password' => true]);
        $user->tokens()->delete();
        if (filled($handedPasswordHash)) {
            OfflinePasswordHash::store($user, $handedPasswordHash);

            return self::HANDED;
        }
        try {
            $user->notify(new ChoosePasswordNotification(Password::broker()->createToken($user), byManager: true));
        } catch (\Throwable $error) {
            // L'e-mail n'est pas parti : on le note pour l'équipe technique.
            // La personne pourra passer par « Mot de passe oublié ».
            report($error);

            return self::MAIL_FAILED;
        }

        return self::MAILED;
    }
}
