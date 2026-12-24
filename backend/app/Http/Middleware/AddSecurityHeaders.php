<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Ajoute à chaque page des consignes de sécurité pour le navigateur. */
class AddSecurityHeaders
{
    /** Laisse passer la demande, puis ajoute les consignes à la réponse. */
    public function handle(Request $request, Closure $next): Response
    {
        // Un mot secret, nouveau à chaque page : seuls nos scripts le portent.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');

        if ($policy = $this->contentPolicy($response, $nonce)) {
            $response->headers->set(config('security.csp_report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $policy);
        }

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /** La liste de ce que le navigateur a le droit de charger (CSP). Tout le reste est bloqué. */
    private function contentPolicy(Response $response, string $nonce): ?string
    {
        $type = (string) $response->headers->get('Content-Type');

        // Une réponse de l'API n'est pas une page : elle ne charge rien.
        if (str_contains($type, 'json')) {
            return "default-src 'none'; frame-ancestors 'none'";
        }

        // Un fichier (PDF, image, Excel) n'a pas besoin de cette règle.
        // La page d'erreur détaillée de Laravel non plus : elle n'existe que sur le PC de travail.
        if (! str_contains($type, 'html') || ($response->getStatusCode() >= 500 && config('app.debug'))) {
            return null;
        }

        // « npm run dev » : les scripts viennent alors d'une autre adresse, sur ce PC seulement.
        $dev = Vite::isRunningHot() ? ' '.trim((string) file_get_contents(Vite::hotFile())) : '';

        return implode('; ', [
            "default-src 'self'",
            // Nos fichiers, et les scripts qui portent le mot secret. Jamais un script écrit par un pirate.
            "script-src 'self' 'nonce-{$nonce}'{$dev}",
            // Les pages utilisent encore des styles écrits sur place : un style ne lance aucun programme.
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$dev}",
            "font-src 'self' https://fonts.gstatic.com{$dev}",
            // « blob: » : l'aperçu d'un logo avant l'envoi.
            "img-src 'self' data: blob:{$dev}",
            "connect-src 'self'".($dev === '' ? '' : $dev.' '.str_replace('http', 'ws', trim($dev))),
            "object-src 'none'",
            "base-uri 'self'",
            // Un formulaire ne peut être envoyé qu'à notre site.
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}
