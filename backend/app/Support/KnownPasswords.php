<?php

namespace App\Support;

/**
 * Les mots de passe trop connus, gardés dans l'application : cela marche
 * sans Internet (lot F2, décision du porteur du 23/12/2026).
 *
 * On ne range que les mots. « Password1! », « P@ssw0rd2026# » et « password »
 * sont le même mot, habillé autrement : ils sont tous refusés.
 * Le téléphone a la même liste (known_passwords.dart) ; un test les compare.
 */
final class KnownPasswords
{
    public const WORDS = [
        'password', 'passwort', 'passe', 'motdepasse', 'monmotdepasse', 'mdp', 'secret', 'azerty', 'azertyuiop', 'azertyui',
        'qwerty', 'qwertyuiop', 'qwertz', 'qsdfghjklm', 'asdfghjkl', 'asdfgh', 'wxcvbn', 'zxcvbn', 'zxcvbnm', 'abc',
        'abcd', 'abcde', 'abcdef', 'abcdefg', 'abcdefgh', 'admin', 'administrateur', 'administrator', 'root', 'user',
        'utilisateur', 'login', 'connexion', 'compte', 'test', 'tester', 'testtest', 'essai', 'demo', 'exemple',
        'changeme', 'changezmoi', 'changermoi', 'default', 'defaut', 'temporaire', 'provisoire', 'bienvenue', 'welcome', 'bonjour',
        'bonsoir', 'salut', 'hello', 'coucou', 'letmein', 'soleil', 'sunshine', 'princess', 'princesse', 'doudou',
        'loulou', 'chouchou', 'cherie', 'cheri', 'amour', 'jetaime', 'iloveyou', 'love', 'maman', 'papa',
        'famille', 'football', 'foot', 'basketball', 'baseball', 'superman', 'batman', 'pokemon', 'dragon', 'monkey',
        'master', 'shadow', 'killer', 'computer', 'ordinateur', 'internet', 'facebook', 'google', 'whatsapp', 'samsung',
        'android', 'iphone', 'chocolat', 'nicolas', 'thomas', 'marseille', 'paris', 'france', 'cameroun', 'cameroon',
        'yaounde', 'douala', 'tchad', 'ndjamena', 'gabon', 'libreville', 'congo', 'brazzaville', 'kinshasa', 'centrafrique',
        'bangui', 'senegal', 'dakar', 'abidjan', 'afrique', 'africa', 'jesus', 'jesuschrist', 'dieu', 'dieuestgrand',
        'dieumerci', 'amen', 'allah', 'pharmacare', 'pharma', 'pharmacie', 'pharmacien', 'sagastock', 'saga', 'sago',
        'stock', 'sante', 'hopital', 'medicament', 'patient', 'docteur', 'infirmier', 'infirmiere', 'fosa', 'coordination',
        'projet', 'agent',
    ];

    /** Dit si ce mot de passe est un mot trop connu, même décoré. */
    public static function contains(string $password): bool
    {
        // On enlève les chiffres et les signes du début et de la fin.
        $word = preg_replace('/^[^a-z]+|[^a-z]+$/', '', strtolower($password));

        return in_array(self::letters($word), self::WORDS, true)
            // « @zerty » : le signe du début remplaçait une lettre.
            || in_array(self::letters(preg_replace('/[^a-z]+$/', '', strtolower($password))), self::WORDS, true);
    }

    /** Remet les lettres cachées (« p@ssw0rd » redevient « password »). */
    private static function letters(string $word): string
    {
        $word = strtr($word, ['@' => 'a', '4' => 'a', '0' => 'o', '1' => 'i', '!' => 'i', '3' => 'e', '$' => 's', '5' => 's', '7' => 't']);

        return preg_replace('/[^a-z]/', '', $word);
    }
}
