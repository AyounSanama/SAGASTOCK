<?php

namespace App\Providers;

use App\Models\HealthFacility;
use App\Models\Project;
use App\Models\User;
use App\Policies\HealthFacilityPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\UserPolicy;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/** Ce qui se règle au démarrage de l'application. */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Déclarer les services de l'application.
     */
    public function register(): void
    {
        //
    }

    /**
     * Préparer l'application au démarrage.
     */
    public function boot(): void
    {
        // $date->local() : la même heure, dite à l'heure du pays (affichage).
        // On travaille sur une copie : la date d'origine ne change jamais.
        $local = fn () => $this->copy()->setTimezone(LocalTime::zone());
        Carbon::macro('local', $local);
        CarbonImmutable::macro('local', $local);

        // Cherche un texte dans des colonnes. « % » et « _ » sont des jokers pour la base :
        // on les prend ici comme de simples lettres, sinon « % » montrerait toute la liste.
        Builder::macro('whereContains', function (array $columns, string $text) {
            /** @var Builder $this */
            $like = '%'.addcslashes($text, '%_\\').'%';

            return $this->where(function (Builder $any) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $any->orWhereRaw($any->getQuery()->getGrammar()->wrap($any->qualifyColumn($column))." like ? escape '\\'", [$like]);
                }
            });
        });

        // Connexion : toute une FOSA partage le même réseau, donc la limite est large (60 par minute).
        // Elle arrête un robot. Chaque compte a sa propre protection : 5 erreurs, puis bloqué.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(60)->by($request->path().'|'.$request->ip()));

        // Création de comptes : 20 par minute et 200 par heure pour une même personne (lot F2).
        // Le téléphone garde l'envoi en attente et réessaie tout seul.
        RateLimiter::for('accounts', fn (Request $request) => [
            Limit::perMinute(20)->by('m'.$request->user()?->id)->response(self::tooManyAccounts(...)),
            Limit::perHour(200)->by('h'.$request->user()?->id)->response(self::tooManyAccounts(...)),
        ]);

        // AM-172 (niveau 3, lot 4) : règles d'accès communes au Web et à l'API.
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(HealthFacility::class, HealthFacilityPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
    }

    /** Ce qu'on répond quand trop de comptes sont créés d'un coup. */
    private static function tooManyAccounts(Request $request, array $headers): Response
    {
        $message = 'Trop de comptes créés en peu de temps. Attendez une minute, puis réessayez.';

        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => $message], 429, $headers)
            : back()->withInput($request->except(['password', 'password_confirmation']))->withErrors(['form' => $message]);
    }
}
