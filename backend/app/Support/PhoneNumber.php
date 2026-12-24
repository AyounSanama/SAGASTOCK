<?php

namespace App\Support;

/**
 * Met un numéro de téléphone au propre : « 699 11 22 33 » au Cameroun
 * devient « +237 699112233 » (lot F2, décision du porteur du 23/12/2026).
 */
final class PhoneNumber
{
    public const MESSAGE = 'Le numéro de téléphone n’est pas correct. Écrivez-le avec l’indicatif du pays, par exemple +237 699 11 22 33.';

    /**
     * Rend le numéro au propre, ou null s'il n'est pas correct.
     * $country est le code du pays en deux lettres ; il sert si l'indicatif manque.
     */
    public static function normalize(string $text, ?string $country = null): ?string
    {
        // Seulement des chiffres, un + au début, et les signes qu'on met pour lire.
        if (! preg_match('/^\s*(\+|00)?[0-9 ().\/-]+$/', $text)) {
            return null;
        }
        $international = (bool) preg_match('/^\s*(\+|00)/', $text);
        $digits = preg_replace('/\D/', '', $text);
        if ($international) {
            // « 00 237… » et « +237… » sont la même chose.
            $digits = ltrim($digits, '0');

            return self::format($digits);
        }

        $code = config('phone_codes.codes')[strtoupper((string) $country)] ?? null;
        if ($code === null) {
            return null;
        }
        // Le numéro commence déjà par l'indicatif, le + a juste été oublié.
        if (str_starts_with($digits, $code) && strlen($digits) - strlen($code) >= 8) {
            return self::format($digits);
        }
        // « 06 12… » en France devient « 6 12… » après l'indicatif.
        if (! in_array(strtoupper((string) $country), config('phone_codes.keep_leading_zero'), true)) {
            $digits = preg_replace('/^0/', '', $digits);
        }

        return self::format($code.$digits);
    }

    /** Écrit « +indicatif numéro », si la longueur est possible (8 à 15 chiffres). */
    private static function format(string $digits): ?string
    {
        if (! preg_match('/^[1-9][0-9]{7,14}$/', $digits)) {
            return null;
        }
        // L'indicatif fait 1 à 3 chiffres.
        foreach ([3, 2, 1] as $length) {
            $code = substr($digits, 0, $length);
            if (in_array($code, config('phone_codes.codes'), true)) {
                return "+$code ".substr($digits, $length);
            }
        }

        return null;
    }
}
