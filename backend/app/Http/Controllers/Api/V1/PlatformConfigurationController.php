<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ValidatesPlatformSettings;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationEffectiveConfiguration;
use App\Services\AuditService;
use App\Services\PlatformStandardAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** L'aide de l'Admin Sago aux organisations, pour le téléphone. */
class PlatformConfigurationController extends Controller
{
    use ValidatesPlatformSettings;
    private const CATEGORIES = [
        'general' => 'Général',
        'access' => 'Accès & rôles',
        'security' => 'Sécurité',
        'synchronization' => 'Synchronisation',
        'platform' => 'Paramètres plateforme',
    ];

    public function __construct(
        private readonly PlatformStandardAssignmentService $assignments,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * Rend les chiffres de la page d’accueil.
     *
     * Adresse : GET /platform-configuration.
     * Qui : Admin Sago (droit « platform_standards.view »).
     * Téléphone : page « Configuration PharmaCare ».
     * Site : page « Configuration PharmaCare ».
     * Change : rien, on lit seulement.
     * Protection : l’Admin Sago seulement, et jamais les données de soins.
     */
    public function home(): JsonResponse
    {
        $total = OrganizationEffectiveConfiguration::where('status', 'active')->count();
        $synced = OrganizationEffectiveConfiguration::where('status', 'active')
            ->where('synchronization_status', 'synced')
            ->count();

        return response()->json([
            'stats' => [
                'organizations' => Organization::count(),
                'active' => Organization::where('is_active', true)->count(),
                'interventions' => OrganizationEffectiveConfiguration::count(),
                'pending' => OrganizationEffectiveConfiguration::where('synchronization_status', 'pending')->count(),
                'compliance' => $total ? (int) round(($synced / $total) * 100) : 0,
            ],
            'distribution' => OrganizationEffectiveConfiguration::selectRaw('configuration_category, count(*) aggregate')
                ->groupBy('configuration_category')
                ->pluck('aggregate', 'configuration_category'),
            'recent' => $this->historyQuery()->limit(5)->get()->map(fn ($item) => $this->historyResource($item)),
        ]);
    }

    /**
     * Montre les organisations à aider.
     *
     * Adresse : GET /platform-configuration/organizations.
     * Qui : Admin Sago (droit « platform_standards.view »).
     * Téléphone : page « Assistance aux organisations ».
     * Site : page « Assistance aux organisations ».
     * Change : rien, on lit seulement.
     * Protection : l’Admin Sago seulement, et jamais les données de soins.
     */
    public function organizations(Request $request): JsonResponse
    {
        $query = Organization::with([
            'countries:id,name,iso2',
            'users' => fn ($q) => $q->whereHas(
                'roles',
                fn ($r) => $r->where('code', 'coordination_admin'),
            )->select('users.id', 'users.organization_id', 'users.name'),
            'effectiveConfigurations' => fn ($q) => $q->where('status', 'active')->latest('configuration_version'),
        ]);
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->whereContains(['name', 'code'], $term);
        }
        if (in_array($request->input('access_type'), ['single_country', 'multi_country'], true)) {
            $query->where('geographic_access_type', $request->input('access_type'));
        }
        if ($request->filled('status')) {
            $query->where('is_active', $request->input('status') === 'active');
        }

        return response()->json(['data' => $query->orderBy('name')->orderBy('id')->paginate(20)->through(fn ($org) => [
            'id' => $org->id,
            'name' => $org->name,
            'code' => $org->code,
            'access_type' => $org->geographic_access_type,
            'countries' => $org->countries->map->only(['id', 'name', 'iso2'])->values(),
            'admin_coordination' => $org->users->first()?->name,
            'is_active' => $org->is_active,
            'configuration_version' => optional($org->effectiveConfigurations->sortByDesc('configuration_version')->first())->configuration_version,
        ])]);
    }

    /**
     * Montre une organisation et ses réglages.
     *
     * Adresse : GET /platform-configuration/organizations/{organization}.
     * Qui : Admin Sago (droit « platform_standards.view »).
     * Téléphone : la fiche d’une organisation à aider.
     * Site : la fiche d’une organisation à aider.
     * Change : rien, on lit seulement.
     * Protection : l’Admin Sago seulement, et jamais les données de soins.
     */
    public function organization(Organization $organization): JsonResponse
    {
        $organization->load([
            'countries:id,name,iso2',
            'users' => fn ($q) => $q->whereHas(
                'roles',
                fn ($r) => $r->where('code', 'coordination_admin'),
            )->select('users.id', 'users.organization_id', 'users.name'),
            'effectiveConfigurations' => fn ($q) => $q->where('status', 'active')->latest('configuration_version'),
        ]);

        return response()->json([
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'code' => $organization->code,
                'access_type' => $organization->geographic_access_type,
                'countries' => $organization->countries->map->only(['id', 'name', 'iso2'])->values(),
                'admin_coordination' => $organization->users->first()?->name,
                'is_active' => $organization->is_active,
            ],
            'categories' => collect(self::CATEGORIES)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'configuration' => $organization->effectiveConfigurations->firstWhere('configuration_category', $key),
            ])->values(),
        ]);
    }

    /**
     * Montre les changements déjà faits.
     *
     * Adresse : GET /platform-configuration/history.
     * Qui : Admin Sago (droit « platform_standards.view »).
     * Téléphone : page « Historique des interventions ».
     * Site : page « Historique des interventions ».
     * Change : rien, on lit seulement.
     * Protection : l’Admin Sago seulement, et jamais les données de soins.
     */
    public function history(Request $request): JsonResponse
    {
        $query = $this->historyQuery();
        if ($request->filled('organization_id')) {
            $query->where('organization_id', $request->input('organization_id'));
        }
        if (array_key_exists((string) $request->input('category'), self::CATEGORIES)) {
            $query->where('configuration_category', $request->input('category'));
        }
        if (in_array($request->input('status'), ['pending', 'synced', 'error'], true)) {
            $query->where('synchronization_status', $request->input('status'));
        }

        return response()->json(['data' => $query->paginate(20)->through(fn ($item) => $this->historyResource($item))]);
    }

    /**
     * Montre ce qui va changer, sans rien enregistrer.
     *
     * Adresse : POST /platform-configuration/organizations/{organization}/preview.
     * Qui : Admin Sago (droit « platform_standards.view » et « standards.assign »).
     * Téléphone : feuille de réglage, avant d’appliquer.
     * Site : page d’assistance, avant de publier.
     * Change : rien : on montre seulement ce qui va changer.
     * Protection : l’Admin Sago seulement, et jamais les données de soins. L’organisation doit être active.
     */
    public function preview(Request $request, Organization $organization): JsonResponse
    {
        $data = $request->validate(['category' => [
            'required',
            Rule::in(PlatformStandardAssignmentService::MANUAL_CATEGORIES),
        ]]);
        abort_unless($organization->is_active, 404);
        $settings = $this->validatedSettings($request, $data['category']);

        return response()->json(['preview' => $this->assignments->previewManual($organization, $data['category'], $settings)]);
    }

    /**
     * Applique les réglages à l’organisation.
     *
     * Adresse : POST /platform-configuration/organizations/{organization}/apply.
     * Qui : Admin Sago (droit « platform_standards.view » et « standards.assign »).
     * Téléphone : feuille de réglage, appliquer.
     * Site : page d’assistance, publier.
     * Change : une nouvelle version des réglages de l’organisation. C’est noté au journal, avec les champs
     *   changés.
     * Protection : l’Admin Sago seulement, et jamais les données de soins. Les réglages permis sont une liste
     *   fermée.
     */
    public function apply(Request $request, Organization $organization): JsonResponse
    {
        $data = $request->validate(['category' => [
            'required',
            Rule::in(PlatformStandardAssignmentService::MANUAL_CATEGORIES),
        ]]);
        abort_unless($organization->is_active, 404);
        $settings = $this->validatedSettings($request, $data['category']);
        $preview = $this->assignments->previewManual($organization, $data['category'], $settings);
        $effective = $this->assignments->publishManual($organization, $data['category'], $settings, $request->user());
        $this->audit->record($request, 'organization_configuration.applied', $effective, [], [
            'organization_id' => $organization->id,
            'configuration_category' => $data['category'],
            'previous_version' => $preview['current_configuration_version'],
            'new_version' => $this->assignments->configurationVersionLabel($effective->configuration_version),
            'changed_fields' => $effective->changes,
            'synchronization_status' => $effective->synchronization_status,
        ]);

        return response()->json(
            [
                'message' => 'Configuration appliquée et mise en attente de synchronisation.',
                'configuration' => $effective->fresh(),
            ],
            201,
        );
    }

    /** La liste des changements, avec les noms utiles. */
    private function historyQuery(): Builder
    {
        return OrganizationEffectiveConfiguration::with([
            'organization:id,name,geographic_access_type',
            'appliedBy:id,name',
        ])->latest('effective_at')->orderBy('id');
    }

    /** Prépare une ligne de l’historique pour le téléphone. */
    private function historyResource($item): array
    {
        return [
            'id' => $item->id,
            'organization' => $item->organization?->name,
            'access_type' => $item->organization?->geographic_access_type,
            'category' => $item->configuration_category,
            'category_label' => self::CATEGORIES[$item->configuration_category] ?? 'Configuration',
            'action' => $item->intervention_action,
            'version' => 'v1.'.max(0, $item->configuration_version - 1),
            'author' => $item->appliedBy?->name ?? 'Système',
            'status' => $item->synchronization_status,
            'changes' => $item->changes ?? [],
            'created_at' => $item->effective_at,
        ];
    }
}
