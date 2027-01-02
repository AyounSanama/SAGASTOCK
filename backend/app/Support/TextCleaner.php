<?php

namespace App\Support;

/** Met un texte au propre : sans signes invisibles ni espaces en trop (lots F2 et F3). */
final class TextCleaner
{
    /** Un texte sur une seule ligne : un nom, un code, un numéro. */
    public static function line(string $value): string
    {
        // Un retour à la ligne ou une tabulation devient un espace, les autres signes invisibles disparaissent.
        $value = preg_replace(['/\s/u', '/\p{C}+/u'], [' ', ''], $value) ?? '';

        return trim(preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? '');
    }

    /** Un texte long : les retours à la ligne restent, chaque ligne est mise au propre. */
    public static function paragraph(string $value): string
    {
        $lines = array_map(self::line(...), preg_split('/\r\n|\r|\n/', $value) ?: []);

        return trim(implode("\n", $lines));
    }

    /**
     * Un texte pour une case de tableur. Excel prend « =… », « +… », « -… » ou « @… » pour une formule :
     * une apostrophe devant, et cela reste un simple texte. Les nombres ne changent pas.
     */
    public static function cell(mixed $value): mixed
    {
        $isFormula = is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) && ! preg_match('/^[+-]?[\d\s.,]+%?$/', $value);

        return $isFormula ? "'".$value : $value;
    }
}
