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
use Illuminate\Validation\Rule;

/** Référentiel médical de la Coordination (AM-111), même chemin que le Web. */
class MedicalReferenceController extends Controller
{
    use ReadsMedicalReferences;

    public function __construct(
        private UserScopeService $scopes,
        private CareLevelHierarchyService $hierarchy,
        private AuditService $audit,
        private ProjectMedicalConfigurationService $medical,
    ) {
    }

    /**
     * Montre le référentiel médical.
     *
     * Adresse : GET /projects/medical-references.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit «
     *   standard_lists.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Référentiel médical ».
     * Change : rien, on lit seulement.
     * Protection : on ne voit que la liste commune et celle de son organisation. « can_manage » dit si on peut
     *   modifier.
     */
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

    /**
     * Ajoute un niveau de soins.
     *
     * Adresse : POST /projects/medical-references/care-levels.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : configuration médicale du projet, bouton « Ajouter ».
     * Site : page « Référentiel médical ».
     * Change : un niveau de soins de plus. C’est noté au journal.
     * Protection : seule la Coordination modifie, dans sa propre organisation. Le code en double est refusé.
     */
    public function storeCareLevel(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        abort_unless($this->canManage($request), 403);
        $node = $this->hierarchy->createNode($organization, $request->validate($this->hierarchy->rules($organization)));
        $this->audit->record(
            $request,
            'reference.created',
            $node,
            [],
            $node->only(['code', 'name', 'parent_id', 'depth']),
        );

        return response()->json(['reference' => $node], 201);
    }

    /**
     * AM-112 — Ajout d'une population cible ou d'une pathologie au référentiel de l'organisation.
     *
     * Adresse : POST /projects/medical-references/{type}.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : configuration médicale du projet, bouton « Ajouter ».
     * Site : page « Référentiel médical ».
     * Change : une population ou une pathologie de plus. C’est noté au journal.
     * Protection : seule la Coordination modifie, dans sa propre organisation. Le code en double est refusé.
     */
    public function storeReference(Request $request, string $type): JsonResponse
    {
        $organization = $this->organization($request);
        abort_unless($this->canManage($request), 403);
        abort_unless(in_array($type, ProjectMedicalConfigurationService::REFERENCE_TYPES, true), 404);
        $data = $request->validate([
            'code' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('catalog_references')
                    ->where(fn ($query) => $query->where('organization_id', $organization->id)->where('reference_type', $type)),
            ],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $reference = $this->medical->createReference($organization, $type, $data);
        $this->audit->record(
            $request,
            'reference.created',
            $reference,
            [],
            $reference->only(['reference_type', 'code', 'name']),
        );

        return response()->json(['reference' => $reference], 201);
    }

    /**
     * Range un niveau de soins aux archives.
     *
     * Adresse : DELETE /projects/medical-references/care-levels/{reference}.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Référentiel médical », archiver.
     * Change : le niveau est rangé aux archives. C’est noté au journal.
     * Protection : seule la Coordination modifie, dans sa propre organisation. Le code en double est refusé.
     */
    public function archiveCareLevel(Request $request, CatalogReference $reference): JsonResponse
    {
        $organization = $this->organization($request);
        abort_unless($this->canManage($request), 403);
        $this->hierarchy->archiveNode($organization, $reference);
        $this->audit->record($request, 'reference.archived', $reference);

        return response()->json(status: 204);
    }
}
