<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rules\Password;

/** La règle d'un bon mot de passe. */
final class PasswordPolicy
{
    /** 8 caractères minimum partout (décision du porteur, 22/12/2026). */
    public const MIN_LENGTH = 8;

    /** Au-delà, le brouillage (bcrypt) ignore la fin : on refuse au lieu de couper en silence. */
    public const MAX_BYTES = 72;

    /** Assez long, avec une grande lettre, une petite, un chiffre et un signe ; ni trop long, ni trop connu. */
    public static function rule(): Password
    {
        return Password::min(self::MIN_LENGTH)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols()
            ->rules([self::extraChecks(...)]);
    }

    /** Refuse un mot de passe trop long ou trop connu. */
    private static function extraChecks(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }
        if (strlen($value) > self::MAX_BYTES) {
            $fail('Le mot de passe est trop long : '.self::MAX_BYTES.' caractères au maximum.');
        } elseif (KnownPasswords::contains($value)) {
            $fail('Ce mot de passe est trop connu, il serait vite deviné. Choisissez-en un autre.');
        }
    }
}
