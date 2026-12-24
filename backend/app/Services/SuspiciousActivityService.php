<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Collection;

/** Relit les connexions des 7 derniers jours et signale ce qui n'est pas normal. */
class SuspiciousActivityService
{
    /** On regarde les 7 derniers jours. */
    public const DAYS = 7;

    /** À partir de 3 erreurs, on le signale. */
    public const FAILURES = 3;

    /** Une même adresse qui se trompe sur 3 comptes différents. */
    public const ACCOUNTS_PER_ADDRESS = 3;

    /** Une même adresse qui essaie 5 identifiants qui n'existent pas. */
    public const UNKNOWN_LOGINS = 5;

    public function __construct(private AuditTrailService $trail) {}

    /**
     * Les alertes, la plus récente en premier.
     *
     * @return Collection<int, array{type:string,title:string,detail:string,level:string,user:?User,ip:?string,at:\Illuminate\Support\Carbon}>
     */
    public function alerts(User $actor): Collection
    {
        // Seulement les actions que cette personne a le droit de lire.
        $logs = $this->trail->query($actor, ['from' => \App\Support\LocalTime::now()->subDays(self::DAYS)->toDateString()])
            ->whereIn('event', [...AuditTrailService::SUSPICIOUS, 'auth.login'])
            ->reorder()->orderBy('created_at')->orderBy('id')->get();
        $isFailure = fn (AuditLog $log): bool => in_array($log->event, ['auth.login_failed', 'auth.two_factor_failed'], true);
        $alerts = collect();

        foreach ($logs->whereNotNull('user_id')->groupBy('user_id') as $lines) {
            $user = $lines->first()->user;
            if (! $user) {
                continue;
            }
            $failures = $lines->filter($isFailure);
            $locks = $lines->where('event', 'auth.locked');
            if ($locks->isNotEmpty()) {
                $alerts->push($this->alert('locked', 'Compte bloqué après 5 erreurs', $locks->count().' fois en '.self::DAYS.' jours', 'danger', $locks->last(), $user));
            } elseif ($failures->count() >= self::FAILURES) {
                $alerts->push($this->alert('failures', 'Plusieurs erreurs de connexion', $failures->count().' erreurs en '.self::DAYS.' jours', 'info', $failures->last(), $user));
            }
            // Une entrée réussie juste après plusieurs erreurs : quelqu'un a peut-être deviné.
            $entry = $lines->where('event', 'auth.login')->last(fn (AuditLog $login): bool => $failures
                ->filter(fn (AuditLog $log): bool => $log->created_at->between($login->created_at->copy()->subHour(), $login->created_at))
                ->count() >= self::FAILURES);
            if ($entry) {
                $alerts->push($this->alert('entry_after_failures', 'Connexion réussie après plusieurs erreurs', 'Vérifiez avec la personne que c’était bien elle.', 'danger', $entry, $user));
            }
        }

        foreach ($logs->whereNotNull('ip_address')->groupBy('ip_address') as $ip => $lines) {
            $failures = $lines->filter($isFailure);
            $accounts = $failures->pluck('user_id')->filter()->unique()->count();
            if ($accounts >= self::ACCOUNTS_PER_ADDRESS) {
                $alerts->push($this->alert('address', 'Une même adresse essaie plusieurs comptes', $accounts.' comptes différents', 'danger', $failures->last(), null, (string) $ip));
            }
            $unknown = $lines->where('event', 'auth.unknown_login');
            if ($unknown->count() >= self::UNKNOWN_LOGINS) {
                $alerts->push($this->alert('unknown', 'Des identifiants qui n’existent pas sont essayés', $unknown->count().' essais', 'danger', $unknown->last(), null, (string) $ip));
            }
        }

        return $alerts->sortByDesc('at')->values();
    }

    /** Prépare une alerte pour l’écran. */
    private function alert(string $type, string $title, string $detail, string $level, AuditLog $last, ?User $user, ?string $ip = null): array
    {
        return ['type' => $type, 'title' => $title, 'detail' => $detail, 'level' => $level, 'user' => $user, 'ip' => $ip ?? $last->ip_address, 'at' => $last->created_at];
    }
}
