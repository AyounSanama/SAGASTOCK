<?php

namespace App\Support;

/** Tous les textes anglais du site : les menus (ui.php), les pages (pages.php) et les pays (countries.php). */
class EnglishTexts
{
    /** Le français à gauche, l'anglais à droite. */
    public static function all(): array
    {
        return [...require lang_path('en/countries.php'), ...require lang_path('en/pages.php'), ...(require lang_path('en/ui.php'))['texts']];
    }

    /** Traduit une liste de mots quand la personne a choisi l'anglais. */
    public static function translated(array $words): array
    {
        if (app()->getLocale() !== 'en') {
            return $words;
        }
        $english = self::all();

        return array_map(fn (string $word) => $english[$word] ?? $word, $words);
    }

    /** Traduit une seule phrase, pour les pages qui n'ont pas de script. */
    public static function phrase(string $text): string
    {
        return self::translated([$text])[0];
    }

    /** Change quand un texte change : le navigateur sait alors qu'il doit relire le fichier. */
    public static function version(): string
    {
        return substr(md5(filemtime(lang_path('en/pages.php')).'-'.filemtime(lang_path('en/countries.php')).'-'.filemtime(lang_path('en/ui.php'))), 0, 12);
    }
}
