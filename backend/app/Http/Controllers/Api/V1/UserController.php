<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\AccountCountryService;
use App\Services\AccountCredentials;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\HealthFacilityConfigurationService;
use App\Services\ManagedPasswordReset;
use App\Services\UserScopeService;
use App\Support\AccountFields;
use App\Support\OfflinePasswordHash;
use App\Support\PasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Les comptes des personnes. */
class UserController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private UserScopeService $scopes,
        private GovernanceService $governance,
        private AccountCountryService $countries,
    ) {
    }

    /**
     * Montre les comptes.
     *
     * Adresse : GET /users.
     * Qui : Admin Projet (droit « users.view »).
     * Téléphone : page « Utilisateurs ».
     * Site : page « Utilisateurs ».
     * Change : rien, on lit seulement.
     * Protection : on ne voit que les comptes de son projet. Un autre compte répond « introuvable ». « can » dit
     *   quels boutons montrer.
     */
    public function index(Request $request): JsonResponse
    {
        $users = $this->scopes->users($request->user(), User::with('roles:id,code,name'))
            ->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'email'], $search))
            ->orderBy('name')->paginate(20);
        $users->getCollection()
            ->each(fn (User $user) => $user->setAttribute('can', $this->abilities($request->user(), $user)));

        return response()->json($users);
    }

    /**
     * Ce que la personne connectée peut faire sur ce compte : le téléphone
     * n'affiche que ces actions (mêmes règles que les routes et la Policy).
     *
     * @return array<string, bool>
     */
    private function abilities(User $actor, User $target): array
    {
        $gate = Gate::forUser($actor);

        return [
            'update' => ($actor->hasPermission('users.manage') || $actor->hasPermission('users.update_site_admin'))
                && $gate->check('update', $target),
            'reset_password' => (
                $actor->hasPermission('users.manage')
                    || $actor->hasPermission('users.update_site_admin')
            )
                && $gate->check('resetPassword', $target),
            'delete' => ($actor->hasPermission('users.manage') || $actor->hasPermission('users.suspend_site_admin'))
                && $gate->check('delete', $target),
            // L'Admin Projet ressort aussi des archives les comptes de site de son projet.
            'restore' => ($actor->hasPermission('users.manage') || $actor->hasPermission('users.update_site_admin'))
                && $gate->check('restore', $target),
        ];
    }

    /**
     * Montre un compte.
     *
     * Adresse : GET /users/{user}.
     * Qui : Admin Projet (droit « users.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Utilisateurs », la fiche du compte.
     * Change : rien, on lit seulement.
     * Protection : on ne voit que les comptes de son projet. Un autre compte répond « introuvable ».
     */
    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return response()->json(['user' => $user->load(['roles.permissions', 'devices'])]);
    }

    /**
     * Montre les comptes rangés aux archives.
     *
     * Adresse : GET /users/archived.
     * Qui : Admin Projet (droit « users.view »).
     * Téléphone : page « Utilisateurs », les archives.
     * Site : page « Utilisateurs », les archives.
     * Change : rien, on lit seulement.
     * Protection : on ne voit que les comptes de son projet. Un autre compte répond « introuvable ».
     */
    public function archived(Request $request): JsonResponse
    {
        return response()->json($this->scopes->users($request->user(), User::onlyTrashed()->with('roles:id,code,name'))
            ->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'email', 'username'], $search))
            ->latest('deleted_at')->paginate(20)
            ->through(fn (User $user) => $user->setAttribute('can', $this->abilities($request->user(), $user))));
    }

    /**
     * Montre un compte rangé aux archives.
     *
     * Adresse : GET /users/archived/{user}.
     * Qui : Admin Projet (droit « users.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Utilisateurs », une fiche archivée.
     * Change : rien, on lit seulement.
     * Protection : on ne voit que les comptes de son projet. Un autre compte répond « introuvable ».
     */
    public function showArchived(string $user): JsonResponse
    {
        return response()->json(['user' => $this->scopes->users(
            request()->user(),
            User::onlyTrashed()->with(['roles.permissions', 'devices']),
        )->findOrFail($user)]);
    }

    /**
     * Ressort un compte des archives.
     *
     * Adresse : POST /users/archived/{user}/restore.
     * Qui : Admin Projet (droit « users.manage » ou « users.update_site_admin »).
     * Téléphone : page « Utilisateurs », bouton « Restaurer ».
     * Site : page « Utilisateurs », bouton « Restaurer ».
     * Change : le compte revient et redevient actif. C’est noté au journal.
     * Protection : on ne voit que les comptes de son projet. Un autre compte répond « introuvable ».
     */
    public function restore(Request $request, string $user): JsonResponse
    {
        $managedUser = $this->scopes->users($request->user(), User::onlyTrashed())->findOrFail($user);
        Gate::authorize('restore', $managedUser);
        $archivedAt = $managedUser->deleted_at?->toISOString();
        $managedUser->restore();
        $managedUser->update(['is_active' => true]);
        $this->audit->record(
            $request,
            'user.restored',
            $managedUser,
            ['deleted_at' => $archivedAt],
            ['is_active' => true],
        );

        return response()->json(['user' => $managedUser->load('roles:id,code,name')]);
    }

    /**
     * Crée un compte, après avoir vérifié les informations.
     *
     * Adresse : POST /users.
     * Qui : Coordination et Admin Projet (droit « users.manage » ou « users.create_site_admin »).
     * Téléphone : page « Utilisateurs » et « Ma Coordination », bouton « Créer le compte ».
     * Site : mêmes pages.
     * Change : un nouveau compte avec son rôle et son endroit. C’est noté au journal, sans le mot de passe.
     * Protection : le rôle et l’endroit doivent être permis à celui qui crée. Le mot de passe provisoire doit être
     *   changé à la première connexion. Le serveur le fabrique et l’envoie par e-mail à la personne. Sans Internet, le
     *   téléphone le fabrique et n’envoie que son empreinte.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->hasPermission('users.manage')
                || $request->user()->hasPermission('users.create_site_admin'),
            403,
        );
        // On met la saisie au propre, puis on la vérifie (mêmes règles que le site).
        AccountFields::prepare(
            $request,
            $this->countries->forScope($request->input('scope_type'), $request->input('scope_id')),
        );
        $data = $request->validate([
            'name' => AccountFields::name(120),
            'first_name' => AccountFields::name(required: false),
            'last_name' => AccountFields::name(required: false),
            'username' => AccountFields::username(required: false),
            'email' => AccountFields::email(),
            'phone' => AccountFields::phone(),
            'address' => AccountFields::address(),
            'role_id' => ['nullable', 'required_without:role_ids', 'integer', 'exists:roles,id'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'scope_type' => [
                'nullable',
                Rule::in(['platform', 'organization', 'mission', 'project', 'facility', 'site']),
            ],
            'scope_id' => ['nullable', 'uuid'],
            'password' => ['nullable', 'confirmed', PasswordPolicy::rule()],
            // H-2 : compte créé sans internet, seulement l'empreinte du mot de passe.
            'password_hash' => [...OfflinePasswordHash::rule(), 'prohibits:password'],
            'must_change_password' => ['nullable', 'boolean'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);
        $offline = ! empty($data['password_hash']);
        // Ni mot de passe ni empreinte : le serveur le fabrique et l'envoie par e-mail, comme sur le site.
        $generated = ! $offline && empty($data['password']);
        $password = match (true) {
            // Remplacé par l'empreinte juste après la création (voir plus bas).
            $offline => Str::password(32, symbols: true),
            $generated => AccountCredentials::password(),
            default => $data['password'],
        };
        [$scopeType, $scopeId] = $this->scope($data['scope_type'] ?? 'platform', $data['scope_id'] ?? null);
        // Compte FOSA désigné par sa FOSA : rattaché à son site principal (DEC-05).
        if ($scopeType === 'facility') {
            $facility = HealthFacility::findOrFail($scopeId);
            abort_unless($this->scopes->facilityIds($request->user())->contains($facility->id), 404);
            [$scopeType, $scopeId] = [
                'site',
                app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility)->id,
            ];
        }
        if ($scopeType === 'site') {
            $this->governance->assertFacilityOpenForAccounts($scopeId);
        }
        abort_unless($this->scopes->allowsScope($request->user(), $scopeType, $scopeId), 403);
        // On ne donne que les rôles permis, et seulement à un endroit permis.
        $roleIds = isset($data['role_id']) ? [$data['role_id']] : ($data['role_ids'] ?? []);
        abort_unless(
            $this->scopes->assignableRoles($request->user())->whereIn('id', $roleIds)->count() === count($roleIds),
            403,
        );
        abort_unless(collect($roleIds)->every(fn ($id) => $this->governance->canAssign(
            $request->user(),
            Role::findOrFail($id),
            $scopeType,
            $scopeId,
        )), 403);
        $user = User::create([
            'name' => $data['name'],
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'username' => $data['username'] ?? null,
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            ...AccountFields::addressChange($data),
            'organization_id' => $this->organizationIdForScope($scopeType, $scopeId),
            'password' => $password,
            'is_active' => true,
            // Quelqu'un d'autre connaît ce mot de passe : la personne le change toujours à sa première connexion.
            'must_change_password' => true,
            'read_only' => collect($roleIds)->contains(fn ($id) => $this->governance->createsReadOnlyAccount($request->user(), Role::findOrFail($id))),
        ]);
        if ($offline) {
            OfflinePasswordHash::store($user, $data['password_hash']);
        }
        $user->roles()->sync(collect($roleIds)->mapWithKeys(fn ($id) => [$id => [
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
        ]]));
        $this->syncDelegatedPermissions($request, $user, $data['permission_ids'] ?? []);
        $this->audit->record($request, 'user.created', $user, [], [
            'name' => $user->name,
            'email' => $user->email,
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
        ]);
        $sent = $generated ? app(AccountCredentials::class)->send($user, $password) : 'L’utilisateur devra modifier son mot de passe lors de sa première connexion.';

        return response()->json(
            [
                'user' => $user->load('roles:id,code,name'),
                'message' => "Compte créé avec succès. {$sent}",
            ],
            201,
        );
    }

    /**
     * Modifie un compte.
     *
     * Adresse : PUT /users/{user}.
     * Qui : Admin Projet (droit « users.manage » ou « users.update_site_admin »).
     * Téléphone : page « Utilisateurs », modifier un compte.
     * Site : page « Utilisateurs », modifier un compte.
     * Change : la fiche, et parfois le rôle. C’est noté au journal, avant et après.
     * Protection : toutes les vérifications passent avant la première écriture. On ne commande que les comptes en
     *   dessous de soi.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);
        $old = $user->only(['name', 'email', 'phone', 'is_active']);
        AccountFields::prepare($request, $this->countries->forUser($user));
        $data = $request->validate([
            'name' => ['sometimes', ...AccountFields::name(120)],
            'first_name' => AccountFields::name(required: false),
            'last_name' => AccountFields::name(required: false),
            'username' => AccountFields::username($user, required: false),
            'email' => ['sometimes', ...AccountFields::email($user)],
            'phone' => AccountFields::phone($user),
            'address' => AccountFields::address(),
            'is_active' => ['sometimes', 'boolean'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'scope_type' => [
                'nullable',
                Rule::in(['platform', 'organization', 'mission', 'project', 'facility', 'site']),
            ],
            'scope_id' => ['nullable', 'uuid'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);
        $changesRole = array_key_exists('role_id', $data) || array_key_exists('role_ids', $data);
        if ($changesRole) {
            // Toutes les vérifications avant la moindre écriture.
            [$scopeType, $scopeId] = $this->scope($data['scope_type'] ?? 'platform', $data['scope_id'] ?? null);
            abort_unless($this->scopes->allowsScope($request->user(), $scopeType, $scopeId), 403);
            $roleIds = isset($data['role_id']) ? [$data['role_id']] : ($data['role_ids'] ?? []);
            abort_unless(
                $this->scopes->assignableRoles($request->user())->whereIn('id', $roleIds)->count() === count($roleIds),
                403,
            );
            abort_unless(collect($roleIds)->every(fn ($id) => $this->governance->canAssign(
                $request->user(),
                Role::findOrFail($id),
                $scopeType,
                $scopeId,
            )), 403);
        }
        $user->update([
            ...collect($data)->only([
                'name',
                'first_name',
                'last_name',
                'username',
                'email',
                'phone',
                'is_active',
            ])->all(),
            ...AccountFields::addressChange($data, $user),
        ]);
        if ($changesRole) {
            // Une Coordination ne peut nommer une autre Coordination qu'en lecture seule.
            $user->update(['read_only' => $this->governance->readOnlyAfterRoleChange(
                $request->user(),
                $user,
                Role::findMany($roleIds),
            )]);
            $user->roles()->sync(collect($roleIds)->mapWithKeys(fn ($id) => [$id => [
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
            ]]));
            $user->update(['organization_id' => $this->organizationIdForScope($scopeType, $scopeId)]);
        }
        if (array_key_exists('permission_ids', $data)) {
            $this->syncDelegatedPermissions($request, $user, $data['permission_ids']);
        }
        $this->audit->record(
            $request,
            'user.updated',
            $user,
            $old,
            $user->only(['name', 'email', 'phone', 'is_active']),
        );

        return response()->json(['user' => $user->load('roles:id,code,name')]);
    }

    /**
     * Réinitialise le mot de passe : la personne reçoit un e-mail pour choisir
     * le sien (décision du porteur, 22/12/2026). Sans Internet (H-2), le
     * téléphone envoie l'empreinte du mot de passe remis en main propre.
     *
     * Adresse : POST /users/{user}/reset-password.
     * Qui : Admin Projet (droit « users.manage » ou « users.update_site_admin »).
     * Téléphone : page « Utilisateurs », bouton « Réinitialiser ».
     * Site : page « Utilisateurs », la fiche du compte.
     * Change : l’ancien mot de passe ne marche plus. Un e-mail part pour en choisir un nouveau. C’est noté au
     *   journal.
     * Protection : le chef ne voit pas le nouveau mot de passe choisi par e-mail. On ne commande que les comptes
     *   en dessous de soi.
     */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        Gate::authorize('resetPassword', $user);
        $data = $request->validate(['password_hash' => OfflinePasswordHash::rule()]);
        $result = app(ManagedPasswordReset::class)->reset($user, $data['password_hash'] ?? null);
        $this->audit->record($request, 'user.password_reset', $user);

        return response()->json([
            'message' => match ($result) {
                ManagedPasswordReset::MAILED => "Mot de passe réinitialisé. {$user->name} a reçu un e-mail pour choisir son nouveau mot de passe.",
                ManagedPasswordReset::HANDED => 'Mot de passe réinitialisé.',
                default => "Mot de passe réinitialisé, mais l’e-mail n’a pas pu partir. {$user->name} devra utiliser « Mot de passe oublié » sur la page de connexion.",
            },
            'email_sent' => $result === ManagedPasswordReset::MAILED,
        ]);
    }

    /**
     * Range un compte aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /users/{user}.
     * Qui : Admin Projet (droit « users.manage » ou « users.suspend_site_admin »).
     * Téléphone : page « Utilisateurs », archiver un compte.
     * Site : page « Utilisateurs », archiver un compte.
     * Change : le compte est éteint et rangé, ses téléphones sont déconnectés. C’est noté au journal.
     * Protection : pas son propre compte, ni le dernier Admin Sago.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        Gate::authorize('delete', $user);
        if ($user->roles()->whereIn('code', ['sago_admin', 'owner', 'platform_owner'])->exists()) {
            $otherOwners = User::where('is_active', true)->whereKeyNot($user->id)
                ->whereHas('roles', fn ($query) => $query->whereIn('code', ['sago_admin', 'owner', 'platform_owner']))
                ->exists();
            abort_unless($otherOwners, 422, 'Le dernier propriétaire actif ne peut pas être archivé.');
        }
        // On coupe ses téléphones, on éteint le compte, puis on le range.
        $user->tokens()->delete();
        $user->devices()->update(['revoked_at' => now()]);
        $user->update(['is_active' => false]);
        $user->delete();
        $this->audit->record($request, 'user.archived', $user);

        return response()->json(status: 204);
    }

    /**
     * Montre les rôles que la personne peut donner.
     *
     * Adresse : GET /roles.
     * Qui : Admin Projet (droit « users.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Utilisateurs », liste des rôles.
     * Change : rien, on lit seulement.
     * Protection : seulement les rôles que la personne peut donner.
     */
    public function roles(): JsonResponse
    {
        return response()->json([
            'roles' => $this->scopes->assignableRoles(request()->user())
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'scope_type', 'scope_id']),
        ]);
    }

    /**
     * Les rôles que la personne peut donner.
     *
     * Adresse : GET /assignable-roles.
     * Qui : toute personne connectée.
     * Téléphone : formulaire « Créer le compte ».
     * Site : formulaire de création de compte.
     * Change : rien, on lit seulement.
     * Protection : seulement les rôles que la personne peut donner. La liste est vide pour les autres.
     */
    public function assignableRoles(Request $request): JsonResponse
    {
        $roles = $this->scopes->assignableRoles($request->user())
            ->orderByRaw("case code when 'project_admin' then 1 when 'site_admin' then 2 else 99 end")
            ->get(['id', 'code', 'name', 'scope_type']);

        return response()->json(['roles' => $roles]);
    }

    /** Vérifie l’endroit choisi pour ce compte. */
    private function scope(string $type, ?string $id): array
    {
        if ($type === 'platform') {
            return [$type, null];
        }
        abort_unless($id, 422, 'Le périmètre doit être renseigné.');
        $exists = match ($type) {
            'organization' => Organization::whereKey($id)->exists(),
            'mission' => Mission::whereKey($id)->exists(),
            'project' => Project::whereKey($id)->exists(),
            'facility' => HealthFacility::whereKey($id)->exists(),
            'site' => Site::whereKey($id)->exists(),
            default => false,
        };
        abort_unless($exists, 422, 'Périmètre introuvable.');

        return [$type, $id];
    }

    /** Retrouve l’organisation de l’endroit choisi. */
    private function organizationIdForScope(string $type, ?string $id): ?string
    {
        return match ($type) {
            'organization' => $id,
            'mission' => Mission::whereKey($id)->value('organization_id'),
            'project' => Project::whereKey($id)->value('organization_id'),
            'facility' => HealthFacility::whereKey($id)->value('organization_id'),
            'site' => Site::whereKey($id)->value('organization_id'),
            default => null,
        };
    }

    /** Enregistre les droits en plus donnés à un compte de site. */
    private function syncDelegatedPermissions(Request $request, User $user, array $permissionIds): void
    {
        $actorRole = $this->governance->roleCode($request->user());
        if ($actorRole !== GovernanceService::SITE_ADMIN) {
            abort_unless($permissionIds === [], 403);
            $user->directPermissions()->sync([]);

            return;
        }
        $targetRole = $this->governance->roleCode($user);
        abort_unless($targetRole === GovernanceService::SITE_USER, 403);
        $allowed = Permission::whereIn(
            'code',
            GovernanceService::SITE_DELEGABLE_PERMISSIONS,
        )->whereIn('id', $permissionIds)->pluck('id');
        abort_unless($allowed->count() === count(array_unique($permissionIds)), 403);
        $user->directPermissions()->sync($allowed);
    }
}
