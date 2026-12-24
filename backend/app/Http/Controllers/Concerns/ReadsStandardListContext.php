<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CatalogReference;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Le contexte d'une Liste Standard : mêmes règles pour le site et le téléphone. */
trait ReadsStandardListContext
{
    /**
     * Tout vient de la configuration médicale du projet ; on ne saisit que les examens.
     * La catégorie de FOSA envoyée par un ancien téléphone est ignorée : elle appartient à la fiche FOSA.
     */
    private function standardListContext(Request $request, Project $project): array
    {
        $context = $this->generator->withProjectDefaults($project, $request->validate([
            'care_level_id' => ['nullable', 'uuid'],
            'target_population_ids' => ['nullable', 'array'],
            'target_population_ids.*' => ['uuid', 'distinct'],
            'pathology_ids' => ['nullable', 'array'],
            'pathology_ids.*' => ['uuid', 'distinct'],
            'laboratory_exam_ids' => ['nullable', 'array'],
            'laboratory_exam_ids.*' => ['uuid', 'distinct'],
        ]));
        if (empty($context['care_level_id']) || empty($context['target_population_ids'])) {
            throw ValidationException::withMessages(['care_level_id' => 'Remplissez d’abord la configuration médicale du projet : au moins un niveau de soins et une population cible.']);
        }
        foreach ([
            'care_level' => [$context['care_level_id']],
            'target_population' => $context['target_population_ids'],
            'pathology' => $context['pathology_ids'] ?? [],
            'laboratory_exam' => $context['laboratory_exam_ids'] ?? [],
        ] as $type => $ids) {
            $this->assertStandardReferences($project, $ids, $type);
        }

        return $context;
    }

    /** Chaque choix doit exister, être du bon type, et appartenir à la liste commune ou à cette organisation. */
    private function assertStandardReferences(Project $project, array $ids, string $type): void
    {
        $valid = CatalogReference::whereIn('id', $ids)->where('reference_type', $type)
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $project->organization_id))
            ->count();
        abort_unless($valid === count($ids), 422, "Référentiel $type invalide.");
    }
}
