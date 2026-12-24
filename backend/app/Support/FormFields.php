<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Les règles communes aux patients, ordonnances, FOSA, stock et fichiers joints (lot F3, 23/12/2026).
 * Un seul endroit : une règle changée ici change partout.
 */
final class FormFields
{
    /** La plus grande quantité (ou le plus grand prix) acceptée : au-delà, c'est une faute de frappe. */
    public const MAX_NUMBER = 999999999;

    /** Une photo a au plus 12 000 points de côté. */
    private const MAX_IMAGE_SIDE = 12000;

    /** Une quantité, un prix : un vrai nombre, 4 chiffres après la virgule au plus. */
    public static function number(string $presence = 'required', bool $zero = false): array
    {
        return [$presence, 'numeric', 'decimal:0,4', $zero ? 'gte:0' : 'gt:0', 'max:'.self::MAX_NUMBER];
    }

    /** Une date passée, ni future ni d'un autre siècle. */
    public static function pastDate(string $presence = 'required', string $from = '2000-01-01'): array
    {
        return [$presence, 'date', "after_or_equal:$from", 'before_or_equal:'.LocalTime::today()->toDateString()];
    }

    /** Une date de péremption possible. Un vieux lot déjà périmé peut être noté, sauf si $future est vrai. */
    public static function expiry(string $presence = 'required', bool $future = false): array
    {
        return [$presence, 'date', $future ? 'after:'.LocalTime::today()->toDateString() : 'after_or_equal:2000-01-01', 'before:2100-01-01'];
    }

    /** Un numéro ou un nom écrit sur les listes et les papiers : sans balise. */
    public static function label(int $max, string $presence = 'required'): array
    {
        return [$presence, 'string', "max:$max", self::withoutTags()];
    }

    /** Le nom d'un lieu ou d'une personne : au moins une lettre, sans balise. */
    public static function name(int $max, string $presence = 'required'): array
    {
        return AccountFields::name($max, $presence);
    }

    /** Une explication : au moins 5 signes, avec de vraies lettres (« ..... » ne dit rien). */
    public static function reason(string $presence = 'required', int $max = 2000): array
    {
        return [$presence, 'string', 'min:5', "max:$max", function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && ! preg_match('/\p{L}{2,}/u', $value)) {
                $fail('Expliquez avec des mots dans le champ :attribute.');
            }
        }];
    }

    /** Un téléphone facultatif. $current est l'ancien numéro : inchangé, il ne bloque pas les autres corrections. */
    public static function phone(?string $current = null): array
    {
        return ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            if (is_string($value) && $value !== $current && PhoneNumber::normalize($value) !== $value) {
                $fail(PhoneNumber::MESSAGE);
            }
        }];
    }

    /** Le téléphone au propre, avec l'indicatif du pays. Un numéro impossible reste tel quel : la règle le refusera. */
    public static function tidyPhone(mixed $value, ?string $country, ?string $current = null): mixed
    {
        return is_string($value) && $value !== $current ? (PhoneNumber::normalize($value, $country) ?? $value) : $value;
    }

    /** Une adresse e-mail complète, facultative. $current : l'ancienne, si elle ne change pas. */
    public static function email(?string $current = null): array
    {
        return ['nullable', 'string', 'max:190', 'email', function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            if (is_string($value) && $value !== $current && ! preg_match(AccountFields::COMPLETE_EMAIL, $value)) {
                $fail('Le champ :attribute doit être une adresse complète, par exemple nom@exemple.org.');
            }
        }];
    }

    /** Une photo ou un PDF joint : 5 Mo au plus, lisible et sans programme caché. */
    public static function attachment(): array
    {
        return ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120', function (string $attribute, mixed $file, Closure $fail): void {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                return;
            }
            if ($file->getMimeType() === 'application/pdf') {
                if (preg_match('~/(JavaScript|Launch)\b~', (string) file_get_contents($file->getRealPath()))) {
                    $fail('Ce PDF contient un programme. Prenez plutôt une photo du document.');
                }

                return;
            }
            if (! str_starts_with((string) $file->getMimeType(), 'image/')) {
                return; // Le type est déjà refusé par la règle d'avant.
            }
            // On lit seulement la taille de l'image : une image cassée n'en a pas.
            $size = @getimagesize($file->getRealPath());
            if (! $size || $size[0] < 1 || $size[1] < 1) {
                $fail('Cette image est abîmée. Reprenez la photo.');
            } elseif (max($size[0], $size[1]) > self::MAX_IMAGE_SIDE) {
                $fail('Cette image est trop grande. Reprenez une photo normale.');
            }
        }];
    }

    /** Refuse les signes < et >. */
    private static function withoutTags(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && preg_match('/[<>]/', $value)) {
                $fail('Le champ :attribute ne doit pas contenir les signes < et >.');
            }
        };
    }
}
