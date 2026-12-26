<?php

namespace App\Http\Controllers\Web;

use App\Services\AccountCountryService;
use App\Support\AccountFields;
use App\Http\Controllers\Concerns\ParsesUserScope;
use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\Permission;
use App\Models\User;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\LoginGuardService;
use App\Services\UserScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Support\PasswordPolicy;
use Illuminate\View\View;

/** La porte d'entrée : connexion et déconnexion. */
class AuthController extends Controller
{
    use ParsesUserScope;
    public function __construct(
        private AuditService $audit,
        private UserScopeService $scopes,
        private GovernanceService $governance,
        private AccountCountryService $countries,
        private LoginGuardService $guard,
    ) {}

    /** Montre la page de connexion. */
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route($this->governance->landingRoute(Auth::user()));
        }

        return view('auth.login');
    }

    /** Vérifie l’identifiant et le mot de passe, puis ouvre la session. */
    public function store(Request $request): RedirectResponse
    {
        $this->clearAuthenticatedSession($request);

        $data = $request->validate(['login' => ['required', 'string', 'max:190'], 'password' => ['required']]);
        $user = User::where('email', mb_strtolower(trim($data['login'])))->orWhere('username', mb_strtolower(trim($data['login'])))->first();
        if ($user && $this->guard->isLocked($user)) {
            return back()->withErrors(['login' => LoginGuardService::LOCKED_MESSAGE])->onlyInput('login');
        }
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            if ($user) {
                $locked = $this->guard->recordFailure($user);
                $this->audit->record($request, 'auth.login_failed', $user);
                // La cinquième erreur : on dit tout de suite que le compte est bloqué.
                if ($locked) {
                    return back()->withErrors(['login' => LoginGuardService::LOCKED_MESSAGE])->onlyInput('login');
                }
            } else {
                // Personne ne porte ce nom. On ne recopie pas ce qui a été tapé : c'est parfois un mot de passe.
                $this->audit->record($request, 'auth.unknown_login', null);
            }

            return back()->withErrors(['login' => 'Identifiants incorrects.'])->onlyInput('login');
        }
        if (! $user->is_active) {
            return back()->withErrors(['login' => 'Ce compte est désactivé.'])->onlyInput('login');
        }
        if ($user->organization_id && ! $user->organization()->where('is_active', true)->exists()) {
            return back()->withErrors(['login' => 'L’organisation rattachée à ce compte est désactivée.'])->onlyInput('login');
        }
        if ($reason = \App\Http\Middleware\EnsureAccountIsActive::blockingReason($user)) {
            return back()->withErrors(['login' => $reason])->onlyInput('login');
        }
        // Cette personne a une deuxième porte : on lui demande le code de son téléphone.
        if ($user->hasTwoFactor()) {
            // On change le numéro de la visite, puis on garde un petit papier : « mot de passe déjà vérifié ».
            $request->session()->regenerate();
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'user_id' => $user->id, 'remember' => $request->boolean('remember'),
                'password' => hash('sha256', $user->password), 'at' => now()->getTimestamp(),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        return $this->enter($request, $user, $request->boolean('remember'));
    }

    /** La personne a passé tous les contrôles : on ouvre sa visite et on l'emmène sur sa page. */
    public function enter(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::login($user, $remember);
        $this->guard->recordSuccess($user);
        $request->session()->regenerate();
        $this->audit->record($request, 'auth.login', $user);

        if (Auth::user()->must_change_password) {
            return redirect()->route('profile.show')
                ->with('status', 'Vous devez remplacer le mot de passe temporaire.');
        }

        // Ne pas réutiliser une ancienne URL « intended » (par exemple le
        // profil du compte précédent) pour l'Admin Coordination.
        if ($this->governance->roleCode(Auth::user()) === GovernanceService::COORDINATION_ADMIN) {
            return redirect()->route($this->governance->landingRoute(Auth::user()));
        }

        return redirect()->intended(route($this->governance->landingRoute(Auth::user())));
    }

    /** Déconnecte la personne. */
    public function destroy(Request $request): RedirectResponse
    {
        $this->clearAuthenticatedSession($request);
        if ($request->user()) {
            $this->audit->record($request, 'auth.logout', $request->user());
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    /** Montre la liste des comptes que la personne peut voir. */
    public function dashboard(Request $request): View
    {
        $this->authorizeUsers('users.view');

        return view('dashboard.index', [
            'users' => $this->scopes->users(Auth::user(), User::with('roles'))
                ->when($request->string('search')->toString(), fn ($query, $search) => $query
                    ->whereContains(['name', 'email', 'phone'], $search))
                ->when($request->filled('role_id'), fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereKey($request->integer('role_id'))))
                ->when($request->get('status') === 'active', fn ($query) => $query->where('is_active', true))
                ->when($request->get('status') === 'inactive', fn ($query) => $query->where('is_active', false))
                ->orderBy('name')->paginate(20)->withQueryString(),
            'roles' => $this->scopes->roles(Auth::user())->orderBy('name')->get(),
            'organizations' => $this->scopes->organizations(Auth::user())->orderBy('name')->get(['id', 'name']),
            'projects' => $this->scopes->projects(Auth::user())->with('organization:id,name')->orderBy('name')->get(['id', 'organization_id', 'name']),
        ]);
    }

    /** Ouvre la page pour créer un compte. */
    public function createUser(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()->hasPermission('users.manage')
                || $request->user()->hasPermission('users.create_site_admin'),
            403,
        );
        // On met la saisie au propre, puis on la vérifie (mêmes règles que le téléphone).
        $scope = explode(':', (string) $request->string('scope'), 2);
        AccountFields::prepare($request, $request->filled('mission_id')
            ? $this->countries->forScope('mission', $request->input('mission_id'))
            : $this->countries->forScope($scope[0], $scope[1] ?? null));
        $data = $request->validate([
            'first_name' => AccountFields::name(),
            'last_name' => AccountFields::name(),
            'username' => AccountFields::username(),
            'email' => AccountFields::email(),
            'phone' => AccountFields::phone(),
            'address' => AccountFields::address(),
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'scope' => ['nullable', 'string', 'max:100'],
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
            'mission_id' => ['nullable', 'uuid', 'exists:missions,id'],
            'project_id' => ['nullable', 'uuid', 'exists:projects,id'],
            'health_facility_id' => ['nullable', 'uuid', 'exists:health_facilities,id'],
            'dispensing_site_id' => ['nullable', 'uuid', 'exists:sites,id'],
            // Depuis la page des projets, on choisit toujours le mot de passe : sinon personne ne le connaîtrait.
            'password' => [Rule::requiredIf($request->input('form_context') === 'project-admin-sheet'), 'nullable', 'confirmed', PasswordPolicy::rule()],
            'must_change_password' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
            'form_context' => ['nullable', 'string', 'max:80'],
        ]);
        $role = $this->scopes->assignableRoles($request->user())->findOrFail($data['role_id']);
        $roleCode = $this->governance->canonicalCode($role->code);
        $organization = null;
        if ($roleCode === GovernanceService::COORDINATION_ADMIN) {
            $request->validate(['organization_id' => ['required'], 'mission_id' => ['required']]);
            $organization = $this->scopes->organizations($request->user())
                ->findOrFail($data['organization_id']);
            $mission = Mission::whereKey($data['mission_id'])->where('organization_id', $organization->id)->firstOrFail();
            [$scopeType, $scopeId] = ['mission', $mission->id];
        } elseif (in_array($roleCode, [GovernanceService::PROJECT_ADMIN, GovernanceService::SITE_ADMIN], true)
            || ($roleCode === GovernanceService::SITE_USER && $this->governance->roleCode($request->user()) === GovernanceService::PROJECT_ADMIN)) {
            $facilityRole = $roleCode !== GovernanceService::PROJECT_ADMIN;
            $request->validate([
                'organization_id' => ['required'], 'mission_id' => ['required'], 'project_id' => ['required'],
                'health_facility_id' => [Rule::requiredIf($facilityRole)],
            ]);
            $organization = $this->scopes->organizations($request->user())->findOrFail($data['organization_id']);
            $mission = Mission::whereKey($data['mission_id'])->where('organization_id', $organization->id)->firstOrFail();
            $project = $this->scopes->projects($request->user())->whereKey($data['project_id'])
                ->where('organization_id', $organization->id)->where('mission_id', $mission->id)->firstOrFail();
            if ($roleCode === GovernanceService::PROJECT_ADMIN) {
                [$scopeType, $scopeId] = ['project', $project->id];
            } else {
                $facility = $this->scopes->facilities($request->user())->whereKey($data['health_facility_id'])
                    ->whereHas('projects', fn ($query) => $query->whereKey($project->id))->firstOrFail();
                // DEC-05 : site principal invisible quand aucun site n'est choisi.
                $site = empty($data['dispensing_site_id'])
                    ? app(\App\Services\HealthFacilityConfigurationService::class)->ensurePrimarySite($facility)
                    : $this->scopes->sites($request->user())->whereKey($data['dispensing_site_id'])->where('health_facility_id', $facility->id)->firstOrFail();
                $this->governance->assertFacilityOpenForAccounts($site->id);
                [$scopeType, $scopeId] = ['site', $site->id];
            }
        } else {
            $request->validate(['scope' => ['required', 'string', 'max:100']]);
            [$scopeType, $scopeId] = $this->parseScope($data['scope']);
            abort_unless($this->scopes->allowsScope($request->user(), $scopeType, $scopeId), 403);
        }
        abort_unless($this->governance->canAssign($request->user(), $role, $scopeType, $scopeId), 403);
        $password = empty($data['password']) ? Str::password(16, symbols: true) : $data['password'];
        $user = User::create([
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            ...AccountFields::addressChange($data),
            'organization_id' => $organization?->id,
            'password' => $password,
            'is_active' => $request->boolean('is_active', true),
            // Quelqu'un d'autre connaît ce mot de passe : la personne le change toujours à sa première connexion.
            'must_change_password' => true,
            'read_only' => $this->governance->createsReadOnlyAccount($request->user(), $role),
        ]);
        $user->roles()->sync([$data['role_id'] => ['scope_type' => $scopeType, 'scope_id' => $scopeId]]);
        if ($this->governance->roleCode($request->user()) === GovernanceService::SITE_ADMIN) {
            $allowed = Permission::whereIn('code', GovernanceService::SITE_DELEGABLE_PERMISSIONS)
                ->whereIn('id', $data['permission_ids'] ?? [])->pluck('id');
            abort_unless($allowed->count() === count(array_unique($data['permission_ids'] ?? [])), 403);
            $user->directPermissions()->sync($allowed);
        } else {
            abort_unless(empty($data['permission_ids']), 403);
        }
        $this->audit->record($request, 'user.created', $user, [], [
            'name' => $user->name,
            'email' => $user->email,
            'role_id' => $data['role_id'],
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
        ]);
        // Compte créé depuis la page des projets : on y revient, le nom est écrit sur la ligne du projet.
        if (($data['form_context'] ?? null) === 'project-admin-sheet' && $roleCode === GovernanceService::PROJECT_ADMIN) {
            return redirect()->route('modules.projects')
                ->with('status', "L’Admin Projet {$user->name} a été créé et rattaché au projet « {$project->name} ».");
        }
        $response = ($data['form_context'] ?? null) === 'mission-project-admin' && isset($mission)
            ? redirect()->route('organizations.missions.show', [$organization, $mission])
                ->with('status', "L’administrateur projet {$user->name} a été créé et affecté avec succès.")
            : redirect()->route('users.index')->with('success', "L’utilisateur {$user->name} a été créé avec succès.");

        return $response;
    }

    /** Donne un mot de passe provisoire à un compte. */
    public function resetUserPassword(Request $request, User $user): RedirectResponse
    {
        // Même règle que l'API : « users.manage » ou le droit délégué de l'Admin Projet.
        abort_unless($request->user()->hasPermission('users.manage') || $request->user()->hasPermission('users.update_site_admin'), 403);
        Gate::authorize('resetPassword', $user);
        // La personne choisit elle-même son nouveau mot de passe, par e-mail
        // (décision du porteur, 22/12/2026).
        $result = app(\App\Services\ManagedPasswordReset::class)->reset($user);
        $this->audit->record($request, 'user.password_reset', $user);

        return $result === \App\Services\ManagedPasswordReset::MAILED
            ? back()->with('success', "Mot de passe réinitialisé. {$user->name} a reçu un e-mail pour choisir son nouveau mot de passe.")
            : back()->with('error', "Mot de passe réinitialisé, mais l’e-mail n’a pas pu partir. {$user->name} devra utiliser « Mot de passe oublié » sur la page de connexion.");
    }

    /** La personne a perdu son téléphone : l'administrateur retire sa deuxième clé, elle pourra en refaire une. */
    public function resetTwoFactor(Request $request, User $user, \App\Services\TwoFactorService $twoFactor): RedirectResponse
    {
        $this->authorizeUsers('users.manage');
        Gate::authorize('resetPassword', $user);
        // Pour soi-même, on passe par ses Paramètres, qui demandent le mot de passe et un code.
        abort_if($request->user()->is($user), 422, 'Utilisez vos Paramètres pour votre propre compte.');
        $twoFactor->disable($user);
        $this->audit->record($request, 'two_factor.reset', $user);

        return back()->with('success', 'Double authentification retirée. L’utilisateur pourra la réactiver dans ses Paramètres.');
    }

    /** Refuse si la personne n’a pas le droit demandé. */
    private function authorizeUsers(string $permission): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->hasPermission($permission), 403);
    }

    /** Efface tout ce que la session gardait de la personne. */
    private function clearAuthenticatedSession(Request $request): void
    {
        $keys = [
            'access_token',
            'refresh_token',
            'currentUser',
            'role',
            'permissions',
            'scope',
            'organizationId',
            'missionId',
            'projectId',
            'siteId',
            'visibleModules',
            'lastRoute',
            'dashboardState',
            'configurationState',
            'workflowSteps',
            'formCache',
            'listCache',
            'activeProvider',
            'activeBlock',
            'temporarySession',
        ];

        foreach ($keys as $key) {
            $request->session()->forget($key);
        }

        $request->session()->forget('_previous');
        $request->session()->forget('_flash');
    }
}
