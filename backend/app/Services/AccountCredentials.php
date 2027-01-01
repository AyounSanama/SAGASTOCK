<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\NewAccountNotification;
use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\Validator;

/**
 * Le premier mot de passe d'un compte créé sur le site (décision du porteur,
 * 29/12/2026) : le serveur le fabrique, la personne le reçoit par e-mail et le
 * change à sa première connexion. Celui qui crée le compte ne le voit jamais.
 */
class AccountCredentials
{
    /** Sans O, 0, I, l et 1 : on les confond en recopiant. */
    private const KINDS = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '!?%+='];

    private const LENGTH = 12;

    /** Fabrique un mot de passe solide, accepté par les règles de PharmaCare. */
    public static function password(): string
    {
        do {
            // Au moins un signe de chaque sorte, puis on complète et on mélange.
            $letters = array_map(self::pick(...), self::KINDS);
            while (count($letters) < self::LENGTH) {
                $letters[] = self::pick(implode('', self::KINDS));
            }
            $password = implode('', (new \Random\Randomizer)->shuffleArray($letters));
        } while (Validator::make(['password' => $password], ['password' => PasswordPolicy::rule()])->fails());

        return $password;
    }

    /** Envoie les identifiants. Rend la phrase à montrer à celui qui a créé le compte. */
    public function send(User $user, string $password): string
    {
        try {
            $user->notify(new NewAccountNotification($password));
        } catch (\Throwable $error) {
            // Le compte existe : on dit comment donner l'accès autrement.
            report($error);

            return "L’e-mail n’a pas pu partir : {$user->name} doit utiliser « Mot de passe oublié » sur la page de connexion.";
        }

        return "Ses identifiants sont partis par e-mail à {$user->email}.";
    }

    /** Un signe au hasard, avec le hasard sûr de PHP. */
    private static function pick(string $signs): string
    {
        return $signs[random_int(0, strlen($signs) - 1)];
    }
}
