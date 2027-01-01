<?php

namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Concerns\ReadsStandardListContext;
use App\Http\Controllers\Controller;
use App\Models\HealthFacility;
use App\Models\Product;
use App\Models\ProductStandardMapping;
use App\Models\Project;
use App\Models\StandardList;
use App\Services\AuditService;
use App\Services\FacilityListService;
use App\Services\GovernanceService;
use App\Services\StandardListGenerationService;
use App\Services\StandardListOverview;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** La Liste Standard d'un projet : créer, corriger, publier. */
class ProjectStandardListController extends Controller
{
    use ReadsStandardListContext;

    public function __construct(
        private UserScopeService $scopes,
        private StandardListGenerationService $generator,
        private AuditService $audit,
        private GovernanceService $governance,
        private FacilityListService $facilityLists,
    ) {
    }

    /**
     * Montre tous les projets, avec l’état de leur Liste Standard.
     *
     * Adresse : GET /standard-lists.
     * Qui : Coordination (lecture seule comprise) et Admin Projet (droit « standard_lists.view »).
     * Téléphone : page « Listes », les projets rangés par état.
     * Site : page « Listes standard » (même calcul, dans StandardListOverview).
     * Change : rien, on lit seulement.
     * Protection : chacun ne voit que ses projets. Une FOSA est refusée : elle verrait qu’un brouillon existe.
     */
    public function overview(Request $request, StandardListOverview $overview): JsonResponse
    {
        abort_if($this->governance->isSiteRole($request->user()), 403);

        return response()->json(['data' => $overview->rows($request->user())->map(fn (array $row) => [
            'id' => $row['project']->id,
            'name' => $row['project']->name,
            'code' => $row['project']->code,
            'mission_id' => $row['project']->mission_id,
            'state' => $row['state'],
            'group' => $row['group'],
            'can_manage' => $row['canManage'],
            'facilities_count' => $row['project']->health_facilities_count,
            'products_count' => $row['version']?->products_count ?? 0,
            'version_number' => $row['version']?->version_number,
            'published_at' => $row['version']?->published_at,
            // Le nom et le code de la liste, pour remplir le formulaire.
            'list' => $row['list']?->only(['id', 'code', 'name']),
        ])]);
    }

    /**
     * Montre la Liste Standard du projet.
     *
     * Adresse : GET /projects/{project}/standard-list.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit «
     *   standard_lists.view »).
     * Téléphone : page « Liste standard ».
     * Site : page « Listes standards », la liste du projet.
     * Change : rien, on lit seulement.
     * Protection : une FOSA ne reçoit que la liste publiée de ses projets, jamais le brouillon. Elle ne voit
     *   que ses propres articles retirés.
     */
    public function show(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('viewStandardList', $project);
        if ($this->governance->isSiteRole($request->user())) {
            return $this->publishedOnly($request, $project);
        }
        $list = StandardList::where('scope_type', 'project')
            ->where('scope_id', $project->id)
            ->with(['versions' => fn ($q) => $q->with([
                'products.baseUnit',
                'products.dosageForm',
                'products.category',
            ])->latest('version_number')])
            ->first();
        $published = $list?->versions->firstWhere('status', 'published');
        return response()->json([
            'project' => $project->load('mission.country'),
            'list' => $list,
            'options' => $this->generator->options($project->organization),
            'project_context' => $this->generator->withProjectDefaults($project, []),
            'needs_regeneration' => $this->generator->needsRegeneration($project, $published),
            'facilities' => $this->facilityLists->facilities($request->user(), $project),
        ]);
    }

    /**
     * Retire ou remet des articles pour une seule FOSA.
     *
     * Adresse : PUT /projects/{project}/standard-list/facilities/{facility}.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : « Listes standard », « Par FOSA ».
     * Site : la liste du projet, « Par FOSA », bouton « Ajuster ».
     * Change : cette FOSA ne reçoit plus les articles retirés ; elle finit ce qu’elle a en stock. Les autres
     *   FOSA ne changent pas. Le Responsable FOSA et l’Admin Projet sont prévenus. C’est noté au journal.
     * Protection : seule la Coordination modifie, et seulement pour les FOSA de ses projets. Le motif est
     *   obligatoire. L’article doit être dans la liste publiée.
     */
    public function adjustFacility(Request $request, Project $project, HealthFacility $facility): JsonResponse
    {
        $this->manage($request, $project);

        return response()->json(['facility' => $this->facilityLists->change($request, $project, $facility)]);
    }

    /**
     * Propose les produits reliés aux choix du projet.
     *
     * Adresse : POST /projects/{project}/standard-list/generate.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : page « Liste standard », bouton « Proposer les produits ».
     * Site : la liste du projet, proposer les produits.
     * Change : rien : c’est une proposition, on n’enregistre pas encore.
     * Protection : seule la Coordination modifie, et seulement pour ses projets.
     */
    public function generate(Request $request, Project $project): JsonResponse
    {
        $this->manage($request, $project);
        $context = $this->standardListContext($request, $project);
        return response()->json(['products' => $this->generator->generate($project, $context), 'context' => $context]);
    }

    /**
     * Enregistre la liste choisie, en brouillon.
     *
     * Adresse : POST /projects/{project}/standard-list.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : « Liste standard du projet », enregistrer.
     * Site : la liste du projet, enregistrer.
     * Change : une nouvelle version, en brouillon. L’ancienne reste gardée. C’est noté au journal.
     * Protection : seule la Coordination modifie, et seulement pour ses projets. Tous les produits doivent être à
     *   l’organisation. Tout est enregistré, ou rien.
     */
    public function save(Request $request, Project $project): JsonResponse
    {
        $this->manage($request, $project);
        $context = $this->standardListContext($request, $project);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:60'],
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['uuid', 'distinct'],
        ]);
        abort_unless(
            $project->organization->products()
                ->whereIn('id', $data['product_ids'])
                ->count() === count($data['product_ids']),
            422,
            'Un produit ne dépend pas de cette organisation.',
        );
        $list = DB::transaction(function () use ($project, $data, $context) {
            $list = StandardList::firstOrCreate(
                ['organization_id' => $project->organization_id, 'scope_type' => 'project', 'scope_id' => $project->id],
                [
                    'code' => $data['code'],
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'is_active' => true,
                ],
            );
            $list->update([
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => true,
            ]);
            $version = $list->versions()->create([
                ...$context,
                'configuration' => $this->generator->snapshot($project),
                'version_number' => ((int) $list->versions()->max('version_number')) + 1,
                'status' => 'draft',
            ]);
            $version->products()->sync($data['product_ids']);
            return $list->load('versions.products');
        });
        $this->audit->record($request, 'project_standard_list.saved', $list, [], ['project_id' => $project->id]);
        return response()->json(['list' => $list], 201);
    }

    /**
     * Met la liste en service.
     *
     * Adresse : POST /projects/{project}/standard-list/{list}/publish.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : « Liste standard », mettre en service.
     * Site : la liste du projet, publier.
     * Change : le brouillon devient la liste en service, l’ancienne est remplacée. C’est noté au journal.
     * Protection : seule la Coordination modifie, et seulement pour ses projets. Une liste vide est refusée.
     */
    public function publish(Request $request, Project $project, StandardList $list): JsonResponse
    {
        $this->manage($request, $project);
        abort_unless($list->scope_type === 'project' && $list->scope_id === $project->id, 404);
        $version = $list->versions()->where('status', 'draft')->latest('version_number')->firstOrFail();
        abort_unless($version->products()->exists(), 422);
        DB::transaction(function () use ($list, $version, $request) {
            $list->versions()->where('status', 'published')->update(['status' => 'superseded']);
            $version->update([
                'status' => 'published',
                'published_by' => $request->user()->id,
                'published_at' => now(),
            ]);
        });
        $this->audit->record($request, 'project_standard_list.published', $version);
        return response()->json(['list' => $list->fresh('versions.products')]);
    }

    /**
     * Relie un produit à un niveau, une population et une pathologie.
     *
     * Adresse : PUT /projects/{project}/standard-list/products/{product}/mappings.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : aucun bouton aujourd’hui.
     * Change : les liens de ce produit sont remplacés. C’est noté au journal, avant et après.
     * Protection : seule la Coordination modifie, et seulement pour ses projets. Chaque lien doit exister dans le
     *   référentiel.
     */
    public function mapProduct(Request $request, Project $project, Product $product): JsonResponse
    {
        $this->manage($request, $project);
        abort_unless($product->organization_id === $project->organization_id, 404);
        $data = $request->validate([
            'mappings' => ['required', 'array', 'min:1'],
            'mappings.*.care_level_id' => ['required', 'uuid'],
            'mappings.*.target_population_id' => ['nullable', 'uuid'],
            'mappings.*.pathology_id' => ['nullable', 'uuid'],
            'mappings.*.laboratory_exam_id' => ['nullable', 'uuid'],
            'mappings.*.facility_category_id' => ['nullable', 'uuid'],
        ]);
        foreach ($data['mappings'] as $mapping) {
            foreach ([
                'care_level_id' => 'care_level',
                'target_population_id' => 'target_population',
                'pathology_id' => 'pathology',
                'laboratory_exam_id' => 'laboratory_exam',
                'facility_category_id' => 'facility_category',
            ] as $field => $type) {
                if (! empty($mapping[$field])) {
                    $this->assertStandardReferences($project, [$mapping[$field]], $type);
                }
            }
        }
        // On photographie les liens AVANT de les remplacer, pour savoir ce qui a changé.
        $links = fn () => ProductStandardMapping::where('organization_id', $project->organization_id)
            ->where('product_id', $product->id)
            ->get([
                'care_level_id',
                'target_population_id',
                'pathology_id',
                'laboratory_exam_id',
                'facility_category_id',
            ])
            ->toArray();
        $old = $links();
        DB::transaction(function () use ($project, $product, $data) {
            ProductStandardMapping::where('organization_id', $project->organization_id)
                ->where('product_id', $product->id)
                ->delete();
            foreach ($data['mappings'] as $mapping) {
                ProductStandardMapping::create([
                    'organization_id' => $project->organization_id,
                    'product_id' => $product->id,
                    ...$mapping,
                ]);
            }
        });
        // On écrit dans le journal : qui, quel produit, depuis quel projet, avant et après.
        $this->audit->record(
            $request,
            'product_mappings.updated',
            $product,
            ['mappings' => $old],
            ['project_id' => $project->id, 'mappings' => $links()],
        );
        return response()->json(['mappings' => ProductStandardMapping::where('product_id', $product->id)->get()]);
    }

    /** Pour une FOSA : le nom du projet et la liste publiée. Ni brouillon, ni réglages. */
    private function publishedOnly(Request $request, Project $project): JsonResponse
    {
        $list = StandardList::where('scope_type', 'project')->where('scope_id', $project->id)->where('is_active', true)
            ->whereHas('versions', fn ($q) => $q->where('status', 'published'))
            ->with([
                'versions' => fn ($q) => $q
                    ->where('status', 'published')
                    ->with(['products.baseUnit', 'products.dosageForm', 'products.category'])
                    ->latest('version_number'),
            ])
            ->first();
        return response()->json([
            'project' => $project->only(['id', 'code', 'name']),
            'list' => $list,
            'facilities' => $this->facilityLists->facilities($request->user(), $project),
        ]);
    }

    /** Vérifie que la personne peut modifier la liste de ce projet. */
    private function manage(Request $request, Project $project): void
    {
        Gate::authorize('configure', $project);
    }
}
