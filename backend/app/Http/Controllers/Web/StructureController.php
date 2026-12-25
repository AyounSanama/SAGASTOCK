<?php

namespace App\Http\Controllers\Web;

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
use App\Services\UserScopeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Support\Facades\Gate;
use App\Support\FormFields;

/** Les FOSA et ce qu'il y a dedans : services, pharmacies, sites. */
class StructureController extends Controller
{
    public function __construct(private AuditService $audit, private UserScopeService $scopes) {}

    /** Trouve l’organisation de la personne, puis montre les FOSA. */
    public function home(Request $request): View
    {
        $this->allow($request, 'structures.view');
        $organizations = $this->scopes->organizations($request->user())->orderBy('name')->get();
        $organization = $request->filled('organization_id')
            ? $organizations->firstWhere('id', $request->string('organization_id')->toString())
            : ($organizations->firstWhere('id', $request->user()->organization_id) ?? $organizations->first());
        abort_if(! $organization, $request->filled('organization_id') ? 404 : 403);

        return $this->index($request, $organization);
    }

    /** Montre tous les sites de la personne. */
    public function sites(Request $request): View
    {
        $this->allow($request, 'dispensing_sites.view');
        $organizations = $this->scopes->organizations($request->user())->orderBy('name')->get();
        $organization = $request->filled('organization_id')
            ? $organizations->firstWhere('id', $request->string('organization_id')->toString())
            : ($organizations->firstWhere('id', $request->user()->organization_id) ?? $organizations->first());
        abort_if(! $organization, $request->filled('organization_id') ? 404 : 403);

        $facilities = $this->scopes->facilities($request->user())
            ->where('organization_id', $organization->id)
            ->with(['departments:id,health_facility_id,name', 'pharmacies:id,health_facility_id,name'])
            ->orderBy('name')->get();
        $base = $this->scopes->sites($request->user())->where('organization_id', $organization->id);
        $siteStats = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('is_active', true)->count(),
            'dispensing' => (clone $base)->whereIn('site_type', ['dispensing', 'stock_and_dispensing'])->count(),
            'facilities' => (clone $base)->distinct()->count('health_facility_id'),
        ];
        $sites = $this->scopes->sites($request->user())
            ->where('organization_id', $organization->id)
            ->with(['healthFacility:id,name,code', 'department:id,name', 'pharmacy:id,name'])
            ->when($request->string('search')->toString(), fn ($query, $search) => $query->whereContains(['name', 'code', 'location'], $search))
            ->when($request->filled('health_facility_id'), fn ($query) => $query->where('health_facility_id', $request->string('health_facility_id')->toString()))
            ->when($request->filled('site_type'), fn ($query) => $query->where('site_type', $request->string('site_type')->toString()))
            ->when($request->get('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->get('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')->paginate(12)->withQueryString();
        $archivedSites = Site::onlyTrashed()
            ->where('organization_id', $organization->id)
            ->whereIn('health_facility_id', $facilities->pluck('id'))
            ->with('healthFacility:id,name')->latest('deleted_at')->get();

        return view('sites.index', compact(
            'organizations', 'organization', 'facilities', 'sites', 'archivedSites', 'siteStats',
        ) + ['canManage' => $request->user()->hasPermission('structures.manage')]);
    }

    /** Montre les FOSA. */
    public function index(Request $request, Organization $organization): View
    {
        $this->allow($request, 'structures.view');
        $this->organization($request, $organization);
        $facilityIds = $this->scopes->facilityIds($request->user());
        $facilityBase = $organization->healthFacilities()->whereIn('id', $facilityIds);
        $facilityStats = [
            'total' => (clone $facilityBase)->count(),
            'active' => (clone $facilityBase)->where('is_active', true)->count(),
            'sites' => Site::whereIn('health_facility_id', (clone $facilityBase)->pluck('id'))->count(),
            'validated' => (clone $facilityBase)->where('validation_status', 'validated')->count(),
            'pending' => (clone $facilityBase)->where('validation_status', 'pending')->count(),
        ];
        $facilities = $organization->healthFacilities()->whereIn('id', $facilityIds)->with(['mission.country', 'projects:id,name', 'careLevels:id,name', 'targetPopulations:id', 'pathologies:id', 'departments', 'archivedDepartments', 'pharmacies.department', 'archivedPharmacies', 'sites.department', 'sites.pharmacy', 'archivedSites'])->withCount('sites')
            ->when($request->string('search')->toString(), fn ($query, $search) => $query->whereContains(['name', 'code'], $search))
            ->when($request->filled('mission_id'), fn ($query) => $query->where('mission_id', $request->string('mission_id')->toString()))
            ->when($request->filled('facility_type'), fn ($query) => $query->where('facility_type', $request->string('facility_type')->toString()))
            ->when($request->get('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->get('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')->paginate(10)->withQueryString();
        $archivedFacilities = $organization->healthFacilities()->onlyTrashed()->whereIn('id', $facilityIds)->latest('deleted_at')->get();
        $activations = ModuleActivation::where(function ($query) use ($organization) {
            $query->where(fn ($q) => $q->where('target_type', 'organization')->where('target_id', $organization->id))
                ->orWhere(fn ($q) => $q->where('target_type', 'project')->whereIn('target_id', $organization->projects()->pluck('id')))
                ->orWhere(fn ($q) => $q->where('target_type', 'facility')->whereIn('target_id', $organization->healthFacilities()->pluck('id')));
        })->get()->keyBy(fn ($item) => "{$item->target_type}:{$item->target_id}:{$item->module_code}");
        // AM-162 : choix de la FOSA limités à la configuration validée du projet (Admin Projet).
        $facilityOptions = null;
        if (app(\App\Services\GovernanceService::class)->roleCode($request->user()) === \App\Services\GovernanceService::PROJECT_ADMIN) {
            $project = app(\App\Services\HealthFacilityManagementService::class)->projectFor($request->user(), $organization);
            $facilityOptions = app(\App\Services\HealthFacilityConfigurationService::class)->options($project);
        }
        return view('structures.index', [
            'organization' => $organization, 'facilities' => $facilities, 'facilityOptions' => $facilityOptions,
            'organizations' => $this->scopes->organizations($request->user())->orderBy('name')->get(),
            'facilityStats' => $facilityStats,
            'archivedFacilities' => $archivedFacilities, 'activations' => $activations,
            'missions' => $organization->missions()->with('country')->orderBy('name')->get(),
            'projects' => $organization->projects()->whereIn('id', $this->scopes->projectIds($request->user()))->orderBy('name')->get(),
            'moduleCodes' => [
                'references' => ['name' => 'Gestion des médicaments', 'icon' => '💊', 'description' => 'Catalogue, référentiels et produits médicaux.'],
                'stocks' => ['name' => 'Stock de médicaments', 'icon' => '▤', 'description' => 'Lots, mouvements, niveaux et traçabilité.'],
                'receptions' => ['name' => 'Réceptions pharmaceutiques', 'icon' => '↓', 'description' => 'Contrôle et enregistrement des réceptions.'],
                'dispensing' => ['name' => 'Dispensation des médicaments', 'icon' => '✚', 'description' => 'Remise sécurisée des traitements aux patients.'],
                'inventories' => ['name' => 'Inventaires de pharmacie', 'icon' => '✓', 'description' => 'Comptages physiques et rapprochements.'],
                'orders' => ['name' => 'Commandes de réapprovisionnement', 'icon' => '🛒', 'description' => 'Besoins, commandes et circuits d’approbation.'],
                'alerts' => ['name' => 'Alertes et notifications', 'icon' => '!', 'description' => 'Stock faible, péremptions et événements critiques.'],
                'reports' => ['name' => 'Rapports et statistiques', 'icon' => '↗', 'description' => 'Indicateurs, analyses et rapports opérationnels.'],
            ],
        ]);
    }

    /**
     * L'ancienne page « Nouvelle formation sanitaire » n'est plus utilisée :
     * on renvoie vers la page actuelle des FOSA, où se trouve le bouton « Ajouter ».
     */
    public function createFacility(Request $request, Organization $organization): RedirectResponse
    {
        $this->manage($request, $organization);

        return redirect()->route('modules.health-facilities', ['organization_id' => $organization->id]);
    }

    /** Crée une FOSA, après avoir vérifié les informations. */
    public function storeFacility(SaveHealthFacilityRequest $request, Organization $organization): RedirectResponse
    {
        $facility = app(\App\Services\HealthFacilityManagementService::class)->declare($request, $organization);
        $this->audit->record($request, 'facility.created', $facility, [], $facility->toArray());
        // On revient d'où l'on vient : l'Admin Projet n'a pas accès à la page générale des structures.
        return back(fallback: route('modules.health-facilities'))->with('status', 'Formation sanitaire créée avec succès.');
    }

    /** Modifie la FOSA. */
    public function updateFacility(SaveHealthFacilityRequest $request, Organization $organization, HealthFacility $facility): RedirectResponse
    {
        $old = $facility->toArray();
        app(\App\Services\HealthFacilityManagementService::class)->update($request, $facility);
        $this->audit->record($request, 'facility.updated', $facility, $old, $facility->fresh()->toArray());
        return back()->with('status', 'Formation sanitaire mise à jour.');
    }

    /** Range la FOSA aux archives. Rien n’est effacé. */
    public function archiveFacility(Request $request, Organization $organization, HealthFacility $facility): RedirectResponse
    {
        $this->manageFacility($request, $organization, $facility);
        $facility->update(['is_active' => false]); $facility->delete();
        $this->audit->record($request, 'facility.archived', $facility);
        return back()->with('status', 'Formation sanitaire archivée.');
    }

    /** Ressort la FOSA des archives. */
    public function restoreFacility(Request $request, Organization $organization, string $facility): RedirectResponse
    {
        $this->manage($request, $organization);
        $model = $organization->healthFacilities()->onlyTrashed()->findOrFail($facility);
        // La FOSA d’un autre projet ne se ressort pas : « introuvable ».
        Gate::authorize('update', $model);
        $model->restore(); $model->update(['is_active' => true]);
        $this->audit->record($request, 'facility.restored', $model);
        return back()->with('status', 'Formation sanitaire restaurée.');
    }

    /** Crée un service, après avoir vérifié les informations. */
    public function storeDepartment(Request $request, Organization $organization, HealthFacility $facility): RedirectResponse
    {
        $this->manageFacility($request, $organization, $facility);
        $model = $facility->departments()->create($this->departmentData($request, $facility));
        return $this->saved($request, $model, 'department.created', 'Département créé.');
    }
    /** Modifie le service. */
    public function updateDepartment(Request $request, Organization $organization, HealthFacility $facility, Department $department): RedirectResponse
    {
        $this->manageChild($request, $organization, $facility, $department);
        $department->update($this->departmentData($request, $facility, $department));
        return $this->saved($request, $department, 'department.updated', 'Département mis à jour.');
    }
    /** Range le service aux archives. Rien n’est effacé. */
    public function archiveDepartment(Request $request, Organization $organization, HealthFacility $facility, Department $department): RedirectResponse
    { return $this->archiveChild($request, $organization, $facility, $department, 'department.archived', 'Département archivé.'); }
    /** Ressort le service des archives. */
    public function restoreDepartment(Request $request, Organization $organization, HealthFacility $facility, string $department): RedirectResponse
    { return $this->restoreChild($request, $organization, $facility, Department::onlyTrashed()->findOrFail($department), 'department.restored', 'Département restauré.'); }

    /** Crée une pharmacie, après avoir vérifié les informations. */
    public function storePharmacy(Request $request, Organization $organization, HealthFacility $facility): RedirectResponse
    {
        $this->manageFacility($request, $organization, $facility);
        $model = $facility->pharmacies()->create($this->pharmacyData($request, $facility));
        return $this->saved($request, $model, 'pharmacy.created', 'Pharmacie créée.');
    }
    /** Modifie la pharmacie. */
    public function updatePharmacy(Request $request, Organization $organization, HealthFacility $facility, Pharmacy $pharmacy): RedirectResponse
    {
        $this->manageChild($request, $organization, $facility, $pharmacy);
        $pharmacy->update($this->pharmacyData($request, $facility, $pharmacy));
        return $this->saved($request, $pharmacy, 'pharmacy.updated', 'Pharmacie mise à jour.');
    }
    /** Range la pharmacie aux archives. Rien n’est effacé. */
    public function archivePharmacy(Request $request, Organization $organization, HealthFacility $facility, Pharmacy $pharmacy): RedirectResponse
    { return $this->archiveChild($request, $organization, $facility, $pharmacy, 'pharmacy.archived', 'Pharmacie archivée.'); }
    /** Ressort la pharmacie des archives. */
    public function restorePharmacy(Request $request, Organization $organization, HealthFacility $facility, string $pharmacy): RedirectResponse
    { return $this->restoreChild($request, $organization, $facility, Pharmacy::onlyTrashed()->findOrFail($pharmacy), 'pharmacy.restored', 'Pharmacie restaurée.'); }

    /** Crée un site, après avoir vérifié les informations. */
    public function storeSite(Request $request, Organization $organization, HealthFacility $facility): RedirectResponse
    {
        $this->manageFacility($request, $organization, $facility);
        $model = $facility->sites()->create([
            ...$this->siteData($request, $facility),
            'organization_id' => $organization->id,
        ]);
        return $this->saved($request, $model, 'site.created', 'Site créé.');
    }

    /** Crée un site depuis la page des sites, après avoir vérifié les informations. */
    public function storeWorkspaceSite(Request $request, Organization $organization): RedirectResponse
    {
        $this->manage($request, $organization);
        $request->validate(['health_facility_id' => ['required', 'uuid', 'exists:health_facilities,id']]);
        $facility = $this->scopes->facilities($request->user())
            ->where('organization_id', $organization->id)
            ->findOrFail($request->string('health_facility_id')->toString());
        $model = $facility->sites()->create([
            ...$this->siteData($request, $facility),
            'organization_id' => $organization->id,
        ]);

        return $this->saved($request, $model, 'site.created', 'Site de dispensation créé avec succès.');
    }
    /** Modifie le site. */
    public function updateSite(Request $request, Organization $organization, HealthFacility $facility, Site $site): RedirectResponse
    {
        $this->manageChild($request, $organization, $facility, $site);
        $site->update($this->siteData($request, $facility, $site));
        return $this->saved($request, $site, 'site.updated', 'Site mis à jour.');
    }
    /** Range le site aux archives. Rien n’est effacé. */
    public function archiveSite(Request $request, Organization $organization, HealthFacility $facility, Site $site): RedirectResponse
    { return $this->archiveChild($request, $organization, $facility, $site, 'site.archived', 'Site archivé.'); }
    /** Ressort le site des archives. */
    public function restoreSite(Request $request, Organization $organization, HealthFacility $facility, string $site): RedirectResponse
    { return $this->restoreChild($request, $organization, $facility, Site::onlyTrashed()->findOrFail($site), 'site.restored', 'Site restauré.'); }

    /** Allume ou éteint un module à un endroit. */
    public function activation(Request $request, Organization $organization): RedirectResponse
    {
        $this->allow($request, 'modules.manage'); $this->organization($request, $organization);
        $data = $request->validate([
            'target' => ['required', 'string'], 'module_code' => ['required', Rule::in(['references','stocks','receptions','dispensing','inventories','orders','alerts','reports'])],
            'is_enabled' => ['required', 'boolean'],
        ]);
        [$type, $id] = array_pad(explode(':', $data['target'], 2), 2, null);
        abort_unless($id && in_array($type, ['organization','project','facility'], true), 422);
        $valid = match($type) {
            'organization' => $id === $organization->id,
            'project' => $organization->projects()->whereKey($id)->exists(),
            'facility' => $organization->healthFacilities()->whereKey($id)->exists(),
        };
        abort_unless($valid, 422, 'Périmètre invalide.');
        $activation = ModuleActivation::updateOrCreate(
            ['target_type'=>$type,'target_id'=>$id,'module_code'=>$data['module_code']],
            ['is_enabled'=>$data['is_enabled'],'updated_by'=>$request->user()->id],
        );
        $this->audit->record($request, 'module.activation_updated', $activation, [], $activation->toArray());
        return back()->with('status', 'Activation du module mise à jour.');
    }

    /** Vérifie les informations d’une FOSA. */
    private function facilityData(Request $request, Organization $organization, ?HealthFacility $facility=null): array
    {
        $data=$request->validate([
            'mission_id'=>['nullable','uuid','exists:missions,id'],'project_ids'=>['nullable','array'],'project_ids.*'=>['uuid','exists:projects,id'],
            'code'=>['required','alpha_dash','max:50',Rule::unique('health_facilities')->where('organization_id',$organization->id)->ignore($facility?->id)],
            'name'=>['required','string','max:180'],'facility_type'=>['required',Rule::in(['hospital','health_center','clinic','warehouse','community','other'])],
            'care_level'=>['nullable','string','max:50'],'email'=>['nullable','email','max:190'],'phone'=>['nullable','string','max:40'],'address'=>['nullable','string','max:1000'],'is_active'=>['nullable','boolean'],
        ]);
        if(!empty($data['mission_id']))abort_unless(Mission::whereKey($data['mission_id'])->where('organization_id',$organization->id)->exists(),422);
        if(!empty($data['project_ids'])){$projectIds=collect($data['project_ids'])->unique();abort_unless(Project::whereIn('id',$projectIds)->where('organization_id',$organization->id)->count()===$projectIds->count()&&$projectIds->every(fn(string $id)=>$this->scopes->projectIds($request->user())->contains($id)),422,'Un projet sélectionné ne fait pas partie de votre périmètre.');}
        $data['is_active']=$request->boolean('is_active',true); return $data;
    }
    /** Vérifie les informations d’un service. */
    private function departmentData(Request $request, HealthFacility $facility, ?Department $model=null):array{$data=$request->validate(['code'=>['required','alpha_dash','max:50',Rule::unique('departments')->where('health_facility_id',$facility->id)->ignore($model?->id)],'name'=>FormFields::name(160),'department_type'=>['required',Rule::in(['clinical','pharmacy','laboratory','logistics','administration','other'])],'is_active'=>['nullable','boolean']]);$data['is_active']=$request->boolean('is_active',true);return $data;}
    /** Vérifie les informations d’une pharmacie. */
    private function pharmacyData(Request $request, HealthFacility $facility, ?Pharmacy $model=null):array{$data=$request->validate(['department_id'=>['nullable','uuid','exists:departments,id'],'code'=>['required','alpha_dash','max:50',Rule::unique('pharmacies')->where('health_facility_id',$facility->id)->ignore($model?->id)],'name'=>FormFields::name(160),'pharmacy_type'=>['required',Rule::in(['central','hospital','dispensary','community','other'])],'is_active'=>['nullable','boolean']]);if(!empty($data['department_id']))abort_unless($facility->departments()->whereKey($data['department_id'])->exists(),422);$data['is_active']=$request->boolean('is_active',true);return $data;}
    /** Vérifie les informations d’un site. */
    private function siteData(Request $request, HealthFacility $facility, ?Site $model=null):array{$data=$request->validate(['department_id'=>['nullable','uuid','exists:departments,id'],'pharmacy_id'=>['nullable','uuid','exists:pharmacies,id'],'code'=>['required','alpha_dash','max:50',Rule::unique('sites')->where('health_facility_id',$facility->id)->ignore($model?->id)],'name'=>FormFields::name(160),'site_type'=>['required',Rule::in(['stock','dispensing','stock_and_dispensing','quarantine','other'])],'location'=>['nullable','string','max:190'],'is_active'=>['nullable','boolean']]);if(!empty($data['department_id']))abort_unless($facility->departments()->whereKey($data['department_id'])->exists(),422);if(!empty($data['pharmacy_id']))abort_unless($facility->pharmacies()->whereKey($data['pharmacy_id'])->exists(),422);$data['is_active']=$request->boolean('is_active',true);return $data;}
    /** Retrouve l’organisation de la personne. */
    private function organization(Request $request,Organization $organization):void{abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(),404);}
    /** Vérifie que la personne a le droit de modifier. */
    private function manage(Request $request,Organization $organization):void{$this->allow($request,'structures.manage');$this->organization($request,$organization);}
    /** Vérifie le droit de modifier cette FOSA. */
    private function manageFacility(Request $request,Organization $organization,HealthFacility $facility):void{$this->manage($request,$organization);abort_unless($facility->organization_id===$organization->id,404);Gate::authorize('update',$facility);}
    /** Vérifie le droit de modifier un élément de cette FOSA. */
    private function manageChild(Request $request,Organization $organization,HealthFacility $facility,Model $model):void{$this->manageFacility($request,$organization,$facility);abort_unless($model->health_facility_id===$facility->id,404);}
    /** Note au journal, puis revient à la page avec un message. */
    private function saved(Request $request,Model $model,string $event,string $message):RedirectResponse{$this->audit->record($request,$event,$model,[],$model->toArray());return back()->with('status',$message);}
    /** Range aux archives un service, une pharmacie ou un site. */
    private function archiveChild(Request $request,Organization $organization,HealthFacility $facility,Model $model,string $event,string $message):RedirectResponse{$this->manageChild($request,$organization,$facility,$model);$model->update(['is_active'=>false]);$model->delete();return $this->saved($request,$model,$event,$message);}
    /** Ressort des archives un service, une pharmacie ou un site. */
    private function restoreChild(Request $request,Organization $organization,HealthFacility $facility,Model $model,string $event,string $message):RedirectResponse{$this->manageChild($request,$organization,$facility,$model);$model->restore();$model->update(['is_active'=>true]);return $this->saved($request,$model,$event,$message);}
    /** Refuse si la personne n’a pas le droit demandé. */
    private function allow(Request $request,string $permission):void{abort_unless($request->user()?->hasPermission($permission),403);}
}
