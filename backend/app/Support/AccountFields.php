<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Les règles communes à tous les formulaires de compte, site et téléphone
 * (lot F2, 23/12/2026) : on met d'abord la saisie au propre, puis on la vérifie.
 * Un seul endroit : une règle changée ici change partout.
 */
final class AccountFields
{
    /** Une adresse complète finit par un point et des lettres : « .org », « .com »… */
    public const COMPLETE_EMAIL = '/@[^@\s]+\.[\pL]{2,}$/u';

    /** Met au propre les cases d'un compte. $prefix vaut « admin_ » pour le premier administrateur. */
    public static function prepare(Request $request, ?string $country = null, string $prefix = ''): void
    {
        $request->merge(self::clean($request->all(), $country, $prefix));
    }

    /** Rend les cases mises au propre, seulement celles qui ont été envoyées. */
    public static function clean(array $input, ?string $country = null, string $prefix = ''): array
    {
        $clean = [];
        foreach (['name', 'first_name', 'last_name', 'username', 'email', 'phone', 'address'] as $field) {
            $value = $input[$prefix.$field] ?? null;
            if (! is_string($value)) {
                continue;
            }
            $value = TextCleaner::line($value);
            $clean[$prefix.$field] = $value === '' ? null : match ($field) {
                // En minuscules AVANT le contrôle « déjà pris » : « Sago » et « sago » sont le même.
                'username', 'email' => mb_strtolower($value),
                // Un numéro impossible reste tel quel : la règle le refusera avec une phrase claire.
                'phone' => PhoneNumber::normalize($value, $country) ?? $value,
                default => $value,
            };
        }

        return $clean;
    }

    /** Un nom de personne : au moins une lettre, et pas de balise. */
    public static function name(int $max = 80, bool|string $required = true): array
    {
        return [self::presence($required), 'string', "max:$max", function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && (! preg_match('/\p{L}/u', $value) || preg_match('/[<>]/', $value))) {
                $fail('Le champ :attribute doit être un vrai nom, sans les signes < et >.');
            }
        }];
    }

    /** Une adresse e-mail complète, que personne d'autre n'utilise. */
    public static function email(?User $user = null, bool|string $required = true): array
    {
        return [self::presence($required), 'string', 'max:190', 'email:rfc', function (string $attribute, mixed $value, Closure $fail): void {
            // « jean@hopital » est refusé : il manque « .org », « .com »…
            if (is_string($value) && ! preg_match(self::COMPLETE_EMAIL, $value)) {
                $fail('Le champ :attribute doit être une adresse complète, par exemple nom@exemple.org.');
            }
        }, Rule::unique('users', 'email')->ignore($user?->id)];
    }

    /** Un identifiant : lettres, chiffres, point, tiret, tiret bas. */
    public static function username(?User $user = null, bool|string $required = true): array
    {
        return [self::presence($required), 'string', 'max:80', function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && ! preg_match('/^[\pL\pM\pN._-]+$/u', $value)) {
                $fail('Le champ :attribute ne doit contenir que des lettres, des chiffres, des points, des tirets (-) et des tirets bas (_).');
            }
        }, Rule::unique('users', 'username')->ignore($user?->id)];
    }

    /** Un téléphone, facultatif. Un ancien numéro resté tel quel ne bloque pas les autres changements. */
    public static function phone(?User $user = null): array
    {
        return ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail) use ($user): void {
            if (is_string($value) && $value !== $user?->phone && PhoneNumber::normalize($value) !== $value) {
                $fail(PhoneNumber::MESSAGE);
            }
        }];
    }

    /** Une adresse, facultative. */
    public static function address(): array
    {
        return ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'];
    }

    /** L'adresse à enregistrer, seulement si elle change. */
    public static function addressChange(array $data, ?User $user = null): array
    {
        return array_key_exists('address', $data) && $data['address'] !== $user?->address
            ? ['address' => $data['address']]
            : [];
    }

    /** Obligatoire, facultatif, ou une règle écrite à la main (« sometimes »…). */
    private static function presence(bool|string $required): string
    {
        return is_string($required) ? $required : ($required ? 'required' : 'nullable');
    }
}
