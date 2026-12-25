<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveHealthFacilityRequest;
use App\Models\Department;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\ModuleActivation;
use App\Models\Organization;
use App\Models\Pharmacy;
use App\Models\Project;
use App\Models\Site;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\HealthFacilityConfigurationService;
use App\Services\HealthFacilityManagementService;
use App\Services\UserScopeService;
use App\Support\FormFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Les FOSA et ce qu'il y a dedans : services, pharmacies, sites. */
class StructureController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private UserScopeService $scopes,
        private HealthFacilityManagementService $facilities,
        private HealthFacilityConfigurationService $configuration,
    ) {
    }

    /**
     * Montre les FOSA.
     *
     * Adresse : GET /organizations/{organization}/structures.
     * Qui : Admin Projet (droit « structures.view » ou « health_facilities.view »).
     * Téléphone : page « Formations sanitaires ».
     * Site : page « Formations sanitaires ».
     * Change : rien, on lit seulement.
     * Protection : l’Admin Projet ne voit que les FOSA de son projet.
     */
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->organization($request, $organization);
        $facilityIds = $this->scopes->facilityIds($request->user());
        return response()->json([
            'facilities' => $organization->healthFacilities()->whereIn('id', $facilityIds)->with([
                'mission.country', 'projects:id,name', 'departments', 'archivedDepartments',
                'pharmacies', 'archivedPharmacies', 'sites.department', 'sites.pharmacy', 'archivedSites',
                // Les choix déjà faits : sans eux, « Modifier » repartirait de cases vides.
                'careLevels:id,name', 'targetPopulations:id,name', 'pathologies:id,name',
            ])->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'code'], $search))
                ->orderBy('name')->orderBy('id')->paginate(20),
            'archived_facilities' => $organization->healthFacilities()
                ->onlyTrashed()
                ->whereIn('id', $facilityIds)
                ->latest('deleted_at')
                ->get(),
            'sites' => $organization->sites()->whereIn('health_facility_id', $facilityIds)
                ->where('is_active', true)->with('healthFacility:id,name,code,locality')
                ->orderBy('name')->get(),
            'module_activations' => ModuleActivation::where(function ($query) use ($organization) {
                $query->where(fn ($q) => $q->where('target_type', 'organization')->where('target_id', $organization->id))
                    ->orWhere(fn ($q) => $q->where('target_type', 'project')->whereIn(
                        'target_id',
                        $organization->projects()->pluck('id'),
                    ))
                    ->orWhere(fn ($q) => $q->where('target_type', 'facility')->whereIn(
                        'target_id',
                        $organization->healthFacilities()->pluck('id'),
                    ));
            })->get(),
        ]);
    }

    /**
     * Crée une FOSA, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/facilities.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : bouton « Nouvelle formation sanitaire ».
     * Site : page « Formations sanitaires », nouvelle FOSA.
     * Change : une FOSA qui attend l’accord de la Coordination. C’est noté au journal.
     * Protection : les règles sont dans SaveHealthFacilityRequest, les mêmes que sur le site.
     */
    public function storeFacility(SaveHealthFacilityRequest $request, Organization $organization): JsonResponse
    {
        $facility = $this->facilities->declare($request, $organization);
        $this->audit->record(
            $request,
            'facility.created',
            $facility,
            [],
            $facility->only(['organization_id', 'code', 'name', 'facility_type', 'validation_status']),
        );

        return response()->json(['facility' => $this->facilities->present($facility)], 201);
    }

    /**
     * Montre la FOSA.
     *
     * Adresse : GET /organizations/{organization}/facilities/{facility}.
     * Qui : Admin Projet (droit « structures.view » ou « health_facilities.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : la fiche de la FOSA.
     * Change : rien, on lit seulement.
     * Protection : la FOSA doit être à cette organisation et au projet de la personne, sinon « introuvable ».
     */
    public function showFacility(Request $request, Organization $organization, HealthFacility $facility): JsonResponse
    {
        $this->facility($request, $organization, $facility);

        return response()->json(['facility' => $facility->load([
            'organization:id,code,name', 'mission.country', 'projects:id,organization_id,mission_id,code,name',
            'departments', 'pharmacies', 'sites.department', 'sites.pharmacy',
        ])]);
    }

    /**
     * Modifie la FOSA.
     *
     * Adresse : PUT /organizations/{organization}/facilities/{facility}.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : page « Formations sanitaires », modifier.
     * Site : page « Formations sanitaires », bouton « Modifier ».
     * Change : la fiche de la FOSA. C’est noté au journal, avant et après.
     * Protection : le droit et les règles sont dans SaveHealthFacilityRequest, les mêmes que sur le site.
     */
    public function updateFacility(
        SaveHealthFacilityRequest $request,
        Organization $organization,
        HealthFacility $facility,
    ): JsonResponse {
        $old = $facility->toArray();
        $this->facilities->update($request, $facility);
        $this->audit->record($request, 'facility.updated', $facility, $old, $facility->fresh()->toArray());

        return response()->json(['facility' => $this->facilities->present($facility->fresh())]);
    }

    /**
     * AM-162 — Choix proposés pour une FOSA (configuration validée du projet).
     *
     * Adresse : GET /organizations/{organization}/facilities/options.
     * Qui : Admin Projet (droit « structures.view » ou « health_facilities.view »).
     * Téléphone : formulaire « Nouvelle formation sanitaire ».
     * Site : même formulaire.
     * Change : rien, on lit seulement.
     * Protection : les choix viennent du projet de la personne.
     */
    public function facilityOptions(Request $request, Organization $organization): JsonResponse
    {
        $this->organization($request, $organization);
        $project = $this->facilities->projectFor($request->user(), $organization, $request->query('project_id'));

        return response()->json([
            'project' => $project->only(['id', 'code', 'name']),
            ...$this->configuration->options($project),
        ]);
    }

    /**
     * AM-162 — Liste Standard générée pour la FOSA (consultation).
     *
     * Adresse : GET /organizations/{organization}/facilities/{facility}/standard-list.
     * Qui : Admin Projet (droit « structures.view » ou « health_facilities.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : la fiche de la FOSA.
     * Change : rien, on lit seulement.
     * Protection : la FOSA doit être à cette organisation et au projet de la personne, sinon « introuvable ».
     */
    public function facilityStandardList(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
    ): JsonResponse {
        $this->facility($request, $organization, $facility);
        $products = $this->facilities->standardList($facility);

        return response()->json(['count' => $products->count(), 'products' => $products]);
    }

    /**
     * Range la FOSA aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/facilities/{facility}.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : page « Formations sanitaires », archiver.
     * Site : page « Formations sanitaires », archiver.
     * Change : la FOSA est éteinte et rangée aux archives. C’est noté au journal.
     * Protection : la FOSA doit être à cette organisation et au projet de la personne, sinon « introuvable ».
     */
    public function archiveFacility(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
    ): JsonResponse {
        $this->facility($request, $organization, $facility);
        $facility->update(['is_active' => false]);
        $facility->delete();
        $this->audit->record($request, 'facility.archived', $facility);
        return response()->json(status: 204);
    }

    /**
     * Ressort la FOSA des archives.
     *
     * Adresse : POST /organizations/{organization}/facilities/archived/{facility}/restore.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : page « Formations sanitaires », bouton « Restaurer ».
     * Site : page « Formations sanitaires », bouton « Restaurer ».
     * Change : la FOSA revient et redevient active. C’est noté au journal.
     * Protection : la FOSA doit être dans le périmètre de la personne : un Admin Projet ne ressort que
     *   les FOSA de son projet. Une autre est « introuvable » (404).
     */
    public function restoreFacility(Request $request, Organization $organization, string $facility): JsonResponse
    {
        $this->organization($request, $organization);
        $model = $organization->healthFacilities()->onlyTrashed()->findOrFail($facility);
        // La FOSA d’un autre projet ne se ressort pas : « introuvable ».
        Gate::authorize('update', $model);
        $model->restore();
        $model->update(['is_active' => true]);
        $this->audit->record($request, 'facility.restored', $model);
        return response()->json(['facility' => $model]);
    }

    /**
     * Crée un service, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/facilities/{facility}/departments.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les départements, ajouter.
     * Site : aucun bouton aujourd’hui.
     * Change : le service est ajouté à la FOSA. C’est noté au journal.
     * Protection : la FOSA doit être dans le projet de la personne. Le code en double est refusé.
     */
    public function storeDepartment(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
    ): JsonResponse {
        $this->facility($request, $organization, $facility);
        $department = $facility->departments()->create($this->departmentData($request, $facility));
        return $this->created($request, 'department.created', $department, 'department');
    }

    /**
     * Modifie le service.
     *
     * Adresse : PUT /organizations/{organization}/facilities/{facility}/departments/{department}.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les départements, modifier.
     * Site : aucun bouton aujourd’hui.
     * Change : la fiche : le service. C’est noté au journal.
     * Protection : le service doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function updateDepartment(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Department $department,
    ): JsonResponse {
        $this->child($request, $organization, $facility, $department);
        $department->update($this->departmentData($request, $facility, $department));
        $this->audit->record($request, 'department.updated', $department);
        return response()->json(['department' => $department]);
    }

    /**
     * Range le service aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/facilities/{facility}/departments/{department}.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les départements, archiver.
     * Site : aucun bouton aujourd’hui.
     * Change : le service est rangé aux archives. C’est noté au journal.
     * Protection : le service doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function archiveDepartment(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Department $department,
    ): JsonResponse {
        return $this->archiveChild($request, $organization, $facility, $department, 'department.archived');
    }

    /**
     * Ressort le service des archives.
     *
     * Adresse : POST
     *   /organizations/{organization}/facilities/{facility}/departments/archived/{department}/restore.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les départements, restaurer.
     * Site : aucun bouton aujourd’hui.
     * Change : le service revient. C’est noté au journal.
     * Protection : le service doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function restoreDepartment(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        string $department,
    ): JsonResponse {
        return $this->restoreChild(
            $request,
            $organization,
            $facility,
            Department::onlyTrashed()->findOrFail($department),
            'department.restored',
            'department',
        );
    }

    /**
     * Crée une pharmacie, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/facilities/{facility}/pharmacies.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les pharmacies, ajouter.
     * Site : aucun bouton aujourd’hui.
     * Change : la pharmacie est ajoutée à la FOSA. C’est noté au journal.
     * Protection : la FOSA doit être dans le projet de la personne. Le code en double est refusé.
     */
    public function storePharmacy(Request $request, Organization $organization, HealthFacility $facility): JsonResponse
    {
        $this->facility($request, $organization, $facility);
        $pharmacy = $facility->pharmacies()->create($this->pharmacyData($request, $facility));
        return $this->created($request, 'pharmacy.created', $pharmacy, 'pharmacy');
    }

    /**
     * Modifie la pharmacie.
     *
     * Adresse : PUT /organizations/{organization}/facilities/{facility}/pharmacies/{pharmacy}.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les pharmacies, modifier.
     * Site : aucun bouton aujourd’hui.
     * Change : la fiche : la pharmacie. C’est noté au journal.
     * Protection : la pharmacie doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function updatePharmacy(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Pharmacy $pharmacy,
    ): JsonResponse {
        $this->child($request, $organization, $facility, $pharmacy);
        $pharmacy->update($this->pharmacyData($request, $facility, $pharmacy));
        $this->audit->record($request, 'pharmacy.updated', $pharmacy);
        return response()->json(['pharmacy' => $pharmacy]);
    }

    /**
     * Range la pharmacie aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/facilities/{facility}/pharmacies/{pharmacy}.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les pharmacies, archiver.
     * Site : aucun bouton aujourd’hui.
     * Change : la pharmacie est rangée aux archives. C’est noté au journal.
     * Protection : la pharmacie doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function archivePharmacy(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Pharmacy $pharmacy,
    ): JsonResponse {
        return $this->archiveChild($request, $organization, $facility, $pharmacy, 'pharmacy.archived');
    }

    /**
     * Ressort la pharmacie des archives.
     *
     * Adresse : POST /organizations/{organization}/facilities/{facility}/pharmacies/archived/{pharmacy}/restore.
     * Qui : Admin Projet (droit « structures.manage » ou « health_facilities.manage »).
     * Téléphone : la FOSA, les pharmacies, restaurer.
     * Site : aucun bouton aujourd’hui.
     * Change : la pharmacie revient. C’est noté au journal.
     * Protection : la pharmacie doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function restorePharmacy(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        string $pharmacy,
    ): JsonResponse {
        return $this->restoreChild(
            $request,
            $organization,
            $facility,
            Pharmacy::onlyTrashed()->findOrFail($pharmacy),
            'pharmacy.restored',
            'pharmacy',
        );
    }

    /**
     * Crée un site, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/facilities/{facility}/sites.
     * Qui : Admin Projet (droit « structures.manage » ou « dispensing_sites.manage »).
     * Téléphone : page « Sites de dispensation », ajouter.
     * Site : page « Sites de dispensation », ajouter.
     * Change : le site est ajouté à la FOSA. C’est noté au journal.
     * Protection : la FOSA doit être dans le projet de la personne. Le code en double est refusé.
     */
    public function storeSite(Request $request, Organization $organization, HealthFacility $facility): JsonResponse
    {
        $this->organization($request, $organization);
        abort_unless(
            $facility->organization_id === $organization->id && Gate::allows('update', $facility),
            403,
            'Cette formation sanitaire ne fait pas partie de votre projet.',
        );
        $site = $facility->sites()->create([
            ...$this->siteData($request, $facility),
            'organization_id' => $organization->id,
        ]);
        return $this->created($request, 'site.created', $site, 'site');
    }

    /**
     * Montre le site.
     *
     * Adresse : GET /organizations/{organization}/facilities/{facility}/sites/{site}.
     * Qui : Admin Projet (droit « structures.view » ou « dispensing_sites.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Sites de dispensation ».
     * Change : rien, on lit seulement.
     * Protection : le site doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function showSite(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Site $site,
    ): JsonResponse {
        $this->child($request, $organization, $facility, $site);

        return response()->json(['site' => $site->load('healthFacility.projects:id,name')]);
    }

    /**
     * Modifie le site.
     *
     * Adresse : PUT /organizations/{organization}/facilities/{facility}/sites/{site}.
     * Qui : Admin Projet (droit « structures.manage » ou « dispensing_sites.manage »).
     * Téléphone : page « Sites de dispensation », modifier.
     * Site : page « Sites de dispensation », modifier.
     * Change : la fiche : le site. C’est noté au journal.
     * Protection : le site doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function updateSite(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Site $site,
    ): JsonResponse {
        $this->child($request, $organization, $facility, $site);
        $site->update($this->siteData($request, $facility, $site));
        $this->audit->record($request, 'site.updated', $site);
        return response()->json(['site' => $site]);
    }

    /**
     * Range le site aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/facilities/{facility}/sites/{site}.
     * Qui : Admin Projet (droit « structures.manage » ou « dispensing_sites.manage »).
     * Téléphone : page « Sites de dispensation », archiver.
     * Site : page « Sites de dispensation », archiver.
     * Change : le site est rangé aux archives. C’est noté au journal.
     * Protection : le site doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function archiveSite(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Site $site,
    ): JsonResponse {
        return $this->archiveChild($request, $organization, $facility, $site, 'site.archived');
    }

    /**
     * Ressort le site des archives.
     *
     * Adresse : POST /organizations/{organization}/facilities/{facility}/sites/archived/{site}/restore.
     * Qui : Admin Projet (droit « structures.manage » ou « dispensing_sites.manage »).
     * Téléphone : page « Sites de dispensation », restaurer.
     * Site : page « Sites de dispensation », restaurer.
     * Change : le site revient. C’est noté au journal.
     * Protection : le site doit être dans cette FOSA, et la FOSA dans le projet de la personne.
     */
    public function restoreSite(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        string $site,
    ): JsonResponse {
        return $this->restoreChild(
            $request,
            $organization,
            $facility,
            Site::onlyTrashed()->findOrFail($site),
            'site.restored',
            'site',
        );
    }

    /**
     * Allume ou éteint un module à un endroit.
     *
     * Adresse : PUT /organizations/{organization}/module-activations.
     * Qui : aucun rôle aujourd’hui (droit « modules.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Formations sanitaires », les modules.
     * Change : le module est allumé ou éteint à cet endroit. C’est noté au journal.
     * Protection : l’endroit choisi doit être à cette organisation. La liste des modules est fermée.
     */
    public function activation(Request $request, Organization $organization): JsonResponse
    {
        $this->organization($request, $organization);
        $data = $request->validate([
            'target_type' => ['required', Rule::in(['organization', 'project', 'facility'])],
            'target_id' => ['required', 'uuid'],
            'module_code' => [
                'required',
                Rule::in([
                    'references',
                    'stocks',
                    'receptions',
                    'dispensing',
                    'inventories',
                    'orders',
                    'alerts',
                    'reports',
                ]),
            ],
            'is_enabled' => ['required', 'boolean'],
        ]);
        $this->validateTarget($organization, $data['target_type'], $data['target_id']);
        $activation = ModuleActivation::updateOrCreate(
            collect($data)->only(['target_type', 'target_id', 'module_code'])->all(),
            ['is_enabled' => $data['is_enabled'], 'updated_by' => $request->user()->id],
        );
        $this->audit->record($request, 'module.activation_updated', $activation, [], $activation->toArray());
        return response()->json(['activation' => $activation]);
    }

    /** Retrouve l’organisation de la personne. */
    private function organization(Request $request, Organization $organization): void
    {
        abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(), 404);
    }

    /** Vérifie que la FOSA est à cette organisation. */
    private function facility(Request $request, Organization $organization, HealthFacility $facility): void
    {
        $this->organization($request, $organization);
        abort_unless($facility->organization_id === $organization->id, 404);
        Gate::authorize('view', $facility);
    }

    /** Vérifie que l’élément est bien dans cette FOSA. */
    private function child(Request $request, Organization $organization, HealthFacility $facility, Model $child): void
    {
        $this->facility($request, $organization, $facility);
        abort_unless($child->health_facility_id === $facility->id, 404);
    }

    /** Vérifie les informations d’une FOSA. */
    private function facilityData(Request $request, Organization $organization, ?HealthFacility $facility = null): array
    {
        $data = $request->validate([
            'mission_id' => ['nullable', 'uuid', 'exists:missions,id'],
            'project_ids' => ['nullable', 'array'],
            'project_ids.*' => ['uuid', 'exists:projects,id'],
            'code' => [
                'required',
                'alpha_dash',
                'max:50',
                Rule::unique('health_facilities')->where('organization_id', $organization->id)->ignore($facility?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'facility_type' => [
                'required',
                Rule::in(['hospital', 'health_center', 'clinic', 'warehouse', 'community', 'other']),
            ],
            'care_level' => ['nullable', Rule::in(['primary', 'secondary', 'tertiary', 'national'])],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'region' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'locality' => ['nullable', 'string', 'max:190'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::PROJECT_ADMIN) {
            $projectIds = $this->scopes->directProjectIds($request->user())->unique()->values();
            abort_unless(
                $projectIds->count() === 1,
                403,
                'Le compte Admin Projet doit être rattaché à un projet unique.',
            );
            $project = Project::whereKey($projectIds->first())
                ->where('organization_id', $organization->id)
                ->firstOrFail();
            $data['project_ids'] = [$project->id];
            $data['mission_id'] = $project->mission_id;
        }
        if (! empty($data['mission_id'])) {
            abort_unless(
                Mission::whereKey($data['mission_id'])->where('organization_id', $organization->id)->exists(),
                422,
            );
        }
        if (! empty($data['project_ids'])) {
            $projectIds = collect($data['project_ids'])->unique();
            abort_unless(
                Project::whereIn('id', $projectIds)
                    ->where('organization_id', $organization->id)
                    ->count() === $projectIds
                    ->count()
                    && $projectIds->every(fn (string $id) => $this->scopes->projectIds($request->user())->contains($id)),
                422,
                'Un projet sélectionné ne fait pas partie de votre périmètre.',
            );
        }
        return $data;
    }

    /** Vérifie les informations d’un service. */
    private function departmentData(Request $request, HealthFacility $facility, ?Department $department = null): array
    {
        return $request->validate([
            'code' => [
                'required',
                'alpha_dash',
                'max:50',
                Rule::unique('departments')->where('health_facility_id', $facility->id)->ignore($department?->id),
            ],
            'name' => FormFields::name(160),
            'department_type' => [
                'required',
                Rule::in(['clinical', 'pharmacy', 'laboratory', 'logistics', 'administration', 'other']),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /** Vérifie les informations d’une pharmacie. */
    private function pharmacyData(Request $request, HealthFacility $facility, ?Pharmacy $pharmacy = null): array
    {
        $data = $request->validate([
            'department_id' => ['nullable', 'uuid', 'exists:departments,id'],
            'code' => [
                'required',
                'alpha_dash',
                'max:50',
                Rule::unique('pharmacies')->where('health_facility_id', $facility->id)->ignore($pharmacy?->id),
            ],
            'name' => FormFields::name(160),
            'pharmacy_type' => ['required', Rule::in(['central', 'hospital', 'dispensary', 'community', 'other'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (! empty($data['department_id'])) {
            abort_unless($facility->departments()->whereKey($data['department_id'])->exists(), 422);
        }
        return $data;
    }

    /** Vérifie les informations d’un site. */
    private function siteData(Request $request, HealthFacility $facility, ?Site $site = null): array
    {
        $data = $request->validate([
            'department_id' => ['nullable', 'uuid', 'exists:departments,id'],
            'pharmacy_id' => ['nullable', 'uuid', 'exists:pharmacies,id'],
            'code' => [
                'required',
                'alpha_dash',
                'max:50',
                Rule::unique('sites')->where('health_facility_id', $facility->id)->ignore($site?->id),
            ],
            'name' => FormFields::name(160),
            'site_type' => [
                'required',
                Rule::in(['stock', 'dispensing', 'stock_and_dispensing', 'quarantine', 'other']),
            ],
            'location' => ['nullable', 'string', 'max:190'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (! empty($data['department_id'])) {
            abort_unless($facility->departments()->whereKey($data['department_id'])->exists(), 422);
        }
        if (! empty($data['pharmacy_id'])) {
            abort_unless($facility->pharmacies()->whereKey($data['pharmacy_id'])->exists(), 422);
        }
        return $data;
    }

    /** Vérifie que l’endroit choisi est à cette organisation. */
    private function validateTarget(Organization $organization, string $type, string $id): void
    {
        $valid = match ($type) {
            'organization' => $organization->id === $id,
            'project' => $organization->projects()->whereKey($id)->exists(),
            'facility' => $organization->healthFacilities()->whereKey($id)->exists(),
        };
        abort_unless($valid, 422, 'La cible ne dépend pas de cette organisation.');
    }

    /** Note la création au journal, puis répond. */
    private function created(Request $request, string $event, Model $model, string $key): JsonResponse
    {
        $this->audit->record($request, $event, $model, [], $model->toArray());
        return response()->json([$key => $model], 201);
    }

    /** Range aux archives un service, une pharmacie ou un site. */
    private function archiveChild(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Model $model,
        string $event,
    ): JsonResponse {
        $this->child($request, $organization, $facility, $model);
        $model->update(['is_active' => false]);
        $model->delete();
        $this->audit->record($request, $event, $model);
        return response()->json(status: 204);
    }

    /** Ressort des archives un service, une pharmacie ou un site. */
    private function restoreChild(
        Request $request,
        Organization $organization,
        HealthFacility $facility,
        Model $model,
        string $event,
        string $key,
    ): JsonResponse {
        $this->child($request, $organization, $facility, $model);
        $model->restore();
        $model->update(['is_active' => true]);
        $this->audit->record($request, $event, $model);
        return response()->json([$key => $model]);
    }
}
