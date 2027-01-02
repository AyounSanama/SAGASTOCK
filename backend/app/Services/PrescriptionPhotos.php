<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Le coffre des photos d'ordonnances.
 *
 * Chaque photo est fermée à clé avant d'être rangée. La clé est APP_KEY :
 * sans elle, personne ne peut voir les photos.
 */
class PrescriptionPhotos
{
    /** Les premiers mots d'un fichier fermé à clé. */
    private const MARK = "PHARMACARE-PHOTO-1\n";

    /** Le bout de nom d'un fichier pas encore fini. */
    private const DRAFT = '.en-cours';

    public function __construct(private GovernanceService $governance) {}

    /** Seules les personnes de la FOSA voient les photos : l'Admin FOSA et l'Agent FOSA. */
    public function visibleTo(User $user): bool
    {
        return in_array($this->governance->roleCode($user), [GovernanceService::SITE_ADMIN, GovernanceService::SITE_USER], true);
    }

    /** Ferme la photo à clé et la range. Rend son adresse, ou rien s'il n'y a pas de photo. */
    public function keep(?UploadedFile $photo, string $folder): ?string
    {
        if ($photo === null) {
            return null;
        }
        $path = "private/{$folder}/".Str::uuid().'.'.$photo->extension();
        $this->write($path, (string) $photo->get());

        return $path;
    }

    /** Ouvre une photo avec la clé. */
    public function open(string $path): string
    {
        $content = (string) Storage::get($path);
        if (! str_starts_with($content, self::MARK)) {
            throw new RuntimeException('Cette photo n’est pas fermée à clé.');
        }

        return Crypt::decryptString(substr($content, strlen(self::MARK)));
    }

    /** Ferme à clé les anciennes photos. Rend leur nombre. */
    public function lockOldPhotos(): int
    {
        $locked = 0;
        foreach (Storage::allFiles('private') as $path) {
            // Un reste d'une panne : la vraie photo est toujours à côté.
            if (str_ends_with($path, self::DRAFT)) {
                Storage::delete($path);

                continue;
            }
            $content = Storage::get($path);
            if ($content === null) {
                throw new RuntimeException('Une photo ne peut pas être lue.');
            }
            if (! str_starts_with($content, self::MARK)) {
                $this->write($path, $content);
                $locked++;
            }
        }

        return $locked;
    }

    /** Écrit à côté, relit pour vérifier, puis met à la bonne place d'un seul coup. */
    private function write(string $path, string $content): void
    {
        $draft = $path.self::DRAFT;
        $done = Storage::put($draft, self::MARK.Crypt::encryptString($content))
            && $this->open($draft) === $content
            && Storage::move($draft, $path);
        if (! $done) {
            Storage::delete($draft);
            throw new RuntimeException('La photo ne peut pas être rangée.');
        }
    }
}
