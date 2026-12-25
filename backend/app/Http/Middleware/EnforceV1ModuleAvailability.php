<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\ResolvesAuthenticatedUser;
use App\Services\GovernanceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ferme les modules qui ne font pas partie de la version 1. */
class EnforceV1ModuleAvailability
{
    use ResolvesAuthenticatedUser;

    /** Vrai si la page « Produits » du site est fermée à ce rôle (la FOSA). */
    public static function hidesProductsPage(?string $role): bool
    {
        return in_array($role, [GovernanceService::SITE_ADMIN, GovernanceService::SITE_USER], true);
    }

    /** Laisse passer les modules ouverts, refuse les autres. */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->authenticatedUser($request);
        if (! $user) return $next($request);

        $role = app(GovernanceService::class)->roleCode($user);
        $path = trim($request->path(), '/');

        // Fonctions masquées en V1 pour tous les rôles (code conservé).
        if (! config('pharmacare_v1.features.clinical_validation')
            && preg_match('#^(?:api/v1/)?organizations/[^/]+/prescriptions/[^/]+/validate$#', $path)) {
            return $this->refuse($request);
        }

        // Les kits : masqués pour tout le monde (porteur, 26/12/2026). La page et ses adresses sont fermées.
        if (! config('pharmacare_v1.features.kits') && $this->isKitsPath($request, $path)) {
            return $this->refuse($request);
        }

        // FOSA : menu « Produits » masqué (P-07). L'API catalogue reste ouverte :
        // le mobile en a besoin pour la dispensation, les entrées et l'inventaire.
        if ($path === 'products' && self::hidesProductsPage($role)) {
            return $this->refuse($request);
        }

        if (! in_array($role, [GovernanceService::COORDINATION_ADMIN, GovernanceService::PROJECT_ADMIN], true)) {
            return $next($request);
        }

        // Admin Projet : catalogue en consultation seule (codification réservée à la Coordination).
        if ($role === GovernanceService::PROJECT_ADMIN && ! $request->isMethodSafe()
            && preg_match('#^(?:api/v1/)?organizations/[^/]+/catalog/(?:products|references)(?:/|$)#', $path)) {
            return $this->refuse($request);
        }

        // Admin Projet et Coordination, inventaires : ils lisent, valident ou refusent seulement.
        // Créer, démarrer, compter et soumettre restent à la FOSA (22 et 24/12/2026).
        if (! $request->isMethodSafe()
            && preg_match('#^(?:api/v1/)?organizations/[^/]+/inventories(?:/|$)#', $path)
            && ! preg_match('#/inventories/[^/]+/validate$#', $path)) {
            return $this->refuse($request);
        }

        if ($this->isInfrastructurePath($path) || $this->isAllowed($request, $role, $path)) return $next($request);

        return $this->refuse($request);
    }

    /** Vrai si l’adresse sert aux kits : leur page, ou un de leurs boutons. */
    private function isKitsPath(Request $request, string $path): bool
    {
        if ($path === 'kits' || preg_match('#^(?:api/v1/)?organizations/[^/]+/catalog/kits(?:/|$)#', $path)) {
            return true;
        }

        return $request->query('section') === 'kits' && preg_match('#^organizations/[^/]+/catalog$#', $path) === 1;
    }

    /** Répond que ce module n’est pas encore ouvert. */
    private function refuse(Request $request): Response
    {
        $message = 'Cette page n’est pas ouverte pour votre compte.';
        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => $message, 'code' => 'module_not_available_v1'], 403)
            : response()->view('errors.403', ['message' => $message], 403);
    }

    /** Dit si cette adresse est ouverte dans la version 1. */
    private function isAllowed(Request $request, string $role, string $path): bool
    {
        if (str_starts_with($path, 'api/')) {
            // Comptes créés depuis « Ma Coordination » (mobile) : rôles
            // proposés et création seule, sans le module Utilisateurs.
            if ($role === GovernanceService::COORDINATION_ADMIN
                && (($path === 'api/v1/users' && $request->isMethod('post'))
                    || ($path === 'api/v1/assignable-roles' && $request->isMethodSafe()))) {
                return true;
            }

            return collect(config("pharmacare_v1.api_patterns.$role", []))->contains(fn ($pattern) => preg_match($pattern, $path) === 1);
        }

        if ($role === GovernanceService::COORDINATION_ADMIN
            && preg_match('#^organizations/[^/]+/missions(?:/|$)#', $path)) {
            return true;
        }
        if ($role === GovernanceService::COORDINATION_ADMIN && preg_match('#^organizations/[^/]+/projects(?:/|$)#', $path)) return true;
        // Comptes créés depuis « Ma Coordination » : création seule, sans
        // ouvrir le module Utilisateurs (absent du menu V1 de la Coordination).
        if ($role === GovernanceService::COORDINATION_ADMIN && $path === 'users' && $request->isMethod('post')) return true;
        if (preg_match('#^organizations/[^/]+/catalog$#', $path)) {
            $section = $request->query('section', 'lists');

            return $section === 'lists' || ($section === 'kits' && $role === GovernanceService::COORDINATION_ADMIN);
        }
        // Les kits sont ouverts à la Coordination (porteur, 24/12/2026).
        if ($role === GovernanceService::COORDINATION_ADMIN && ($path === 'kits' || preg_match('#^organizations/[^/]+/catalog/kits(?:/|$)#', $path))) return true;
        if (preg_match('#^organizations/[^/]+/catalog/lists(?:/|$)#', $path)) return true;
        if (preg_match('#^organizations/[^/]+/catalog(?:/|$)#', $path)) return false;
        // Les adresses longues permises à ce rôle (liste dans config/pharmacare_v1.php).
        if (collect(config("pharmacare_v1.web_patterns.$role", []))->contains(fn ($pattern) => preg_match($pattern, $path) === 1)) return true;
        $root = explode('/', $path)[0] ?? '';
        return in_array($root, config("pharmacare_v1.web_paths.$role", []), true);
    }

    /** Les adresses toujours ouvertes : connexion, mot de passe oublié… */
    private function isInfrastructurePath(string $path): bool
    {
        return $path === '' || preg_match('#^(?:login|logout|forgot-password|reset-password|change-password|up|sanctum)(?:/|$)#', $path) === 1;
    }
}
