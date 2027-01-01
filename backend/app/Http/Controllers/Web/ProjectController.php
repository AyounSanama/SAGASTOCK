<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Concerns\ChecksOrganizationAccess;
use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Http\Requests\SaveProjectRequest;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\ProjectProvisioningService;
use App\Services\UserScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Illuminate\Support\Facades\Gate;

/** Les projets d'une organisation. */
class ProjectController extends Controller
{
    use ChecksOrganizationAccess;
    private const AUDITED = ['mission_id', 'code', 'name', 'implementing_partner', 'donor_reference_code', 'moh_program_code', 'responsible_name', 'responsible_contact', 'description', 'starts_on', 'ends_on', 'order_period_months', 'delivery_lead_time_months', 'safety_stock_months', 'status', 'is_active'];

    public function __construct(
        private AuditService $audit,
        private UserScopeService $scopes,
        private ProjectProvisioningService $provisioning,
    ) {}

    /** Montre les projets de la personne, avec la recherche. */
    public function home(Request $request): View
    {
        $this->allow('projects.view');
        $projects = $this->scopes->projects($request->user())
            ->with(['organization:id,name', 'mission.country:id,iso2,name', 'healthFacilities:id,name,code', 'donors:id,code,name', 'programs:id,code,name', 'administrators:id,name,email'])
            ->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'code'], $search))
            ->when($request->get('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->get('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')->get();

        $organization = $this->scopes->organizations($request->user())->orderBy('name')->first();
        $missionIds = $this->scopes->coordinationMissionIds($request->user());
        $coordination = $organization?->missions()->whereIn('id', $missionIds)->with('country')->first();
        $canCreateProject = app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::COORDINATION_ADMIN
            && $request->user()->hasPermission('projects.manage')
            && $organization !== null
            && $coordination !== null;
        $projectMode = app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::PROJECT_ADMIN;
        // L'Admin Projet voit la fiche de son projet, pas un tableau d'un seul projet.
        if ($projectMode && $projects->count() === 1) {
            $project = $projects->first();

            return view('projects.mine', [
                'project' => $project,
                'medical' => app(\App\Services\ProjectMedicalConfigurationService::class)->get($project),
                'board' => app(\App\Services\ProjectDashboardService::class)->dashboard($project),
            ]);
        }

        return view('projects.scope', [
            'projects' => $projects,
            'organization' => $organization,
            'coordination' => $coordination,
            'canCreateProject' => $canCreateProject,
            'projectMode' => $projectMode,
            // Le rôle « Admin Projet », seulement si la personne a le droit de créer ce compte (sinon : pas de bouton).
            'projectAdminRole' => $request->user()->hasPermission('users.manage')
                ? $this->scopes->assignableRoles($request->user())->where('code', GovernanceService::PROJECT_ADMIN)->first()
                : null,
            // Tous les projets, même ceux que le filtre de la page cache.
            'accountProjects' => $this->scopes->projects($request->user())->orderBy('name')->get(['id', 'organization_id', 'mission_id', 'code', 'name']),
            'donors' => $organization?->donors()->where('is_active', true)->orderBy('name')->get() ?? collect(),
            'programs' => $organization?->programs()->where('is_active', true)->orderBy('name')->get() ?? collect(),
            'archivedProjects' => $organization?->projects()->onlyTrashed()->whereIn('mission_id', $missionIds)->latest('deleted_at')->get() ?? collect(),
        ]);
    }

    /** Montre les projets. */
    public function index(Request $request, Organization $organization): View
    {
        $this->allow('projects.view');
        $this->accessible($request, $organization);

        return view('projects.index', [
            'organization' => $organization,
            'missions' => $organization->missions()
                ->when(
                    app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::COORDINATION_ADMIN,
                    fn ($query) => $query->whereIn('id', $this->scopes->coordinationMissionIds($request->user())),
                )
                ->with('country')->orderBy('name')->get(),
            'projects' => $this->scopes->projects($request->user())->where('organization_id', $organization->id)
                ->with('mission.country')->orderBy('name')->paginate(20),
            // Chacun ne voit que les archives de son périmètre.
            'archivedProjects' => $this->scopes->archivedProjects($request->user(), $organization)
                ->with('mission.country')->latest('deleted_at')->get(),
        ]);
    }

    /** Crée un projet, après avoir vérifié les informations. */
    public function store(SaveProjectRequest $request, Organization $organization): RedirectResponse
    {
        $this->allow('projects.manage');
        $this->accessible($request, $organization);
        $result = $this->provisioning->create($organization, $request->projectData(), $request->user()->id);
        $project = $result['project'];
        $this->audit->record($request, 'project.created', $project, [], $project->only(['organization_id', 'mission_id', 'code', 'name', 'status', 'is_active']));

        $sent = $result['admin'] ? app(\App\Services\AccountCredentials::class)->send($result['admin'], $request->generatedPassword) : '';

        // Configuration Mission : la création enchaîne sur la configuration
        // de la Liste Standard (niveaux de soins, populations, pathologies).
        return redirect()->route('projects.medical-configuration', $project)
            ->with('status', $result['admin'] ? "Projet et premier Admin Projet créés avec succès. {$sent}" : 'Projet créé avec succès. Il n’a pas encore d’Admin Projet : son compte se crée sur la page des projets.');
    }

    /** Enregistre les changements. */
    public function update(SaveProjectRequest $request, Organization $organization, Project $project): RedirectResponse
    {
        $this->allow('projects.manage');
        $this->accessible($request, $organization);
        abort_unless($project->organization_id === $organization->id, 404);
        Gate::authorize('update', $project);
        $old = $project->only(self::AUDITED);
        $project = $this->provisioning->update($project, $request->projectData(), $request->user()->id);
        $this->audit->record($request, 'project.updated', $project, $old, $project->only(array_keys($old)));

        return back()->with('status', 'Projet mis à jour.');
    }

    /** Range un projet aux archives. Rien n’est effacé. */
    public function destroy(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $this->allow('projects.manage');
        $this->accessible($request, $organization);
        abort_unless($project->organization_id === $organization->id, 404);
        Gate::authorize('delete', $project);
        $project->delete();
        $this->audit->record($request, 'project.archived', $project);

        return back()->with('status', 'Projet archivé.');
    }

    /** Ressort l’élément des archives. */
    public function restore(Request $request, Organization $organization, string $project): RedirectResponse
    {
        $this->allow('projects.manage');
        $this->accessible($request, $organization);
        $model = $organization->projects()->onlyTrashed()->findOrFail($project);
        Gate::authorize('restore', $model);
        $model->restore();
        $model->update(['is_active' => true]);
        $this->audit->record($request, 'project.restored', $model);

        return back()->with('status', 'Projet restauré.');
    }

    /** Refuse si la personne n’a pas le droit demandé. */
    private function allow(string $permission): void
    {
        abort_unless(Auth::user()?->hasPermission($permission), 403);
    }
}
