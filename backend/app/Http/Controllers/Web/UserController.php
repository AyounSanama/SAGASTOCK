<?php

namespace App\Http\Controllers\Web;

use App\Services\AccountCountryService;
use App\Support\AccountFields;
use App\Http\Controllers\Concerns\ParsesUserScope;
use App\Http\Controllers\Controller;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\UserScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Les comptes des personnes. */
class UserController extends Controller
{
    use ParsesUserScope;
    public function __construct(private AuditService $audit, private UserScopeService $scopes, private AccountCountryService $countries) {}

    /** Montre les comptes. */
    public function index(Request $request): View
    {
        $this->allow('users.view');
        $canManage = Auth::user()->hasPermission('users.manage');
        $canCreate = $canManage || Auth::user()->hasPermission('users.create_site_admin');

        return view('dashboard.index', [
            'users' => $this->scopes->users(Auth::user(), User::with('roles'))
                ->when($request->string('search')->toString(), fn ($query, $search) => $query
                    ->whereContains(['name', 'email', 'phone'], $search))
                ->when($request->filled('role_id'), fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereKey($request->integer('role_id'))))
                ->when($request->get('status') === 'active', fn ($query) => $query->where('is_active', true))
                ->when($request->get('status') === 'inactive', fn ($query) => $query->where('is_active', false))
                ->orderBy('name')->paginate(20)->withQueryString(),
            // L'Admin Projet ne voit que son équipe : on ne lui propose pas les rôles au-dessus.
            'roles' => $this->scopes->roles(Auth::user())->orderBy('name')->get()
                ->when(app(GovernanceService::class)->roleCode(Auth::user()) === GovernanceService::PROJECT_ADMIN, fn ($roles) => $roles
                    ->whereIn('code', [GovernanceService::PROJECT_ADMIN, GovernanceService::SITE_ADMIN, GovernanceService::SITE_USER])),
            'canCreateUsers' => $canCreate,
            'assignableRoles' => $canCreate ? $this->scopes->assignableRoles(Auth::user())->orderBy('name')->get() : collect(),
            'organizations' => $canCreate ? $this->scopes->organizations(Auth::user())->orderBy('name')->get(['id', 'name']) : collect(),
            'missions' => $canCreate ? Mission::whereIn('organization_id', $this->scopes->organizationIds(Auth::user()))->orderBy('name')->get(['id', 'organization_id', 'name']) : collect(),
            'projects' => $canCreate ? $this->scopes->projects(Auth::user())->with('organization:id,name')->orderBy('name')->get(['id', 'organization_id', 'mission_id', 'name']) : collect(),
            'facilities' => $canCreate ? $this->scopes->facilities(Auth::user())->with(['organization:id,name', 'projects:id'])->orderBy('name')->get(['id', 'organization_id', 'mission_id', 'name']) : collect(),
            'sites' => $canCreate ? $this->scopes->sites(Auth::user())->with('healthFacility:id,name')->orderBy('name')->get(['id', 'health_facility_id', 'name']) : collect(),
            'delegablePermissions' => $canCreate ? $this->delegablePermissions(Auth::user()) : collect(),
            'userFormContext' => $canCreate ? $this->userFormContext(Auth::user()) : [],
        ]);
    }

    /**
     * L'ancienne page « Créer un compte » n'est plus utilisée :
     * on renvoie vers la liste des utilisateurs, fenêtre de création ouverte.
     */
    public function create(): RedirectResponse
    {
        abort_unless($this->canCreateUsers(Auth::user()), 403);

        return redirect()->route('users.index', ['create' => 1]);
    }

    /** Montre ce qui est rangé aux archives. */
    public function archived(Request $request): View
    {
        $this->allow('users.view');
        $users = $this->scopes->users(Auth::user(), User::onlyTrashed()->with('roles'))
            ->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'email', 'username'], $search))
            ->latest('deleted_at')->paginate(20)->withQueryString();

        return view('users.archived', compact('users'));
    }

    /** Montre une fiche rangée aux archives. */
    public function showArchived(string $user): View
    {
        $this->allow('users.view');
        $managedUser = $this->scopes->users(Auth::user(), User::onlyTrashed()->with(['roles.permissions', 'devices']))->findOrFail($user);

        return view('users.archived-show', compact('managedUser'));
    }

    /** Ressort l’élément des archives. */
    public function restore(Request $request, string $user): RedirectResponse
    {
        // Les droits sont vérifiés par la règle commune (UserPolicy), comme sur le téléphone.
        $managedUser = $this->scopes->users($request->user(), User::onlyTrashed())->findOrFail($user);
        Gate::authorize('restore', $managedUser);
        $archivedAt = $managedUser->deleted_at?->toISOString();
        $managedUser->restore();
        $managedUser->update(['is_active' => true]);
        $this->audit->record($request, 'user.restored', $managedUser, ['deleted_at' => $archivedAt], ['is_active' => true]);

        return redirect()->route('users.index')->with('success', "L’utilisateur {$managedUser->name} a été restauré.");
    }

    /** Montre les comptes. */
    public function show(User $user): View
    {
        $this->allow('users.view');
        Gate::authorize('view', $user);

        return view('users.show', ['managedUser' => $user->load(['roles.permissions', 'devices'])]);
    }

    /** Ouvre la page pour modifier un compte. */
    public function edit(User $user): View
    {
        Gate::authorize('update', $user);

        return view('users.edit', [
            'canChangeRole' => $this->canChangeRole(Auth::user()),
            'expectedScope' => $this->expectedScope(Auth::user()),
            'delegablePermissions' => $this->delegablePermissions(Auth::user()),
            'managedUser' => $user->load('roles'),
            'roles' => $this->scopes->assignableRoles(Auth::user())->orderBy('name')->get(),
            'organizations' => $this->scopes->organizations(Auth::user())->orderBy('name')->get(['id', 'name']),
            'missions' => Mission::whereIn('organization_id', $this->scopes->organizationIds(Auth::user()))->orderBy('name')->get(['id', 'organization_id', 'name']),
            'projects' => $this->scopes->projects(Auth::user())->with('organization:id,name')->orderBy('name')->get(['id', 'organization_id', 'name']),
            'facilities' => $this->scopes->facilities(Auth::user())->with('organization:id,name')->orderBy('name')->get(['id', 'organization_id', 'name']),
            'sites' => $this->scopes->sites(Auth::user())->with('healthFacility:id,name')->orderBy('name')->get(['id', 'health_facility_id', 'name']),
        ]);
    }

    /** Le type d’endroit à choisir selon la personne qui crée. */
    private function expectedScope(User $actor): ?string
    {
        return match (app(GovernanceService::class)->assignableCode($actor)) {
            GovernanceService::COORDINATION_ADMIN => 'mission',
            GovernanceService::PROJECT_ADMIN => 'project',
            GovernanceService::SITE_ADMIN, GovernanceService::SITE_USER => 'site',
            default => null,
        };
    }

    /** Les droits en plus que la personne peut donner. */
    private function delegablePermissions(User $actor)
    {
        return app(GovernanceService::class)->roleCode($actor) === GovernanceService::SITE_ADMIN
            ? Permission::whereIn('code', GovernanceService::SITE_DELEGABLE_PERMISSIONS)->orderBy('name')->get()
            : collect();
    }

    /** Dit si la personne peut créer des comptes. */
    private function canCreateUsers(User $actor): bool
    {
        return $actor->hasPermission('users.manage')
            || $actor->hasPermission('users.create_site_admin');
    }

    /** Prépare les choix du formulaire de compte. */
    private function userFormContext(User $actor): array
    {
        $roleCode = app(GovernanceService::class)->roleCode($actor);
        if ($roleCode !== GovernanceService::PROJECT_ADMIN) {
            return ['locked' => false];
        }

        $project = $this->scopes->projects($actor)->with('mission:id,organization_id')->first();

        return [
            'locked' => true,
            'organization_id' => $project?->organization_id,
            'mission_id' => $project?->mission_id,
            'project_id' => $project?->id,
        ];
    }

    /** Enregistre les changements. */
    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        // Sans « users.manage » (Admin Projet), on change seulement la fiche :
        // le rôle et le lieu restent ceux du compte, comme sur le téléphone.
        if (! $this->canChangeRole($request->user())) {
            return $this->updateIdentity($request, $user);
        }
        AccountFields::prepare($request, $this->countries->forScope(...array_pad(explode(':', (string) $request->string('scope'), 2), 2, null)));
        $data = $request->validate([
            ...$this->identityRules($user),
            'is_active' => ['nullable', 'boolean'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'scope' => ['required', 'string', 'max:100'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);
        [$scopeType, $scopeId] = $this->parseScope($data['scope']);
        abort_unless($this->scopes->allowsScope($request->user(), $scopeType, $scopeId), 403);
        $role = $this->scopes->assignableRoles($request->user())->findOrFail($data['role_id']);
        abort_unless(
            app(GovernanceService::class)->canAssign($request->user(), $role, $scopeType, $scopeId),
            403,
        );
        $old = $user->only(['name', 'email', 'phone', 'is_active']);
        $user->update([
            'name' => $data['name'],
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'username' => $data['username'] ?? null,
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            ...AccountFields::addressChange($data, $user),
            'is_active' => $request->boolean('is_active'),
            // Une Coordination ne peut nommer une autre Coordination qu'en lecture seule.
            'read_only' => app(GovernanceService::class)->readOnlyAfterRoleChange($request->user(), $user, [$role]),
        ]);
        $user->roles()->sync([$data['role_id'] => ['scope_type' => $scopeType, 'scope_id' => $scopeId]]);
        $user->update(['organization_id' => match ($scopeType) {
            'organization' => $scopeId,
            'mission' => Mission::whereKey($scopeId)->value('organization_id'),
            'project' => Project::whereKey($scopeId)->value('organization_id'),
            'facility' => HealthFacility::whereKey($scopeId)->value('organization_id'),
            'site' => Site::whereKey($scopeId)->value('organization_id'),
            default => null,
        }]);
        if (app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::SITE_ADMIN) {
            $allowed = Permission::whereIn('code', GovernanceService::SITE_DELEGABLE_PERMISSIONS)
                ->whereIn('id', $data['permission_ids'] ?? [])->pluck('id');
            abort_unless($allowed->count() === count(array_unique($data['permission_ids'] ?? [])), 403);
            $user->directPermissions()->sync($allowed);
        } else {
            abort_unless(empty($data['permission_ids']), 403);
        }
        if (! $user->is_active) {
            $user->tokens()->delete();
        }
        $this->audit->record($request, 'user.updated', $user, $old, [
            ...$user->only(['name', 'email', 'phone', 'is_active']),
            'role_id' => $data['role_id'],
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
        ]);

        return redirect()->route('users.show', $user)->with('success', 'Utilisateur mis à jour.');
    }

    /** Range un compte aux archives. Rien n’est effacé. */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);
        if ($user->roles()->whereIn('code', ['sago_admin', 'owner', 'platform_owner'])->exists()) {
            $otherOwners = User::where('is_active', true)->whereKeyNot($user->id)
                ->whereHas('roles', fn ($query) => $query->whereIn('code', ['sago_admin', 'owner', 'platform_owner']))->exists();
            abort_unless($otherOwners, 422, 'Le dernier propriétaire actif de la plateforme ne peut pas être archivé.');
        }
        $user->tokens()->delete();
        $user->devices()->update(['revoked_at' => now()]);
        $user->update(['is_active' => false]);
        $user->delete();
        $this->audit->record($request, 'user.archived', $user, ['email' => $user->email, 'is_active' => true], ['is_active' => false]);

        return redirect()->route('users.index')->with('success', 'Utilisateur archivé de manière sécurisée.');
    }

    /** Dit si la personne peut changer le rôle et le lieu d'un compte. */
    private function canChangeRole(User $actor): bool
    {
        return $actor->hasPermission('users.manage');
    }

    /**
     * Change le nom, l'e-mail, le téléphone et l'état d'un compte, sans toucher
     * à son rôle. C'est ce que fait l'Admin Projet pour les comptes de ses FOSA.
     */
    private function updateIdentity(Request $request, User $user): RedirectResponse
    {
        AccountFields::prepare($request, $this->countries->forUser($user));
        $data = $request->validate([
            ...$this->identityRules($user),
            'is_active' => ['nullable', 'boolean'],
        ]);
        $old = $user->only(['name', 'email', 'phone', 'is_active']);
        $user->update([
            ...collect($data)->only(['name', 'first_name', 'last_name', 'username', 'email', 'phone'])->all(),
            ...AccountFields::addressChange($data, $user),
            'is_active' => $request->boolean('is_active'),
        ]);
        if (! $user->is_active) {
            $user->tokens()->delete();
        }
        $this->audit->record($request, 'user.updated', $user, $old, $user->only(['name', 'email', 'phone', 'is_active']));

        return redirect()->route('users.show', $user)->with('success', 'Utilisateur mis à jour.');
    }

    /** Les règles de la fiche d'une personne, les mêmes que sur le téléphone. */
    private function identityRules(User $user): array
    {
        return [
            'name' => AccountFields::name(120),
            'first_name' => AccountFields::name(required: false),
            'last_name' => AccountFields::name(required: false),
            'username' => AccountFields::username($user, required: false),
            'email' => AccountFields::email($user),
            'phone' => AccountFields::phone($user),
            'address' => AccountFields::address(),
        ];
    }

    /** Refuse si la personne n’a pas le droit demandé. */
    private function allow(string $permission): void
    {
        abort_unless(Auth::user()?->hasPermission($permission), 403);
    }
}
