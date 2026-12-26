<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Compte les erreurs à l'entrée : après 5 erreurs, la porte reste fermée jusqu'à ce qu'un responsable la rouvre. */
class LoginGuardService
{
    /** Le nombre d'erreurs qui ferme la porte. */
    public const MAX_ATTEMPTS = 5;

    /** « Fermée pour toujours » : une date si loin qu'elle n'arrive jamais. Seul un responsable l'efface. */
    public const FOREVER = '9999-12-31 23:59:59';

    /** La même phrase pour tout le monde : elle ne dit pas quel est le rôle du compte. */
    public const LOCKED_MESSAGE = 'Compte bloqué après 5 tentatives. Veuillez contacter le Responsable de la Coordination !';

    public function __construct(private TwoFactorService $twoFactor, private AuditService $audit) {}

    /** La porte est-elle fermée ? Un ancien blocage de 15 minutes déjà fini est effacé au passage. */
    public function isLocked(User $user): bool
    {
        if ($user->locked_until?->isPast()) {
            $user->update(['failed_login_attempts' => 0, 'locked_until' => null]);
        }

        return $user->locked_until !== null;
    }

    /** Une erreur de plus (mot de passe ou code). Vrai si le compte est maintenant bloqué. */
    public function recordFailure(User $user): bool
    {
        // La base compte elle-même : deux essais au même instant font bien deux erreurs.
        $user->increment('failed_login_attempts');
        $closed = User::whereKey($user->id)->whereNull('locked_until')
            ->where('failed_login_attempts', '>=', self::MAX_ATTEMPTS)->update(['locked_until' => self::FOREVER]);
        $user->refresh();
        // La porte vient de se fermer : on l'écrit une seule fois dans le journal.
        if ($closed) {
            $this->audit->record(request(), 'auth.locked', $user);
        }

        return $user->locked_until !== null;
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

    /** Ajoute le moment du blocage, lu dans le journal. */
    public static function withLockTime(Builder $users): Builder
    {
        return $users->addSelect(['locked_since' => AuditLog::select('created_at')->whereColumn('audit_logs.user_id', 'users.id')
            ->where('event', 'auth.locked')->latest()->limit(1)])->withCasts(['locked_since' => 'datetime']);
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
