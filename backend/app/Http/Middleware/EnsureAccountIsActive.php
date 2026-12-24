<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\ResolvesAuthenticatedUser;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * S-01 — Un compte désactivé, archivé, ou dont l'organisation est désactivée,
 * perd immédiatement l'accès : vérification à CHAQUE requête (pas seulement à
 * la connexion), jetons révoqués et session Web fermée.
 */
class EnsureAccountIsActive
{
    use ResolvesAuthenticatedUser;

    /** Déconnecte la personne si son compte est fermé. */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->authenticatedUser($request);
        if (! $user || ! ($reason = $this->blockingReason($user))) {
            return $next($request);
        }

        $user->tokens()->delete();
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $reason, 'code' => 'account_disabled'], 401);
        }

        return redirect()->route('login')->withErrors(['login' => $reason]);
    }

    /** Dit pourquoi le compte est fermé, ou rien s’il est ouvert. */
    public static function blockingReason(User $user): ?string
    {
        if (! $user->is_active || $user->trashed()) {
            return 'Ce compte est désactivé. Contactez votre administrateur.';
        }
        if ($user->organization_id && ! $user->organization()->where('is_active', true)->exists()) {
            return 'L’organisation de ce compte est désactivée.';
        }
        // AM-172 : les comptes d'une FOSA suspendue par la Coordination perdent l'accès.
        $siteIds = $user->roles()->wherePivot('scope_type', 'site')->pluck('role_user.scope_id');
        if ($siteIds->isNotEmpty() && \App\Models\Site::whereIn('id', $siteIds)
            ->whereHas('healthFacility', fn ($query) => $query->where('validation_status', \App\Models\HealthFacility::STATUS_SUSPENDED))->exists()) {
            return 'Votre FOSA est suspendue par la Coordination. Contactez votre Admin Projet.';
        }

        return null;
    }
}
