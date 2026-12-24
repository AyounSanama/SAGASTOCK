<?php

namespace App\Support;

/**
 * Règle H-2 (validée le 22/12/2026) : un compte créé sans internet arrive
 * avec l'empreinte brouillée (bcrypt) de son mot de passe, jamais le mot de
 * passe lui-même. Le responsable a remis le mot de passe en main propre.
 */
final class OfflinePasswordHash
{
    /** Une empreinte bcrypt de coût 10 à 12 (même famille que le serveur). */
    public const PATTERN = '/^\$2[aby]\$1[0-2]\$[.\/A-Za-z0-9]{53}$/';

    /** Les règles de validation du champ. */
    public static function rule(): array
    {
        return ['nullable', 'string', 'regex:'.self::PATTERN];
    }

    /** Écrit l'empreinte sous la forme que PHP reconnaît ($2y$). */
    public static function normalize(string $hash): string
    {
        return '$2y$'.substr($hash, 4);
    }

    /**
     * Range l'empreinte telle quelle dans le compte. On passe à côté du
     * brouillage automatique du modèle, qui la refuserait ou la brouillerait
     * une seconde fois. Le serveur la renforce tout seul à la première connexion.
     */
    public static function store(\App\Models\User $user, string $hash): void
    {
        \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->update(['password' => self::normalize($hash)]);
        $user->setRawAttributes(['password' => self::normalize($hash)] + $user->getAttributes(), true);
    }
}
