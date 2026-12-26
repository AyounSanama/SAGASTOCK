<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\ExtendMobileTokenLifetime;
use App\Models\Device;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Services\ApplicationNavigationService;
use App\Services\AppSettingsService;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\LoginGuardService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/** La porte d'entrée : connexion et déconnexion. */
class AuthController extends Controller
{
    public function __construct(
        private LoginGuardService $guard,
        private AuditService $audit,
        private AppSettingsService $settings,
    ) {
    }

    /**
     * Vérifie l’identifiant et le mot de passe, puis donne une clé au téléphone.
     *
     * Adresse : POST /auth/login.
     * Qui : tout le monde, avant d’être connecté.
     * Téléphone : page « Connexion », bouton « Se connecter ».
     * Site : même contrôle sur la page « Connexion ».
     * Change : une clé d’entrée (jeton) est donnée à ce téléphone pour 30 jours. L’entrée est notée au journal.
     * Protection : 5 erreurs bloquent le compte, jusqu’à ce qu’un responsable le débloque. 60 essais par minute
     *   pour un même réseau, contre les robots. Le même message sort si le nom ou le
     *   mot de passe est faux. Code en plus si la double authentification est allumée. Un appareil révoqué ne
     *   rentre plus.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['nullable', 'string', 'max:190'],
            'email' => ['nullable', 'string', 'max:190'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
            'device_id' => ['required', 'uuid'],
            'platform' => ['required', 'in:android,ios'],
            // Le code de la double authentification, demandé seulement si elle est allumée.
            'two_factor_code' => ['nullable', 'string', 'max:20'],
        ]);
        $login = $data['login'] ?? $data['email'] ?? null;
        if (! $login) {
            throw ValidationException::withMessages(['login' => ['Adresse e-mail ou identifiant requis.']]);
        }
        $user = User::where('email', mb_strtolower(trim($login)))
            ->orWhere('username', mb_strtolower(trim($login)))
            ->first();
        if ($user && $this->guard->isLocked($user)) {
            throw ValidationException::withMessages(['login' => [LoginGuardService::LOCKED_MESSAGE]]);
        }
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            if ($user) {
                $locked = $this->guard->recordFailure($user);
                $this->audit->record($request, 'auth.login_failed', $user);
                // La cinquième erreur : on dit tout de suite que le compte est bloqué.
                if ($locked) {
                    throw ValidationException::withMessages(['login' => [LoginGuardService::LOCKED_MESSAGE]]);
                }
            } else {
                // Personne ne porte ce nom. On ne recopie pas ce qui a été tapé : c'est parfois un mot de passe.
                $this->audit->record($request, 'auth.unknown_login', null);
            }
            throw ValidationException::withMessages(['login' => ['Identifiants incorrects.']]);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['login' => ['Ce compte est désactivé.']]);
        }
        if ($user->organization_id && ! $user->organization()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['login' => ['L’organisation rattachée à ce compte est désactivée.']]);
        }
        if ($reason = EnsureAccountIsActive::blockingReason($user)) {
            throw ValidationException::withMessages(['login' => [$reason]]);
        }
        $knownDevice = Device::where('fingerprint', $data['device_id'])->first();
        if ($knownDevice?->revoked_at) {
            throw ValidationException::withMessages(['device_id' => ['Cet appareil a été révoqué. Contactez un administrateur.']]);
        }
        // Deuxième porte : le mot de passe est bon, il faut aussi le code du téléphone.
        if ($user->hasTwoFactor()) {
            if (blank($data['two_factor_code'] ?? null)) {
                return response()->json(
                    [
                        'message' => 'Saisissez le code de votre application d’authentification.',
                        'code' => 'two_factor_required',
                    ],
                    403,
                );
            }
            if (! $this->guard->codeIsValid($user, $data['two_factor_code'])) {
                $this->audit->record($request, 'auth.two_factor_failed', $user);
                throw ValidationException::withMessages(['two_factor_code' => [$this->guard->isLocked($user) ? LoginGuardService::LOCKED_MESSAGE : 'Code incorrect ou déjà utilisé.']]);
            }
        }
        // Un appareil ne doit jamais conserver simultanément les jetons de
        // deux identités. Le nom du jeton est l'empreinte stable du terminal.
        PersonalAccessToken::where('name', $data['device_id'])->delete();
        Device::where('fingerprint', $data['device_id'])
            ->where('user_id', '!=', $user->id)
            ->delete();
        Device::updateOrCreate(
            ['fingerprint' => $data['device_id']],
            [
                'id' => $data['device_id'],
                'user_id' => $user->id,
                'name' => $data['device_name'],
                'platform' => $data['platform'],
                'last_seen_at' => now(),
                'revoked_at' => null,
            ],
        );
        $this->guard->recordSuccess($user);
        $this->audit->record($request, 'auth.login', $user);
        $payload = $this->userPayload($user);

        return response()->json([
            'token' => $user->createToken(
                $data['device_id'],
                ['*'],
                now()->addDays(ExtendMobileTokenLifetime::LIFETIME_DAYS),
            )->plainTextToken,
            'user' => $payload,
            'role' => strtoupper((string) $payload['role']),
            'permissions' => $payload['permissions'],
            'scope' => $payload['access_scope'],
        ]);
    }

    /**
     * Rend les informations de la personne connectée.
     *
     * Adresse : GET /auth/me.
     * Qui : toute personne connectée.
     * Téléphone : appelée toute seule à l’ouverture, pour remettre à jour la fiche.
     * Site : pas besoin : le site connaît déjà la personne.
     * Change : rien, on lit seulement.
     * Protection : chacun ne touche qu’à son propre compte.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    /**
     * Change la langue de la personne.
     *
     * Adresse : PUT /auth/locale.
     * Qui : toute personne connectée.
     * Téléphone : page « Paramètres », choix de la langue.
     * Site : menu du haut et page « Paramètres ».
     * Change : la langue de la personne, sur le site et sur le téléphone.
     * Protection : seulement les langues prévues. Chacun ne touche qu’à son propre compte.
     */
    public function updateLocale(Request $request): JsonResponse
    {
        $supported = config('pharmacare_languages.translated_locales', ['fr']);
        $data = $request->validate([
            'preferred_locale' => ['required', 'string', Rule::in($supported)],
        ]);
        $request->user()->update($data);

        return response()->json(['user' => $this->userPayload($request->user()->refresh())]);
    }

    /**
     * Déconnecte ce téléphone : sa clé ne marche plus.
     *
     * Adresse : POST /auth/logout.
     * Qui : toute personne connectée.
     * Téléphone : page « Profil », bouton « Se déconnecter ».
     * Site : bouton « Se déconnecter ».
     * Change : la clé de ce téléphone est détruite. La sortie est notée au journal.
     * Protection : seule la clé de ce téléphone est coupée.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->audit->record($request, 'auth.logout', $request->user());
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    /** Prépare la fiche envoyée au téléphone : rôle, droits et menu. */
    private function userPayload(User $user): array
    {
        $governance = app(GovernanceService::class);
        $navigation = app(ApplicationNavigationService::class);
        $scopes = app(UserScopeService::class);
        $site = Site::with(['healthFacility.projects', 'healthFacility.mission.country'])
            ->whereIn('id', $scopes->directSiteIds($user))
            ->first();
        $facility = $site?->healthFacility;
        $mission = Mission::with('country')
            ->withCount('projects')
            ->whereIn('id', $scopes->coordinationMissionIds($user))
            ->first();
        $project = Project::with([
            'organization:id,code,name',
            'mission.country:id,iso2,name',
            'donors:id,code,name',
            'programs:id,code,name',
        ])->whereIn('id', $scopes->directProjectIds($user))->first();
        $project ??= $facility?->projects()->with([
            'organization:id,code,name', 'mission.country:id,iso2,name',
            'donors:id,code,name', 'programs:id,code,name',
        ])->first();
        $mission ??= $project?->mission()->with('country')->withCount('projects')->first()
            ?? $facility?->mission()->with('country')->withCount('projects')->first();
        // Sans organisation sur le compte, on prend celle de sa coordination.
        $organization = ($user->organization_id ? $user->organization() : $mission?->organization())
            ?->with(['countries' => fn ($query) => $query
                ->where('countries.is_active', true)
                ->orderBy('countries.name')])
            ->first();

        return [
            'id' => $user->uuid,
            'name' => $user->name,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $user->address,
            'preferred_locale' => $user->preferred_locale ?: 'fr',
            'organization_id' => $organization?->id,
            'organization' => $organization ? [
                'id' => $organization->id,
                'code' => $organization->code,
                'name' => $organization->name,
                'is_active' => $organization->is_active,
                'geographic_access_type' => $organization->geographic_access_type,
                'countries' => $organization->countries->map(fn ($country) => [
                    'id' => $country->id,
                    'iso2' => $country->iso2,
                    'name' => $country->name,
                ])->values()->all(),
            ] : null,
            'mission_id' => $mission?->id,
            'country_id' => $mission?->country_id,
            'coordination' => $mission ? [
                'id' => $mission->id,
                'code' => $mission->code,
                'name' => $mission->name,
                'is_active' => $mission->is_active,
                'starts_on' => $mission->starts_on?->toDateString(),
                'ends_on' => $mission->ends_on?->toDateString(),
                'country' => $mission->country ? [
                    'id' => $mission->country->id,
                    'iso2' => $mission->country->iso2,
                    'name' => $mission->country->name,
                ] : null,
                'projects_count' => $mission->projects_count,
                'health_facilities_count' => HealthFacility::where('mission_id', $mission->id)->count(),
            ] : null,
            'project_id' => $project?->id,
            'project' => $project,
            'facility_id' => $facility?->id,
            'facility' => $facility?->only([
                'id',
                'organization_id',
                'mission_id',
                'code',
                'name',
                'facility_type',
                'care_level',
                'locality',
                'is_active',
            ]),
            'site_id' => $site?->id,
            'site' => $site?->only([
                'id',
                'organization_id',
                'health_facility_id',
                'code',
                'name',
                'site_type',
                'location',
                'is_active',
            ]),
            'roles' => $user->roles()->pluck('code')->all(),
            'role' => $governance->roleCode($user),
            'dashboard' => $governance->dashboard($user),
            'permissions' => $navigation->permissions($user)->all(),
            'scopes' => $user->roles()->get()->map(fn ($role) => [
                'role' => $governance->canonicalCode($role->code),
                'type' => $role->pivot->scope_type,
                'id' => $role->pivot->scope_id,
            ])->values()->all(),
            'access_scope' => $navigation->scope($user),
            'navigation' => $navigation->mobileItems($user),
            'must_change_password' => $user->must_change_password,
            // L'apparence à montrer, et l'état de la double authentification.
            'theme_preference' => $this->settings->themeFor($user),
            'two_factor_enabled' => $user->hasTwoFactor(),
            'two_factor_setup_required' => ! $user->hasTwoFactor() && $this->settings->twoFactorRequired(),
            'read_only' => (bool) $user->read_only,
        ];
    }
}
