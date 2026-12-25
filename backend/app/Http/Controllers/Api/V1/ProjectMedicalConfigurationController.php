<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveProjectMedicalConfigurationRequest;
use App\Models\Project;
use App\Services\AuditService;
use App\Services\CareLevelHierarchyService;
use App\Services\ProjectMedicalConfigurationService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** AM-112 — Configuration médicale d'un projet, même chemin que le Web. */
class ProjectMedicalConfigurationController extends Controller
{
    public function __construct(
        private UserScopeService $scopes,
        private ProjectMedicalConfigurationService $configuration,
        private AuditService $audit,
    ) {
    }

    /**
     * Montre les choix médicaux du projet.
     *
     * Adresse : GET /projects/{project}/medical-configuration.
     * Qui : Coordination (lecture seule comprise) et Admin Projet (droit « projects.view »).
     * Téléphone : « Configuration médicale » du projet.
     * Site : « Configuration médicale » du projet.
     * Change : rien, on lit seulement.
     * Protection : un projet d’ailleurs répond « introuvable ». Les choix à cocher ne partent que si on peut
     *   modifier.
     */
    public function show(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);
        $canManage = $request->user()->can('configure', $project);

        return response()->json([
            'configuration' => $this->configuration->get($project),
            'options' => $canManage ? $this->configuration->options($project) : null,
            'levels' => CareLevelHierarchyService::DEPTH_LABELS,
            'can_manage' => $canManage,
        ]);
    }

    /**
     * Enregistre les niveaux, populations et pathologies du projet.
     *
     * Adresse : PUT /projects/{project}/medical-configuration.
     * Qui : Coordination (droit « standard_lists.manage »).
     * Téléphone : « Configuration médicale », bouton « Enregistrer ».
     * Site : « Configuration médicale », bouton « Enregistrer ».
     * Change : les niveaux, les populations et les pathologies du projet. C’est noté au journal, avant et après.
     * Protection : les règles sont dans SaveProjectMedicalConfigurationRequest, les mêmes que sur le site.
     */
    public function update(SaveProjectMedicalConfigurationRequest $request, Project $project): JsonResponse
    {
        $old = $this->configuration->get($project);
        $new = $this->configuration->save($project, $request->validated());
        $this->audit->record(
            $request,
            'project.medical_configuration.updated',
            $project,
            ['levels' => collect($old['levels'])->toArray()],
            ['levels' => collect($new['levels'])->toArray()],
        );

        return response()->json(['configuration' => $new]);
    }
}
