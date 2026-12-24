<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\ResolvesAuthenticatedUser;
use App\Services\AppSettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quand la double authentification est obligatoire pour toute l'application,
 * une personne qui ne l'a pas encore allumée ne peut ouvrir que ses paramètres.
 */
class EnforceTwoFactorSetup
{
    use ResolvesAuthenticatedUser;

    /** Les seules portes ouvertes en attendant : ses réglages, son mot de passe et la sortie. */
    private const ALLOWED = [
        'logout', 'profile', 'profile/settings', 'profile/theme', 'profile/locale', 'profile/password', 'profile/two-factor', 'profile/two-factor/*',
        'api/v1/health', 'api/v1/auth/me', 'api/v1/auth/logout', 'api/v1/auth/theme', 'api/v1/auth/locale', 'api/v1/auth/password',
        'api/v1/auth/two-factor', 'api/v1/auth/two-factor/*',
    ];

    public function __construct(private AppSettingsService $settings) {}

    /** Demande de régler le code à six chiffres quand il est obligatoire. */
    public function handle(Request $request, Closure $next): Response
    {
        // Qui demande ?
        $user = $this->authenticatedUser($request);
        // Personne, ou déjà protégé, ou porte permise, ou règle éteinte : on laisse passer.
        if (! $user || $user->hasTwoFactor() || $request->is(...self::ALLOWED) || ! $this->settings->twoFactorRequired()) {
            return $next($request);
        }

        $message = 'Vous devez activer la double authentification avant de continuer.';
        // Le téléphone reçoit une réponse courte avec un nom de code qu'il sait lire.
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message, 'code' => 'two_factor_setup_required'], 403);
        }

        // Le site emmène la personne sur sa page Paramètres.
        return redirect()->route('settings.show')->withErrors(['two_factor' => $message]);
    }
}
