<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ReadsMedicalReferences;
use App\Http\Controllers\Controller;
use App\Models\CatalogReference;
use App\Services\AuditService;
use App\Services\CareLevelHierarchyService;
use App\Services\ProjectMedicalConfigurationService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Référentiel médical de la Coordination (AM-111), même chemin que le Web. */
class MedicalReferenceController extends Controller
{
    use ReadsMedicalReferences;
    public function __construct(
        private UserScopeService $scopes,
        private CareLevelHierarchyService $hierarchy,
        private AuditService $audit,
        private ProjectMedicalConfigurationService $medical,
    ) {}

    /** Montre le référentiel médical. */
    public function show(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        return response()->json([
            'organization' => $organization->only(['id', 'code', 'name']),
            'levels' => CareLevelHierarchyService::DEPTH_LABELS,
            'tree' => $this->hierarchy->tree($organization, activeOnly: false),
            'target_populations' => $this->flat($organization, 'target_population'),
            'pathologies' => $this->flat($organization, 'pathology'),
            'can_manage' => $this->canManage($request),
        ]);
    }

    /** Ajoute un niveau de soins. */
    public function storeCareLevel(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        abort_unless($this->canManage($request), 403);
        $node = $this->hierarchy->createNode($organization, $request->validate($this->hierarchy->rules($organization)));
        $this->audit->record($request, 'reference.created', $node, [], $node->only(['code', 'name', 'parent_id', 'depth']));

        return response()->json(['reference' => $node], 201);
    }

    /** AM-112 — Ajout d'une population cible ou d'une pathologie au référentiel de l'organisation. */
    public function storeReference(Request $request, string $type): JsonResponse
    {
        $organization = $this->organization($request);
        abort_unless($this->canManage($request), 403);
        abort_unless(in_array($type, ProjectMedicalConfigurationService::REFERENCE_TYPES, true), 404);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:60', \Illuminate\Validation\Rule::unique('catalog_references')
                ->where(fn ($query) => $query->where('organization_id', $organization->id)->where('reference_type', $type))],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $reference = $this->medical->createReference($organization, $type, $data);
        $this->audit->record($request, 'reference.created', $reference, [], $reference->only(['reference_type', 'code', 'name']));

        return response()->json(['reference' => $reference], 201);
    }

    /** Range un niveau de soins aux archives. */
    public function archiveCareLevel(Request $request, CatalogReference $reference): JsonResponse
    {
        $organization = $this->organization($request);
        abort_unless($this->canManage($request), 403);
        $this->hierarchy->archiveNode($organization, $reference);
        $this->audit->record($request, 'reference.archived', $reference);

        return response()->json(status: 204);
    }
}
