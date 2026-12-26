<?php

namespace App\Services\Backup;

/**
 * Le cadenas des sauvegardes.
 *
 * Le fichier est coupé en petits morceaux, et chaque morceau est fermé à clé.
 * Un seul morceau changé, perdu ou déplacé : le fichier ne s'ouvre plus.
 */
class BackupVault
{
    /** Les premiers mots du fichier : ils disent que c'est bien une sauvegarde de PharmaCare. */
    private const MARK = "PHARMACARE-SAUVEGARDE-1\n";

    private const CHUNK = 65536;

    /** Ferme un fichier avec le mot de passe. */
    public function lock(string $source, string $target, #[\SensitiveParameter] string $password): void
    {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $ops = (int) config('backups.key_ops');
        $memory = (int) config('backups.key_memory');
        $head = self::MARK.$salt.pack('JJ', $ops, $memory);
        $key = $this->key($password, $salt, $ops, $memory);
        [$state, $start] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);

        $in = $this->open($source, 'rb');
        $out = $this->open($target, 'wb');
        try {
            $this->write($out, $head.$start);
            do {
                $piece = $this->read($in, self::CHUNK);
                // Le dernier morceau porte une marque : un fichier coupé se voit tout de suite.
                $last = strlen($piece) < self::CHUNK;
                $this->write($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $piece, $head, $last
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
            } while (! $last);
        } finally {
            fclose($in);
            fclose($out);
            sodium_memzero($key);
        }
    }

    /** Ouvre un fichier fermé. Refuse un mauvais mot de passe et un fichier abîmé. */
    public function unlock(string $source, string $target, #[\SensitiveParameter] string $password): void
    {
        $in = $this->open($source, 'rb');
        $out = $this->open($target, 'wb');
        $key = '';
        try {
            $size = strlen(self::MARK) + SODIUM_CRYPTO_PWHASH_SALTBYTES + 16;
            $head = $this->read($in, $size);
            if (strlen($head) !== $size || ! str_starts_with($head, self::MARK)) {
                throw new BackupException('Ce fichier n’est pas une sauvegarde de PharmaCare.');
            }
            $salt = substr($head, strlen(self::MARK), SODIUM_CRYPTO_PWHASH_SALTBYTES);
            [, $ops, $memory] = unpack('J2', substr($head, -16));
            // Un fichier trafiqué ne doit pas pouvoir demander toute la mémoire de l'ordinateur.
            if ($ops < 1 || $ops > SODIUM_CRYPTO_PWHASH_OPSLIMIT_SENSITIVE || $memory < 8192 || $memory > SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE) {
                throw $this->unreadable();
            }
            $key = $this->key($password, $salt, $ops, $memory);
            $start = $this->read($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (strlen($start) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw $this->unreadable();
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($start, $key);
            do {
                $piece = $this->read($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
                $opened = strlen($piece) < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES
                    ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $piece, $head);
                if ($opened === false) {
                    throw $this->unreadable();
                }
                $this->write($out, $opened[0]);
            } while ($opened[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            // Rien ne doit suivre le dernier morceau.
            if (fread($in, 1) !== '') {
                throw $this->unreadable();
            }
        } finally {
            fclose($in);
            fclose($out);
            if ($key !== '') {
                sodium_memzero($key);
            }
        }
    }

    /** Fabrique la vraie clé à partir du mot de passe. C'est lent exprès. */
    private function key(#[\SensitiveParameter] string $password, string $salt, int $ops, int $memory): string
    {
        return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $password, $salt, $ops, $memory, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    }

    /** Le même message dans les deux cas : on ne peut pas savoir lequel est vrai. */
    private function unreadable(): BackupException
    {
        return new BackupException('Mot de passe faux, ou fichier abîmé.');
    }

    /** @return resource */
    private function open(string $path, string $mode)
    {
        return @fopen($path, $mode) ?: throw new BackupException('Un fichier de la sauvegarde ne peut pas être ouvert.');
    }

    /** Lit exactement la taille demandée, ou moins à la fin du fichier. */
    private function read($file, int $size): string
    {
        $data = stream_get_contents($file, $size);

        return $data === false ? throw new BackupException('Lecture du fichier impossible.') : $data;
    }

    /** Écrit tout, ou s'arrête : un disque plein ne doit pas passer inaperçu. */
    private function write($file, string $data): void
    {
        if (@fwrite($file, $data) !== strlen($data)) {
            throw new BackupException('Écriture impossible : le disque est peut-être plein.');
        }
    }
}
