<?php

namespace App\Services;

use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Dit ce que chaque personne a le droit de voir. */
class UserScopeService
{
    /** Dit si la personne est l’Admin Sago, qui voit toutes les organisations. */
    public function isPlatform(User $user): bool
    {
        $officialRole = app(GovernanceService::class)->roleCode($user);

        // S-07 : périmètre plateforme réservé à l'Admin Sago (un rôle non officiel
        // à la plateforme ne voit plus toutes les organisations).
        return $officialRole === GovernanceService::SAGO_ADMIN
            && $user->roles()
                ->wherePivot('scope_type', 'platform')
                ->exists();
    }

    /** Les organisations de la personne. */
    public function organizationIds(User $user): Collection
    {
        if ($this->isPlatform($user)) {
            return Organization::pluck('id');
        }
        $direct = $user->roles()
            ->wherePivot('scope_type', 'organization')
            ->pluck('role_user.scope_id');
        if ($user->organization_id) {
            $direct->push($user->organization_id);
        }
        $projectOrganizations = Project::whereIn('id', $this->directProjectIds($user))
            ->pluck('organization_id');
        $coordinationOrganizations = Mission::whereIn('id', $this->coordinationMissionIds($user))
            ->pluck('organization_id');
        $siteOrganizations = HealthFacility::whereHas(
            'sites',
            fn (Builder $query) => $query->whereIn('sites.id', $this->directSiteIds($user)),
        )->pluck('organization_id');

        return $direct->merge($coordinationOrganizations)->merge($projectOrganizations)->merge($siteOrganizations)
            ->filter()->unique()->values();
    }

    /** Les projets donnés directement à la personne. */
    public function directProjectIds(User $user): Collection
    {
        return $user->roles()
            ->wherePivot('scope_type', 'project')
            ->pluck('role_user.scope_id')->filter()->values();
    }

    /** Les coordinations de la personne. */
    public function coordinationMissionIds(User $user): Collection
    {
        if (app(GovernanceService::class)->roleCode($user) !== GovernanceService::COORDINATION_ADMIN) {
            return collect();
        }

        return $user->roles()
            ->whereIn('roles.code', ['coordination_admin', 'organization_admin'])
            ->wherePivot('scope_type', 'mission')
            ->pluck('role_user.scope_id')
            ->filter()
            ->unique()
            ->values();
    }

    /** Tous les projets qu’elle peut voir. */
    public function projectIds(User $user): Collection
    {
        if ($this->isPlatform($user)) {
            return Project::pluck('id');
        }
        $role = app(GovernanceService::class)->roleCode($user);
        if ($role === GovernanceService::COORDINATION_ADMIN) {
            return Project::whereIn('mission_id', $this->coordinationMissionIds($user))
                ->pluck('id')->unique()->values();
        }
        if ($role === GovernanceService::PROJECT_ADMIN) {
            return $this->directProjectIds($user)->unique()->values();
        }
        if ($role === null) {
            return $this->directProjectIds($user)->merge(
                Project::whereIn('organization_id', $this->organizationIds($user))->pluck('id'),
            )->unique()->values();
        }

        return collect();
    }

    /** Toutes les FOSA qu’elle peut voir. */
    public function facilityIds(User $user): Collection
    {
        if ($this->isPlatform($user)) {
            return HealthFacility::withTrashed()->pluck('id');
        }
        $role = app(GovernanceService::class)->roleCode($user);
        if ($role === GovernanceService::COORDINATION_ADMIN) {
            return HealthFacility::withTrashed()->whereIn('mission_id', $this->coordinationMissionIds($user))
                ->orWhereHas('projects', fn (Builder $q) => $q->whereIn('projects.id', $this->projectIds($user)))
                ->pluck('id')->unique()->values();
        }
        if ($role === GovernanceService::PROJECT_ADMIN) {
            return HealthFacility::withTrashed()->whereHas('projects', fn (Builder $q) => $q->whereIn('projects.id', $this->directProjectIds($user)))
                ->pluck('id')->unique()->values();
        }
        if (in_array($role, [GovernanceService::SITE_ADMIN, GovernanceService::SITE_USER], true)) {
            return Site::whereIn('id', $this->directSiteIds($user))
                ->pluck('health_facility_id')->filter()->unique()->values();
        }

        return HealthFacility::withTrashed()->whereIn('organization_id', $this->organizationIds($user))
            ->orWhereHas('projects', fn (Builder $q) => $q->whereIn('projects.id', $this->directProjectIds($user)))
            ->orWhereHas('sites', fn (Builder $q) => $q->whereIn('sites.id', $this->directSiteIds($user)))
            ->pluck('id')->filter()->unique()->values();
    }

    /** Les sites donnés directement à la personne. */
    public function directSiteIds(User $user): Collection
    {
        return $user->roles()
            ->wherePivot('scope_type', 'site')
            ->pluck('role_user.scope_id')->filter()->values();
    }

    /**
     * Les patients qu'un utilisateur a le droit de voir dans une organisation.
     * Une seule règle, utilisée par le site Web ET par l'API.
     */
    public function patients(User $user, Organization $organization): Builder
    {
        // On cherche les sites de cet utilisateur, dans cette organisation seulement.
        $siteIds = $this->sites($user)
            ->whereHas('healthFacility', fn (Builder $query) => $query->where('organization_id', $organization->id))
            ->pluck('id');

        // On prend les patients de l'organisation...
        return Patient::where('organization_id', $organization->id)->where(function (Builder $query) use ($siteIds): void {
            // ... inscrits dans un de ses sites,
            $query->whereIn('site_id', $siteIds)
                // ou qui ont une ordonnance dans un de ses sites,
                ->orWhereHas('prescriptions', fn (Builder $q) => $q->whereIn('site_id', $siteIds))
                // ou qui ont reçu des médicaments dans un de ses sites.
                ->orWhereHas('dispensations', fn (Builder $q) => $q->whereIn('site_id', $siteIds));
        });
    }

    /**
     * Cette liste standard est-elle à lui ? Même règle pour lire et pour modifier.
     */
    public function ownsStandardList(User $user, string $scopeType, string $scopeId): bool
    {
        // L'Admin Sago garde la vue de toute la plateforme.
        if ($this->isPlatform($user)) {
            return true;
        }

        // Les autres : seulement la liste d'un de leurs projets.
        return $scopeType === 'project'
            && $this->projects($user)->whereKey($scopeId)->exists();
    }

    /** Tous les sites qu’elle peut voir. */
    public function siteIds(User $user): Collection
    {
        if ($this->isPlatform($user)) {
            return Site::pluck('id');
        }
        $role = app(GovernanceService::class)->roleCode($user);
        if ($role === GovernanceService::COORDINATION_ADMIN) {
            return Site::whereIn('health_facility_id', $this->facilityIds($user))
                ->pluck('id')->unique()->values();
        }
        if ($role === GovernanceService::PROJECT_ADMIN) {
            return Site::whereIn('health_facility_id', $this->facilityIds($user))
                ->pluck('id')->unique()->values();
        }
        if (in_array($role, [GovernanceService::SITE_ADMIN, GovernanceService::SITE_USER], true)) {
            return $this->directSiteIds($user)->unique()->values();
        }

        return $this->directSiteIds($user)->merge(
            Site::whereIn('organization_id', $this->organizationIds($user))
                ->orWhereIn('health_facility_id', $this->facilityIds($user))->pluck('id'),
        )->filter()->unique()->values();
    }

    /** Les comptes qu’elle peut voir. */
    public function users(User $actor, ?Builder $query = null): Builder
    {
        $query ??= User::query();
        if ($this->isPlatform($actor)) {
            return $query;
        }
        $role = app(GovernanceService::class)->roleCode($actor);
        if ($role === GovernanceService::SITE_USER) {
            return $query->whereKey($actor->id);
        }
        $organizations = in_array($role, [GovernanceService::COORDINATION_ADMIN, GovernanceService::PROJECT_ADMIN, GovernanceService::SITE_ADMIN], true)
            ? collect()
            : $this->organizationIds($actor);
        $projects = in_array($role, [GovernanceService::COORDINATION_ADMIN, GovernanceService::PROJECT_ADMIN], true)
            ? $this->projectIds($actor) : collect();
        $sites = $this->siteIds($actor);

        return $query->where(function (Builder $users) use ($actor, $organizations, $projects, $sites) {
            $users->whereKey($actor->id);
            if ($organizations->isNotEmpty()) {
                $users->orWhereIn('organization_id', $organizations);
            }
            if ($organizations->isNotEmpty() || $projects->isNotEmpty() || $sites->isNotEmpty()) {
                $users->orWhereHas('roles', function (Builder $roles) use ($organizations, $projects, $sites) {
                    $roles->where(function (Builder $scopes) use ($organizations, $projects, $sites) {
                        if ($organizations->isNotEmpty()) {
                            $scopes->orWhere(fn (Builder $q) => $q->where('role_user.scope_type', 'organization')->whereIn('role_user.scope_id', $organizations));
                        }
                        if ($projects->isNotEmpty()) {
                            $scopes->orWhere(fn (Builder $q) => $q->where('role_user.scope_type', 'project')->whereIn('role_user.scope_id', $projects));
                        }
                        if ($sites->isNotEmpty()) {
                            $scopes->orWhere(fn (Builder $q) => $q->where('role_user.scope_type', 'site')->whereIn('role_user.scope_id', $sites));
                        }
                    });
                });
            }
        });
    }

    /** Dit si elle peut voir ce compte. */
    public function canAccess(User $actor, User $target): bool
    {
        return $this->users($actor, User::withTrashed())->whereKey($target->id)->exists();
    }

    /** Les organisations qu’elle peut voir. */
    public function organizations(User $actor): Builder
    {
        return $this->isPlatform($actor)
            ? Organization::query()
            : Organization::whereIn('id', $this->organizationIds($actor));
    }

    /** Les organisations archivées qu’elle peut voir. */
    public function archivedOrganizations(User $actor): Builder
    {
        return $this->isPlatform($actor)
            ? Organization::onlyTrashed()
            : Organization::onlyTrashed()->whereIn('id', $this->organizationIds($actor));
    }

    /** Les projets qu’elle peut voir. */
    public function projects(User $actor): Builder
    {
        return $this->isPlatform($actor)
            ? Project::query()
            : Project::whereIn('id', $this->projectIds($actor));
    }

    /** Les projets archivés de cette organisation que la personne a le droit de voir. */
    public function archivedProjects(User $actor, Organization $organization): Builder
    {
        $query = Project::onlyTrashed()->where('organization_id', $organization->id);

        return match (app(GovernanceService::class)->roleCode($actor)) {
            // La Coordination : les projets de ses missions.
            GovernanceService::COORDINATION_ADMIN => $query->whereIn('mission_id', $this->coordinationMissionIds($actor)),
            // L’Admin Projet : seulement ses projets.
            GovernanceService::PROJECT_ADMIN => $query->whereIn('id', $this->directProjectIds($actor)),
            default => $query,
        };
    }

    /** Les FOSA qu’elle peut voir. */
    public function facilities(User $actor): Builder
    {
        return $this->isPlatform($actor) ? HealthFacility::query() : HealthFacility::whereIn('id', $this->facilityIds($actor));
    }

    /** Les sites qu’elle peut voir. */
    public function sites(User $actor): Builder
    {
        return $this->isPlatform($actor) ? Site::query() : Site::whereIn('id', $this->siteIds($actor));
    }

    /** Parmi les sites qu’elle peut voir, ceux dont la FOSA travaille pour ce projet. */
    public function projectSiteIds(User $actor, string $projectId): Collection
    {
        return Site::whereIn('id', $this->siteIds($actor))
            ->whereIn('health_facility_id', HealthFacility::withTrashed()
                ->whereHas('projects', fn (Builder $q) => $q->where('projects.id', $projectId))->select('id'))
            ->pluck('id');
    }

    /** Dit si cet endroit est bien à elle. */
    public function allowsScope(User $actor, string $type, ?string $id): bool
    {
        if ($this->isPlatform($actor)) {
            return true;
        }
        if ($type === 'platform') {
            return false;
        }

        return match ($type) {
            'organization' => $this->organizationIds($actor)->contains($id),
            'mission' => $this->coordinationMissionIds($actor)->contains($id),
            'project' => $this->projectIds($actor)->contains($id),
            'facility' => $this->facilityIds($actor)->contains($id),
            'site' => $this->siteIds($actor)->contains($id),
            default => false,
        };
    }

    /** Les rôles qu’elle peut voir. */
    public function roles(User $actor): Builder
    {
        if ($this->isPlatform($actor)) {
            return Role::query();
        }
        $organizations = $this->organizationIds($actor);
        $projects = $this->projectIds($actor);
        $facilities = $this->facilityIds($actor);
        $sites = $this->siteIds($actor);

        return Role::where('is_system', true)->orWhere(function (Builder $query) use ($organizations, $projects, $facilities, $sites) {
            $query->where(fn (Builder $q) => $q->where('scope_type', 'organization')->whereIn('scope_id', $organizations))
                ->orWhere(fn (Builder $q) => $q->where('scope_type', 'project')->whereIn('scope_id', $projects))
                ->orWhere(fn (Builder $q) => $q->where('scope_type', 'facility')->whereIn('scope_id', $facilities))
                ->orWhere(fn (Builder $q) => $q->where('scope_type', 'site')->whereIn('scope_id', $sites));
        });
    }

    /** Les rôles qu’elle peut donner. */
    public function assignableRoles(User $actor): Builder
    {
        // Les rôles administratifs officiels obéissent toujours à la matrice
        // de gouvernance, même si une ancienne affectation leur a attribué par
        // erreur un périmètre plateforme.
        $governance = app(GovernanceService::class);
        $officialRole = $governance->roleCode($actor);
        if ($officialRole !== null) {
            $assignableCodes = $governance->assignableCodes($actor);

            return $assignableCodes === []
                ? Role::query()->whereRaw('1 = 0')
                : Role::query()
                    ->where('is_system', true)
                    ->where('is_active', true)
                    ->whereIn('code', $assignableCodes);
        }

        // Un compte sans rôle officiel n'attribue aucun rôle (correction validée le 01/10).
        return Role::query()->whereRaw('1 = 0');
    }

    /** Dit si elle peut modifier ce rôle. */
    public function canManageRole(User $actor, Role $role): bool
    {
        if ($role->is_system) {
            return false;
        }

        return $this->isPlatform($actor) || $this->allowsScope($actor, $role->scope_type, $role->scope_id);
    }
}
