<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Affiche l'application dans la langue de la personne. */
class ApplyUserLocale
{
    /** Langue du dernier utilisateur connecté, reprise par les pages publiques (connexion). */
    public const COOKIE = 'pharmacare_locale';

    /** Choisit la langue avant de préparer la page. */
    public function handle(Request $request, Closure $next): Response
    {
        // Le téléphone écrit sa langue dans chaque demande. Il n'utilise pas de cookie.
        if ($request->is('api/*')) {
            App::setLocale($request->header('X-Langue') === 'en' ? 'en' : 'fr');

            return $next($request);
        }

        $supported = config('pharmacare_languages.translated_locales', ['fr']);
        $remembered = $request->cookie(self::COOKIE);
        $locale = $request->user()?->preferred_locale ?? $remembered;
        App::setLocale(in_array($locale, $supported, true)
            ? $locale
            // Personne n'est connecté et rien n'est mémorisé : la langue de départ de l'application.
            : app(\App\Services\AppSettingsService::class)->all()['default_locale']);

        $response = $next($request);

        // Relue après la requête : un changement de langue vient d'être enregistré.
        $current = $request->user()?->preferred_locale;
        if (in_array($current, $supported, true) && $current !== $remembered) {
            $response->headers->setCookie(cookie(self::COOKIE, $current, 60 * 24 * 365));
        }

        return $response;
    }
}
