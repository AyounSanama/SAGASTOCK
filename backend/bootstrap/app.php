<?php

use App\Http\Middleware\CleanFormInput;
use App\Http\Middleware\CloseOldSessions;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnforceSagoPlatformBoundary;
use App\Http\Middleware\EnforceV1ModuleAvailability;
use App\Http\Middleware\EnsureIdempotentApiRequest;
use App\Http\Middleware\ApplyUserLocale;
use App\Http\Middleware\EnforceReadOnlyAccount;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnforcePasswordChange;
use App\Http\Middleware\EnforceTwoFactorSetup;
use App\Http\Middleware\ExtendMobileTokenLifetime;
use App\Http\Middleware\AddSecurityHeaders;
use App\Services\DelegatedRightsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddSecurityHeaders::class);
        // En production, le site ne répond qu'à son vrai nom (APP_URL). « localhost » sert au contrôle de santé de Docker.
        $middleware->trustHosts(at: ['^127\.0\.0\.1$', '^localhost$']);
        // Toutes les saisies sont mises au propre avant d'être vérifiées (lot F3).
        $middleware->append(CleanFormInput::class);
        // Un mot de passe est gardé tel qu'il est tapé, espaces compris (comme « password », déjà protégé par Laravel).
        $middleware->trimStrings(except: ['admin_password', 'admin_password_confirmation', 'admin.password', 'admin.password_confirmation']);
        // S-01 / S-04 : compte actif et mot de passe temporaire remplacé, à chaque requête.
        // CloseOldSessions : si le mot de passe change, les autres pages Web ouvertes sont déconnectées.
        $middleware->web(append: [CloseOldSessions::class, EnforceSagoPlatformBoundary::class, EnforceV1ModuleAvailability::class, EnsureAccountIsActive::class, EnforcePasswordChange::class, EnforceTwoFactorSetup::class, ApplyUserLocale::class, EnforceReadOnlyAccount::class]);
        $middleware->api(append: [ApplyUserLocale::class, EnforceSagoPlatformBoundary::class, EnforceV1ModuleAvailability::class, EnsureAccountIsActive::class, EnforcePasswordChange::class, EnforceTwoFactorSetup::class, EnforceReadOnlyAccount::class, ExtendMobileTokenLifetime::class]);
        // Ces deux gardiens doivent savoir QUI demande : ils passent donc après la connexion.
        // Ils passent aussi avant la recherche en base : un refus ne dit pas si la donnée existe.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnforceSagoPlatformBoundary::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnforceV1ModuleAvailability::class);
        $middleware->alias([
            'permission' => EnsurePermission::class,
            'role' => EnsureRole::class,
            'idempotency' => EnsureIdempotentApiRequest::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Deux personnes (ou deux clics) créent le même compte au même instant : une phrase claire, pas une erreur 500.
        $exceptions->map(UniqueConstraintViolationException::class, function (UniqueConstraintViolationException $error): Throwable {
            $detail = (string) $error->getPrevious()?->getMessage();
            foreach (['email' => 'Cette adresse e-mail est déjà utilisée par un autre compte.', 'username' => 'Cet identifiant est déjà utilisé par un autre compte.'] as $field => $message) {
                if (preg_match("/users[._]{$field}/", $detail)) {
                    return ValidationException::withMessages([$field => $message]);
                }
            }

            return $error;
        });
        // Stock bloqué par un inventaire (code 423), sur le site : on revient au formulaire avec la phrase.
        // Le téléphone reçoit la même phrase en JSON : pour lui, rien à changer ici.
        $exceptions->render(function (HttpException $error, Request $request) {
            if ($error->getStatusCode() !== 423 || $request->expectsJson() || $request->is('api/*')) {
                return null;
            }

            return back()->withInput()->withErrors(['stock' => $error->getMessage()]);
        });
        // Refus sans explication : si c'est le chef qui a coupé le droit, on le dit clairement (lot D4).
        $explain = function (Throwable $error): Throwable {
            $refused = $error instanceof AuthorizationException || $error->getStatusCode() === 403;
            if (! $refused || ! in_array($error->getMessage(), ['', 'This action is unauthorized.'], true)) {
                return $error;
            }
            $message = app(DelegatedRightsService::class)->refusalMessage(request());

            return $message ? new HttpException(403, $message) : $error;
        };
        $exceptions->map(HttpException::class, $explain);
        $exceptions->map(AuthorizationException::class, $explain);
    })->create();
