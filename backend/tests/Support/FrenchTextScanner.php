<?php

namespace Tests\Support;

/**
 * Lot E3 : lit les pages et le code, et sort tous les textes français montrés à l'écran.
 * Un nom ou un nombre au milieu d'une phrase devient {} : « Projets de {} ».
 */
class FrenchTextScanner
{
    /** Tous les textes d'une page Blade. */
    public static function blade(string $source): array
    {
        $source = preg_replace(['/\{\{--.*?--\}\}/s', '/<(style|script|code|pre)\b.*?<\/\1>/s', '/<span[^>]*material-symbols-outlined[^>]*>.*?<\/span>/s'], ['', "\n<br>", '<br>'], $source);
        $texts = [];
        // Les petits bouts de PHP : leurs phrases comptent aussi.
        $source = preg_replace_callback('/@php\b(?!\s*\().*?@endphp|<\?php.*?\?>/s', function ($m) use (&$texts) {
            $texts = [...$texts, ...self::php('<?php '.preg_replace('/^(@php|<\?php)|(@endphp|\?>)$/', '', $m[0]))];

            return '<br>';
        }, $source);
        $source = preg_replace_callback('/\{\{(.*?)\}\}|\{!!(.*?)!!\}/s', function ($m) use (&$texts) {
            $texts = [...$texts, ...self::php('<?php '.($m[1] ?: $m[2]).';')];

            return "\x01";
        }, $source);
        // Les consignes (@if, @foreach…) coupent la phrase.
        $source = preg_replace_callback('/@[a-zA-Z]+\s*(\((?:[^()\'"]|\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*"|(?1))*\))?/s', function ($m) use (&$texts) {
            if (isset($m[1])) {
                $texts = [...$texts, ...self::php('<?php x'.$m[1].';')];
            }

            return "\x02";
        }, $source);
        // Les étiquettes : seuls les attributs lus par la personne comptent.
        $source = preg_replace_callback('/<\/?[a-zA-Z][^<>"\']*(?:(?:"[^"]*"|\'[^\']*\')[^<>"\']*)*>/s', function ($m) use (&$texts) {
            preg_match_all('/\s(:?)([a-zA-Z-]+)="([^"]*)"/s', $m[0], $attributes, PREG_SET_ORDER);
            foreach ($attributes as [, $bound, $name, $value]) {
                if ($bound) {
                    $texts = [...$texts, ...self::php('<?php '.$value.';')];
                } elseif (preg_match('/^(placeholder|title|aria-label|label|text|message|submit)$/', $name) || (preg_match('/ |[À-ÿ]/u', trim($value)) && ! preg_match('/^(class|style|id|name|href|src|d|for|value|action|content|rel|viewbox|pattern|accept|points|sizes|style|data-(?!confirm|prompt|reason|title|message|empty|label).*)$/i', $name))) {
                    $texts[] = str_replace("\x01", '{}', trim($value));
                }
            }

            return '<>';
        }, $source);
        foreach (preg_split('/<>|\x02/', $source) as $piece) {
            $texts[] = str_replace("\x01", '{}', trim(html_entity_decode($piece)));
        }

        return self::keep($texts);
    }

    /** Toutes les phrases d'un fichier PHP. */
    public static function php(string $source): array
    {
        $texts = [];
        $open = null;
        foreach (@token_get_all($source) as $token) {
            [$id, $text] = is_array($token) ? $token : [null, $token];
            if ($open === null && $id === T_CONSTANT_ENCAPSED_STRING) {
                $texts[] = stripslashes(substr($text, 1, -1));
            } elseif ($text === '"') {
                if ($open !== null) {
                    $texts[] = preg_replace('/(\{\})+/', '{}', $open);
                }
                $open = $open === null ? '' : null;
            } elseif ($open !== null) {
                $open .= $id === T_ENCAPSED_AND_WHITESPACE ? stripslashes($text) : '{}';
            }
        }

        return self::keep(array_map(fn ($text) => preg_replace('/%(\d\$)?[sd]/', '{}', $text), $texts));
    }

    /** Les scripts écrits dans une page. */
    public static function pageScripts(string $source): array
    {
        preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $source, $found);

        return array_merge([], ...array_map(self::script(...), $found[1]));
    }

    /** Les textes d'un script : entre '…', "…" ou `…`. */
    public static function script(string $source): array
    {
        $source = preg_replace(['/\{\{.*?\}\}|@json\([^\n]*?\)(?=[;,\s])/s', '/(^|\s)\/\/[^\n]*/', '/\/\*.*?\*\//s'], ['', '$1', ''], $source);
        preg_match_all('/\'((?:[^\'\\\\\n]|\\\\.)*)\'|"((?:[^"\\\\\n]|\\\\.)*)"|`([^`]*)`/', $source, $found, PREG_SET_ORDER);
        $texts = [];
        foreach ($found as $match) {
            $text = preg_replace('/\$\{[^}]*\}/', '{}', stripslashes(end($match)));
            // Un morceau de page écrit dans le script : on lit ses textes un par un.
            $texts = [...$texts, ...preg_split('/<[^>]*>/', $text)];
        }

        return self::keep($texts);
    }

    /** Enlève les signes que la page sait déjà traiter toute seule : « ＋ Ajouter », « … · PharmaCare ». */
    public static function simple(string $text): string
    {
        $text = preg_replace(['/^[+＋✎⌑↻←✓·]\s*/u', '/^(\{\} )?· PharmaCare$|^\{\} · PharmaCare$/u', '/ ·$/u'], '', $text);

        return trim($text);
    }

    /** Garde les vrais textes, enlève les codes, les adresses et les noms de colonnes. */
    private static function keep(array $texts): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($text) => trim(preg_replace('/\s+/u', ' ', $text)), $texts),
            fn ($text) => preg_match('/\p{L}{2}/u', str_replace('{}', '', $text))
                && (preg_match('/[À-ÖØ-öø-ÿœŒ’«]/u', $text) || preg_match('/^[\d\W]*\p{Lu}[\p{Ll}]/u', $text) || preg_match('/^(\{\} )?\p{Ll}+ (\p{Ll}+|\{\})|(^|[\s{}])\p{Lu}{2,}s? \p{Ll}|\{\} \p{Ll}{2}|\{\}\W{1,4}\p{Ll}{2,} \p{Ll}/u', $text))
                && ! preg_match('/^[\w.\-:\/*{}|,=]*[_\/|=:][\w.\-:\/*{}|,=]*$|::|\\\\|^select |\$|^[<#.\[]|->|=>/u', $text),
        )));
    }
}
