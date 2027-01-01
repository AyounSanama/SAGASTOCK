<?php

namespace App\Services\Backup;

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Closure;
use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

/**
 * Les sauvegardes de PharmaCare : la base, les photos d'ordonnances et les logos,
 * ensemble dans un seul fichier fermé à clé.
 */
class BackupService
{
    /** Un nom fait par la machine : pharmacare-20261226-081500.sauvegarde (heure universelle). */
    private const AUTOMATIC = '/^pharmacare-(\d{8}-\d{6})\.sauvegarde$/';

    /** Les noms gardés pour toujours : « -manuelle » et « -avant-restauration ». */
    private const ANY = '/^pharmacare-(\d{8}-\d{6})(?:-manuelle|-avant-restauration)?\.sauvegarde$/';

    public function __construct(private BackupVault $vault, private BackupStatus $status) {}

    /** Vrai si la dernière copie a plus de 4 heures, ou s'il n'y en a pas. */
    public function needed(): bool
    {
        $last = array_key_first($this->all());

        return $last === null || $this->dateOf($last)->lte(now()->subHours((int) config('backups.every_hours')));
    }

    /**
     * Fait une copie, la rouvre pour la vérifier, la met aussi dans le dossier 2,
     * puis range les vieilles. « $label » garde la copie pour toujours.
     */
    public function create(?string $label = null): string
    {
        return $this->alone(function () use ($label): string {
            try {
                $name = $this->make($label);
            } catch (Throwable $problem) {
                $this->status->write(['error' => $this->explain($problem), 'error_at' => now()->toIso8601String()]);
                throw $problem instanceof BackupException ? $problem : new BackupException($this->explain($problem), previous: $problem);
            }
            $this->status->write(['last_success_at' => now()->toIso8601String(), 'last_file' => $name, 'last_size' => filesize($this->path($name)), 'error' => null, 'error_at' => null]);
            $this->fillSecondFolder();
            // On range seulement maintenant : une bonne copie toute neuve existe.
            $this->tidy($this->folder());

            return $name;
        });
    }

    /** Remet dans le dossier 2 la dernière copie, si elle n'y est pas. Vrai si tout va bien. */
    public function checkSecondFolder(): bool
    {
        return $this->alone(fn () => $this->fillSecondFolder());
    }

    /**
     * Toutes les copies du dossier 1, la plus récente d'abord : nom => taille.
     *
     * @return array<string, int>
     */
    public function all(?string $folder = null): array
    {
        $folder ??= $this->folder();
        $found = [];
        foreach (is_dir($folder) ? scandir($folder) : [] as $name) {
            if (preg_match(self::ANY, $name)) {
                $found[$name] = (int) filesize($folder.'/'.$name);
            }
        }
        uksort($found, fn (string $a, string $b) => $this->dateOf($b) <=> $this->dateOf($a));

        return $found;
    }

    /** La date écrite dans le nom de la copie. */
    public function dateOf(string $name): CarbonImmutable
    {
        preg_match(self::ANY, $name, $found) || throw new BackupException('Ce nom n’est pas celui d’une sauvegarde.');

        return CarbonImmutable::createFromFormat('Ymd-His', $found[1], 'UTC');
    }

    /** Ouvre une copie et vérifie tout, sans rien changer. Donne sa fiche. */
    public function check(string $file, #[\SensitiveParameter] ?string $password = null): array
    {
        return $this->inDraftFolder(fn (string $draft) => $this->unpack($file, $draft, $password ?? $this->password()));
    }

    /**
     * Remet une copie en place. Le site doit déjà être fermé.
     * La base du moment est d'abord sauvegardée. Rend le nom de cette copie de secours.
     */
    public function restore(string $file, #[\SensitiveParameter] ?string $password = null): ?string
    {
        return $this->alone(fn () => $this->inDraftFolder(function (string $draft) use ($file, $password): ?string {
            // 1. La copie est ouverte et vérifiée. Mauvaise : on s'arrête ici, rien n'a changé.
            $this->unpack($file, $draft, $password ?? $this->password());
            // 2. On garde ce qui est en place aujourd'hui.
            $rescue = $this->rescue();
            // 3. La base est posée à côté, puis elle prend la place d'un seul coup.
            $base = (string) config('backups.database');
            $next = $base.'.nouvelle';
            if (! copy($draft.'/base.sqlite', $next)) {
                throw new BackupException('La base restaurée ne peut pas être écrite.');
            }
            chmod($next, 0640);
            foreach (['-wal', '-shm'] as $end) {
                @unlink($base.$end);
            }
            if (! rename($next, $base)) {
                throw new BackupException('La base restaurée ne peut pas être mise en place.');
            }
            // On permet de nouveau de lire et d'écrire en même temps.
            $this->connect($base)->exec('PRAGMA journal_mode=WAL');
            // 4. Les photos et les logos reviennent. Un fichier plus récent n'est jamais effacé.
            foreach (config('backups.files') as $label => $target) {
                foreach ($this->filesIn($draft.'/'.$label) as $relative => $source) {
                    @mkdir(dirname($target.'/'.$relative), 0750, true);
                    if (! copy($source, $target.'/'.$relative)) {
                        throw new BackupException('Un fichier ne peut pas être remis en place : '.$label.'.');
                    }
                }
            }

            return $rescue;
        }));
    }

    /** Efface les copies trop vieilles, seulement celles faites par la machine. */
    public function tidy(string $folder): void
    {
        [$days, $months, $first] = [[], [], true];
        foreach (array_keys($this->all($folder)) as $name) {
            if (! preg_match(self::AUTOMATIC, $name)) {
                continue;
            }
            $date = $this->dateOf($name);
            $day = $date->setTimezone(LocalTime::zone())->format('Y-m-d');
            $month = substr($day, 0, 7);
            // Les copies arrivent de la plus récente à la plus vieille : la première d'un jour est la bonne.
            $keep = $first
                || $date->gte(now()->subHours((int) config('backups.keep_all_hours')))
                || (! isset($days[$day]) && $date->gte(now()->subDays((int) config('backups.keep_daily_days'))))
                || (! isset($months[$month]) && $date->gte(now()->subMonthsNoOverflow((int) config('backups.keep_monthly_months'))));
            $first = false;
            $days[$day] = $months[$month] = true;
            if (! $keep) {
                @unlink($folder.'/'.$name);
            }
        }
    }

    /** Fabrique le fichier, le vérifie, puis lui donne son vrai nom. */
    private function make(?string $label): string
    {
        $password = $this->password();
        if (! is_dir($this->folder()) || ! is_writable($this->folder())) {
            throw new BackupException('Le dossier des sauvegardes est absent ou fermé à l’écriture.');
        }
        $name = 'pharmacare-'.now('UTC')->format('Ymd-His').($label ? '-'.$label : '').'.sauvegarde';
        $partial = $this->path($name.'.en-cours');

        return $this->inDraftFolder(function (string $draft) use ($name, $partial, $password): string {
            try {
                $this->pack($draft.'/copie.zip');
                $this->vault->lock($draft.'/copie.zip', $partial, $password);
                // On rouvre tout de suite ce qu'on vient d'écrire, comme si on en avait besoin.
                mkdir($draft.'/relecture', 0700);
                $this->unpack($partial, $draft.'/relecture', $password);
                if (! rename($partial, $this->path($name))) {
                    throw new BackupException('La copie ne peut pas être rangée dans son dossier.');
                }
            } finally {
                if (is_file($partial)) {
                    @unlink($partial);
                }
            }

            return $name;
        });
    }

    /** Met la base, les photos et les logos dans un seul paquet, avec une fiche de contrôle. */
    private function pack(string $zipPath): void
    {
        $base = (string) config('backups.database');
        if (! is_file($base)) {
            throw new BackupException('La base à sauvegarder est introuvable.');
        }
        $folder = dirname($zipPath);
        // SQLite fait lui-même une photo propre de la base, même si quelqu'un travaille en ce moment.
        $this->connect($base)->prepare('VACUUM INTO ?')->execute([$folder.'/base.sqlite']);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new BackupException('Le paquet de la sauvegarde ne peut pas être créé.');
        }
        $prints = ['base.sqlite' => hash_file('sha256', $folder.'/base.sqlite')];
        $zip->addFile($folder.'/base.sqlite', 'base.sqlite');
        foreach (config('backups.files') as $label => $source) {
            foreach ($this->filesIn($source) as $relative => $path) {
                $prints[$label.'/'.$relative] = hash_file('sha256', $path);
                $zip->addFile($path, $label.'/'.$relative);
            }
        }
        $zip->addFromString('fiche.json', json_encode(['made_at' => now()->toIso8601String(), 'files' => $prints], JSON_UNESCAPED_UNICODE));
        if (! $zip->close()) {
            throw new BackupException('Le paquet de la sauvegarde ne peut pas être fermé.');
        }
    }

    /** Ouvre une copie dans un brouillon et contrôle chaque fichier, puis la base. */
    private function unpack(string $file, string $draft, #[\SensitiveParameter] string $password): array
    {
        $this->vault->unlock($file, $draft.'/ouverte.zip', $password);
        $zip = new ZipArchive;
        if ($zip->open($draft.'/ouverte.zip') !== true) {
            throw new BackupException('Le paquet de la sauvegarde est abîmé.');
        }
        $card = json_decode((string) $zip->getFromName('fiche.json'), true);
        $prints = is_array($card['files'] ?? null) ? $card['files'] : [];
        if (! isset($prints['base.sqlite']) || $zip->numFiles !== count($prints) + 1) {
            throw new BackupException('La sauvegarde est incomplète.');
        }
        foreach ($prints as $name => $print) {
            // Un nom ne doit jamais faire sortir du dossier.
            if (preg_match('#(^|/)\.\.?(/|$)|^/|\\\\|\x00#', $name) || ! $zip->extractTo($draft, $name) || ! hash_equals($print, (string) hash_file('sha256', $draft.'/'.$name))) {
                throw new BackupException('Un fichier de la sauvegarde est abîmé.');
            }
        }
        $zip->close();
        unlink($draft.'/ouverte.zip');

        $base = $this->connect($draft.'/base.sqlite');
        if ($base->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || (int) $base->query('SELECT COUNT(*) FROM migrations')->fetchColumn() === 0) {
            throw new BackupException('La base de la sauvegarde est abîmée.');
        }

        return ['made_at' => $card['made_at'] ?? null, 'files' => count($prints) - 1, 'users' => (int) $base->query('SELECT COUNT(*) FROM users')->fetchColumn()];
    }

    /** Sauvegarde ce qui est en place. Base trop abîmée pour ça : on la garde telle quelle, à côté. */
    private function rescue(): ?string
    {
        $base = (string) config('backups.database');
        if (! is_file($base)) {
            return null;
        }
        try {
            return $this->make('avant-restauration');
        } catch (Throwable) {
            $kept = $base.'.abimee-'.now('UTC')->format('Ymd-His');
            foreach (['', '-wal', '-shm'] as $end) {
                if (is_file($base.$end) && ! copy($base.$end, $kept.$end)) {
                    throw new BackupException('La base actuelle ne peut pas être mise de côté. Rien n’a été changé.');
                }
            }

            return basename($kept);
        }
    }

    /** Copie la plus récente dans le dossier 2, et compare les deux fichiers. */
    private function fillSecondFolder(): bool
    {
        $folder = config('backups.second_folder');
        $latest = array_key_first($this->all());
        if ($latest === null) {
            return false;
        }
        try {
            if (blank($folder)) {
                throw new BackupException('Aucun dossier n’est choisi pour la copie 2.');
            }
            if (! is_dir($folder) || ! is_writable($folder)) {
                throw new BackupException('Le dossier de la copie 2 est absent ou fermé à l’écriture.');
            }
            $target = $folder.'/'.$latest;
            if (! is_file($target) || filesize($target) !== filesize($this->path($latest))) {
                $partial = $target.'.en-cours';
                try {
                    if (! @copy($this->path($latest), $partial) || ! hash_equals((string) hash_file('sha256', $this->path($latest)), (string) hash_file('sha256', $partial)) || ! rename($partial, $target)) {
                        throw new BackupException('La copie 2 n’a pas pu être écrite.');
                    }
                } finally {
                    if (is_file($partial)) {
                        @unlink($partial);
                    }
                }
            }
            $this->tidy($folder);
            // La date est celle de la copie qui s'y trouve, pas celle du contrôle.
            $this->status->write(['second_success_at' => $this->dateOf($latest)->toIso8601String(), 'second_error' => null]);

            return true;
        } catch (Throwable $problem) {
            $this->status->write(['second_error' => $this->explain($problem)]);

            return false;
        }
    }

    /** Une seule sauvegarde ou restauration à la fois. */
    private function alone(Closure $work): mixed
    {
        $lock = @fopen(config('backups.status_file').'.verrou', 'c') ?: throw new BackupException('Le carnet des sauvegardes ne peut pas être écrit.');
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new BackupException('Une sauvegarde est déjà en cours. Réessayez dans une minute.');
            }

            return $work();
        } finally {
            fclose($lock);
        }
    }

    /** Travaille dans un dossier de brouillon, toujours effacé à la fin : il contient des données lisibles. */
    private function inDraftFolder(Closure $work): mixed
    {
        $draft = sys_get_temp_dir().'/pharmacare-'.bin2hex(random_bytes(8));
        if (! mkdir($draft, 0700)) {
            throw new BackupException('Le dossier de brouillon ne peut pas être créé.');
        }
        try {
            return $work($draft);
        } finally {
            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($draft, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($draft);
        }
    }

    /**
     * Les fichiers d'un dossier : chemin court => chemin complet. Vide si le dossier manque.
     *
     * @return array<string, string>
     */
    private function filesIn(string $folder): array
    {
        $files = [];
        if (is_dir($folder)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && ! $file->isLink()) {
                    $files[str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1))] = $file->getPathname();
                }
            }
        }

        return $files;
    }

    /** Le mot de passe écrit par le porteur dans le fichier .env. */
    private function password(): string
    {
        $password = (string) config('backups.password');
        if ($password === '') {
            throw new BackupException('Le mot de passe des sauvegardes n’est pas encore écrit dans le fichier .env.');
        }
        if (mb_strlen($password) < (int) config('backups.password_min')) {
            throw new BackupException('Le mot de passe des sauvegardes est trop court : 12 caractères au moins.');
        }

        return $password;
    }

    /** Ouvre une base SQLite, sans passer par celle du site. */
    private function connect(string $path): PDO
    {
        return new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 15]);
    }

    /** Une phrase simple pour Sago. Le détail technique reste sur le serveur. */
    private function explain(Throwable $problem): string
    {
        if ($problem instanceof BackupException) {
            return $problem->getMessage();
        }
        report($problem);

        return 'La sauvegarde a échoué. Le détail est dans le journal technique du serveur.';
    }

    /** Le dossier de la copie 1. */
    private function folder(): string
    {
        return (string) config('backups.folder');
    }

    /** Le chemin complet d'une copie du dossier 1. */
    private function path(string $name): string
    {
        return $this->folder().'/'.$name;
    }
}
