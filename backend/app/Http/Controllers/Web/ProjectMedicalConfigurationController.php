<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveProjectMedicalConfigurationRequest;
use App\Models\Project;
use App\Services\AuditService;
use App\Services\ProjectMedicalConfigurationService;
use App\Services\UserScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Gate;

/** AM-112 — Configuration médicale d'un projet (écriture Coordination, lecture périmètre projet). */
class ProjectMedicalConfigurationController extends Controller
{
    public function __construct(
        private UserScopeService $scopes,
        private ProjectMedicalConfigurationService $configuration,
        private AuditService $audit,
    ) {}

    /** Montre les choix médicaux du projet. */
    public function show(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);
        $project->load('organization:id,name', 'mission.country:id,name');

        return view('projects.medical-configuration', [
            'project' => $project,
            'configuration' => $this->configuration->get($project),
            'options' => $this->configuration->options($project),
            'canManage' => $request->user()->can('configure', $project),
        ]);
    }

    /** Enregistre les niveaux, populations et pathologies du projet. */
    public function update(SaveProjectMedicalConfigurationRequest $request, Project $project): RedirectResponse
    {
        $old = $this->configuration->get($project);
        $new = $this->configuration->save($project, $request->validated());
        $this->audit->record($request, 'project.medical_configuration.updated', $project, $this->summary($old), $this->summary($new));

        return back()->with('status', 'Configuration médicale enregistrée.');
    }

    /** Un résumé court pour le journal. */
    private function summary(array $configuration): array
    {
        return [
            'levels' => collect($configuration['levels'])->toArray(),
        ];
    }
}
