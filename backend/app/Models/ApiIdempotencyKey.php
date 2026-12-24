<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** La trace d'une demande déjà traitée, pour ne pas la refaire. */
class ApiIdempotencyKey extends Model
{
    protected $fillable = [
        'user_id', 'key', 'method', 'path', 'response_status',
        'request_hash', 'authorization_hash', 'response_body', 'content_type', 'expires_at',
    ];

    /**
     * La copie de la réponse peut contenir des données de patients.
     * Dans la base, elle est donc rangée dans un coffre fermé à clé (chiffrée).
     */
    protected function responseBody(): Attribute
    {
        return Attribute::make(
            // Pour lire : on ouvre le coffre.
            get: function (?string $value): ?string {
                // Rien dans le coffre : rien à lire.
                if ($value === null) {
                    return null;
                }
                try {
                    // On ouvre avec la clé de l'application.
                    return Crypt::decryptString($value);
                } catch (DecryptException) {
                    // Ancienne copie, écrite avant le coffre : on la lit telle quelle.
                    return $value;
                }
            },
            // Pour écrire : on ferme le coffre.
            set: fn (?string $value): ?string => $value === null ? null : Crypt::encryptString($value),
        );
    }

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
