<?php

namespace App\Support;

use App\Http\Middleware\ApplyUserLocale;
use App\Services\AppSettingsService;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** Ce dont une page d'erreur a besoin, sans la base ni la session : elles peuvent être en panne. */
class ErrorPage
{
    /** Reprend la langue gardée par le navigateur : une erreur peut arriver avant que la langue soit choisie. */
    public static function useRememberedLanguage(Request $request): void
    {
        $kept = $request->cookie(ApplyUserLocale::COOKIE);
        if (! is_string($kept)) {
            return;
        }
        if (! in_array($kept, ['fr', 'en'], true)) {
            // L'erreur est arrivée avant l'ouverture des cookies : on ouvre celui-ci.
            try {
                $kept = CookieValuePrefix::remove(Crypt::decryptString($kept));
            } catch (Throwable) {
                return;
            }
        }
        if (in_array($kept, ['fr', 'en'], true)) {
            app()->setLocale($kept);
        }
    }

    /** Vrai si les réglages du site (donc la base) répondent. */
    public static function settingsAnswer(): bool
    {
        try {
            app(AppSettingsService::class)->all();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** La page à rouvrir : celle demandée, sinon celle d'où l'on vient. Jamais un autre site. */
    public static function retryAddress(Request $request): string
    {
        if ($request->isMethod('GET')) {
            return $request->fullUrl();
        }
        $from = (string) $request->headers->get('referer');

        return str_starts_with($from, $request->getSchemeAndHttpHost().'/') ? $from : url('/');
    }
}
