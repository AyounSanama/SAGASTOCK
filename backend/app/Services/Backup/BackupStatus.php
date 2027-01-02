<?php

namespace App\Services\Backup;

use Carbon\CarbonImmutable;

/** Le carnet des sauvegardes : quand était la dernière bonne copie, et ce qui n'a pas marché. */
class BackupStatus
{
    /** Tout ce que dit le carnet. Vide s'il n'existe pas encore. */
    public function read(): array
    {
        $path = (string) config('backups.status_file');
        $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

        return is_array($data) ? $data : [];
    }

    /** Change quelques lignes du carnet. Il est remplacé d'un coup : jamais à moitié écrit. */
    public function write(array $changes): void
    {
        $path = (string) config('backups.status_file');
        $draft = $path.'.brouillon';
        if (@file_put_contents($draft, json_encode([...$this->read(), ...$changes], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false || ! @rename($draft, $path)) {
            throw new BackupException('Le carnet des sauvegardes ne peut pas être écrit.');
        }
    }

    /**
     * Ce que Sago voit : les deux dates, et les alertes en rouge.
     *
     * @return array{last: ?CarbonImmutable, second: ?CarbonImmutable, alerts: list<string>}
     */
    public function forSago(): array
    {
        $data = $this->read();
        $date = fn (string $key) => filled($data[$key] ?? null) ? CarbonImmutable::parse($data[$key]) : null;
        [$last, $second] = [$date('last_success_at'), $date('second_success_at')];

        $alerts = [];
        if (! $last) {
            $alerts[] = 'Aucune sauvegarde automatique n’a encore réussi.';
        } elseif ($last->lt(now()->subHours((int) config('backups.alert_hours')))) {
            $alerts[] = 'La dernière bonne sauvegarde a plus de 24 heures.';
        }
        // Pour la copie 2, un seul message : la raison du problème si on la connaît.
        if (filled($data['second_error'] ?? null)) {
            $alerts[] = $data['second_error'];
        } elseif (! $second) {
            $alerts[] = 'La copie 2 (OneDrive) n’a encore jamais réussi.';
        } elseif ($second->lt(now()->subDays((int) config('backups.alert_second_days')))) {
            $alerts[] = 'La copie 2 (OneDrive) a plus de 7 jours.';
        }
        // La raison du dernier problème, s'il n'est pas encore réglé.
        if (filled($data['error'] ?? null)) {
            $alerts[] = $data['error'];
        }

        return ['last' => $last, 'second' => $second, 'alerts' => $alerts];
    }
}
