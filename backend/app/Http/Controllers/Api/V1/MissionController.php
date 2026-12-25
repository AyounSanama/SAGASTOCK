<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksOrganizationAccess;
use App\Http\Controllers\Concerns\DeniesCoordinationMutation;
use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\Organization;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Les coordinations (appelées « Mission » dans le code). */
class MissionController extends Controller
{
    use DeniesCoordinationMutation;
    use ChecksOrganizationAccess;

    public function __construct(private AuditService $audit, private UserScopeService $scopes)
    {
    }

    /**
     * Montre les coordinations.
     *
     * Adresse : GET /organizations/{organization}/missions.
     * Qui : Coordination (lecture seule comprise) (droit « missions.view »).
     * Téléphone : page « Missions ».
     * Site : page « Missions » et « Ma Coordination ».
     * Change : rien, on lit seulement.
     * Protection : la Coordination ne voit que ses missions.
     */
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->accessible($request, $organization);
        $missionIds = $this->scopes->coordinationMissionIds($request->user());
        $isCoordination = app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::COORDINATION_ADMIN;
        $missions = $organization->missions()
            ->when($isCoordination, fn ($query) => $query->whereIn('id', $missionIds))
            ->with('country:id,iso2,name')
            ->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'code'], $search))
            ->when(
                $request->filled('country_id'),
                fn ($query) => $query->where('country_id', $request->string('country_id')->toString()),
            )
            ->when($request->get('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->get('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')->paginate(20);

        return response()->json($missions);
    }

    /**
     * Montre les coordinations rangées aux archives.
     *
     * Adresse : GET /organizations/{organization}/missions-archived.
     * Qui : aucun rôle aujourd’hui (droit « missions.view »).
     * Téléphone : page « Missions », les archives (bouton caché aujourd’hui).
     * Site : page « Missions ».
     * Change : rien, on lit seulement.
     * Protection : personne ne peut le faire aujourd’hui : les coordinations naissent avec l’organisation, créée
     *   par Sago.
     */
    public function archived(Request $request, Organization $organization): JsonResponse
    {
        $this->accessible($request, $organization);
        $this->denyCoordinationMutation($request);
        $missions = $organization->missions()->onlyTrashed()->with('country:id,iso2,name')
            ->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'code'], $search))
            ->latest('deleted_at')->paginate(20);

        return response()->json($missions);
    }

    /**
     * Crée une coordination, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/missions.
     * Qui : aucun rôle aujourd’hui (droit « missions.manage »).
     * Téléphone : bouton « Ajouter une mission » (bouton caché aujourd’hui).
     * Site : page « Missions ».
     * Change : une nouvelle mission. C’est noté au journal.
     * Protection : personne ne peut le faire aujourd’hui : les coordinations naissent avec l’organisation, créée
     *   par Sago.
     */
    public function store(Request $request, Organization $organization): JsonResponse
    {
        $this->denyCoordinationMutation($request);
        $this->accessible($request, $organization);
        $mission = $organization->missions()->create($this->validated($request, $organization));
        $this->audit->record($request, 'mission.created', $mission, [], $mission->only([
            'organization_id', 'country_id', 'code', 'name', 'starts_on',
            'ends_on', 'address', 'manager_name', 'phone', 'email',
            'description', 'is_active',
        ]));

        return response()->json(['mission' => $mission->load('country:id,iso2,name')], 201);
    }

    /**
     * Modifie une coordination.
     *
     * Adresse : PUT /organizations/{organization}/missions/{mission}.
     * Qui : aucun rôle aujourd’hui (droit « missions.manage »).
     * Téléphone : page « Missions » (bouton caché aujourd’hui).
     * Site : page « Missions ».
     * Change : la fiche de la mission. C’est noté au journal, avant et après.
     * Protection : personne ne peut le faire aujourd’hui : les coordinations naissent avec l’organisation, créée
     *   par Sago.
     */
    public function update(Request $request, Organization $organization, Mission $mission): JsonResponse
    {
        $this->denyCoordinationMutation($request);
        $this->accessible($request, $organization);
        abort_unless($mission->organization_id === $organization->id, 404);
        $old = $mission->only([
            'country_id', 'code', 'name', 'starts_on', 'ends_on', 'address',
            'manager_name', 'phone', 'email', 'description', 'is_active',
        ]);
        $mission->update($this->validated($request, $organization, $mission));
        $this->audit->record($request, 'mission.updated', $mission, $old, $mission->only(array_keys($old)));

        return response()->json(['mission' => $mission->load('country:id,iso2,name')]);
    }

    /**
     * Range une coordination aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/missions/{mission}.
     * Qui : aucun rôle aujourd’hui (droit « missions.manage »).
     * Téléphone : page « Missions » (bouton caché aujourd’hui).
     * Site : page « Missions ».
     * Change : la mission est rangée aux archives. C’est noté au journal.
     * Protection : personne ne peut le faire aujourd’hui : les coordinations naissent avec l’organisation, créée
     *   par Sago.
     */
    public function destroy(Request $request, Organization $organization, Mission $mission): JsonResponse
    {
        $this->denyCoordinationMutation($request);
        $this->accessible($request, $organization);
        abort_unless($mission->organization_id === $organization->id, 404);
        $mission->delete();
        $this->audit->record($request, 'mission.archived', $mission);

        return response()->json(status: 204);
    }

    /**
     * Ressort une coordination des archives.
     *
     * Adresse : POST /organizations/{organization}/missions/archived/{mission}/restore.
     * Qui : aucun rôle aujourd’hui (droit « missions.manage »).
     * Téléphone : page « Missions » (bouton caché aujourd’hui).
     * Site : page « Missions ».
     * Change : la mission revient. C’est noté au journal.
     * Protection : personne ne peut le faire aujourd’hui : les coordinations naissent avec l’organisation, créée
     *   par Sago.
     */
    public function restore(Request $request, Organization $organization, string $mission): JsonResponse
    {
        $this->denyCoordinationMutation($request);
        $this->accessible($request, $organization);
        $model = $organization->missions()->onlyTrashed()->findOrFail($mission);
        $model->restore();
        $model->update(['is_active' => true]);
        $this->audit->record($request, 'mission.restored', $model);

        return response()->json(['mission' => $model->load('country')]);
    }

    /** Vérifie les informations écrites dans le formulaire. */
    private function validated(Request $request, Organization $organization, ?Mission $mission = null): array
    {
        return $request->validate([
            'country_id' => [
                'required', 'uuid',
                Rule::exists('country_organization', 'country_id')->where('organization_id', $organization->id),
            ],
            'code' => [
                'required',
                'alpha_dash',
                'max:40',
                Rule::unique('missions')->where('organization_id', $organization->id)->ignore($mission?->id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'address' => ['nullable', 'string', 'max:1000'],
            'manager_name' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
