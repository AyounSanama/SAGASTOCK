<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Compte les erreurs à l'entrée : après 5 erreurs, la porte se ferme 15 minutes. */
class LoginGuardService
{
    /** Le nombre d'erreurs qui ferme la porte. */
    public const MAX_ATTEMPTS = 5;

    /** Combien de minutes la porte reste fermée. */
    public const LOCK_MINUTES = 15;

    public function __construct(private TwoFactorService $twoFactor, private AuditService $audit) {}

    /** Une erreur de plus (mot de passe ou code). */
    public function recordFailure(User $user): void
    {
        $attempts = $user->failed_login_attempts + 1;
        $locked = $attempts >= self::MAX_ATTEMPTS;
        $user->update(['failed_login_attempts' => $attempts, 'locked_until' => $locked ? now()->addMinutes(self::LOCK_MINUTES) : null]);
        // La porte vient de se fermer : on l'écrit dans le journal.
        if ($locked) {
            $this->audit->record(request(), 'auth.locked', $user);
        }
    }

    /** Le deuxième contrôle : le code est-il bon ? Une erreur est comptée comme un mauvais mot de passe. */
    public function codeIsValid(User $user, string $code): bool
    {
        // Porte déjà fermée : même un bon code ne l'ouvre pas.
        if ($user->locked_until?->isFuture()) {
            return false;
        }
        if ($this->twoFactor->verify($user, $code)) {
            return true;
        }
        $this->recordFailure($user);

        return false;
    }

    /** Tout est bon : on note l'heure et on remet le compteur à zéro. */
    public function recordSuccess(User $user): void
    {
        $user->update(['last_login_at' => now(), 'failed_login_attempts' => 0, 'locked_until' => null]);
    }

    /** Un responsable rouvre la porte tout de suite. Vrai si elle était fermée. */
    public function unlock(User $user): bool
    {
        $wasLocked = $user->locked_until?->isFuture() ?? false;
        $user->update(['failed_login_attempts' => 0, 'locked_until' => null]);

        return $wasLocked;
    }

    /** Parmi ces comptes, ceux dont la porte est fermée en ce moment. */
    public static function onlyLocked(Builder $users): Builder
    {
        return $users->where('locked_until', '>', now());
    }

    /** Pour l'Admin Sago : les comptes bloqués, et les Coordinations désactivées (sinon il ne pourrait plus les retrouver). */
    public static function lockedOrDisabledCoordination(Builder $users): Builder
    {
        return $users->where(fn (Builder $query) => $query
            ->where('locked_until', '>', now())
            ->orWhere(fn (Builder $disabled) => $disabled->where('is_active', false)
                ->whereHas('roles', fn (Builder $roles) => $roles->where('roles.code', GovernanceService::COORDINATION_ADMIN))));
    }
}
