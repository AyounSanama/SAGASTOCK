<?php

namespace App\Services;

use App\Models\CatalogReference;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configuration médicale d'un projet :
 * niveau de soins → populations de ce niveau → pathologies de chaque population.
 *
 * Seule la Coordination écrit ; tout le périmètre du projet peut lire.
 * Le site et le téléphone passent tous les deux par ici.
 */
class ProjectMedicalConfigurationService
{
    public const REFERENCE_TYPES = ['target_population', 'pathology'];

    public function __construct(private readonly CareLevelHierarchyService $careLevels) {}

    /** Configuration actuelle. `levels` porte le détail ; les autres clés résument tout le projet. */
    public function get(Project $project): array
    {
        $choices = $this->choices($project);
        $levels = $this->careLevels->sort($this->references($project, 'care_level')->whereIn('id', array_keys($choices)));
        $populations = $this->references($project, 'target_population')
            ->whereIn('id', collect($choices)->flatMap(fn (array $level) => array_keys($level))->unique())->values();
        $pathologies = $this->references($project, 'pathology')->whereIn('id', collect($choices)->flatten()->unique())->values();

        return [
            'care_levels' => $levels,
            'target_populations' => $populations,
            'pathologies' => $pathologies->map(fn (CatalogReference $pathology) => [
                ...$pathology->only(['id', 'code', 'name', 'organization_id']),
                'target_population_ids' => $populations->pluck('id')
                    ->filter(fn (string $id) => collect($choices)->contains(fn (array $level) => in_array($pathology->id, $level[$id] ?? [], true)))
                    ->values(),
            ]),
            'levels' => $levels->map(fn (CatalogReference $level) => [
                ...$level->only(['id', 'code', 'name']),
                'target_population_ids' => array_keys($choices[$level->id]),
                'pathologies' => $pathologies->map(fn (CatalogReference $pathology) => [
                    'pathology_id' => $pathology->id,
                    'target_population_ids' => collect($choices[$level->id])->filter(fn (array $ids) => in_array($pathology->id, $ids, true))->keys()->all(),
                ])->filter(fn (array $row) => $row['target_population_ids'] !== [])->values(),
            ]),
            'is_configured' => $choices !== [] && collect($choices)->every(fn (array $level) => $level !== []),
        ];
    }

    /**
     * Les choix, sous la forme la plus simple : [niveau => [population => [pathologies]]].
     * Tout est trié : deux réglages identiques donnent toujours le même résultat.
     *
     * @return array<string, array<string, list<string>>>
     */
    public function choices(Project $project): array
    {
        $rows = fn (string $table, string $column) => DB::table($table)->where('project_id', $project->id)->orderBy($column)->get();
        $choices = $rows('project_care_levels', 'care_level_id')->mapWithKeys(fn ($row) => [$row->care_level_id => []])->all();
        foreach ($rows('project_care_level_populations', 'target_population_id') as $row) {
            $choices[$row->care_level_id][$row->target_population_id] = [];
        }
        foreach ($rows('project_care_level_pathologies', 'pathology_id') as $row) {
            $choices[$row->care_level_id][$row->target_population_id][] = $row->pathology_id;
        }

        return $choices;
    }

    /** Ce que la Coordination peut cocher (liste commune et son organisation, éléments actifs). */
    public function options(Project $project): array
    {
        return [
            'care_level_tree' => $this->careLevels->tree($project->organization),
            'target_populations' => $this->references($project, 'target_population')->where('is_active', true)->values(),
            'pathologies' => $this->references($project, 'pathology')->where('is_active', true)->values(),
        ];
    }

    /**
     * Enregistre les choix. Format actuel : `levels`. Ancien format : un seul choix pour tout le projet.
     *
     * @throws ValidationException
     */
    public function save(Project $project, array $data): array
    {
        $oldFormat = ! isset($data['levels']);
        $levels = $oldFormat ? $this->sameForEachLevel($project, $data) : $data['levels'];

        $choices = [];
        foreach ($levels as $index => $level) {
            $populations = array_values(array_unique($level['target_population_ids']));
            $choices[$level['care_level_id']] = array_fill_keys($populations, []);
            foreach ($level['pathologies'] ?? [] as $row => $pathology) {
                $targets = array_unique($pathology['target_population_ids']);
                if (array_diff($targets, $populations) !== []) {
                    $field = ($oldFormat ? '' : "levels.$index.")."pathologies.$row.target_population_ids";
                    throw ValidationException::withMessages([$field => 'Une pathologie ne peut être associée qu’aux populations cochées pour ce niveau de soins.']);
                }
                foreach ($targets as $population) {
                    $choices[$level['care_level_id']][$population][$pathology['pathology_id']] = $pathology['pathology_id'];
                }
            }
        }
        $populationIds = collect($choices)->flatMap(fn (array $level) => array_keys($level))->unique()->values();
        $this->assertReferences($project, 'care_level', collect(array_keys($choices)), $oldFormat ? 'care_level_ids' : 'levels');
        $this->assertReferences($project, 'target_population', $populationIds, $oldFormat ? 'target_population_ids' : 'levels');
        $this->assertReferences($project, 'pathology', collect($choices)->flatten()->unique()->values(), $oldFormat ? 'pathologies' : 'levels');

        $this->write($project, $choices);

        return $this->get($project);
    }

    /** Remplace tous les choix du projet d'un seul coup : tout passe, ou rien ne change. */
    private function write(Project $project, array $choices): void
    {
        $rows = array_fill_keys(['project_care_levels', 'project_care_level_populations', 'project_care_level_pathologies',
            'project_target_populations', 'project_pathology_populations'], []);
        foreach ($choices as $levelId => $populations) {
            $rows['project_care_levels'][] = ['care_level_id' => $levelId];
            foreach ($populations as $populationId => $pathologies) {
                $rows['project_care_level_populations'][] = ['care_level_id' => $levelId, 'target_population_id' => $populationId];
                // Les deux tables sans niveau résument tout le projet : une seule ligne par choix.
                $rows['project_target_populations'][$populationId] = ['target_population_id' => $populationId];
                foreach ($pathologies as $pathologyId) {
                    $rows['project_care_level_pathologies'][] = ['care_level_id' => $levelId, 'target_population_id' => $populationId, 'pathology_id' => $pathologyId];
                    $rows['project_pathology_populations']["$pathologyId|$populationId"] = ['pathology_id' => $pathologyId, 'target_population_id' => $populationId];
                }
            }
        }
        DB::transaction(function () use ($project, $rows): void {
            $common = ['project_id' => $project->id, 'created_at' => now(), 'updated_at' => now()];
            foreach ($rows as $table => $lines) {
                DB::table($table)->where('project_id', $project->id)->delete();
                // Par paquets de 100 : la base refuse une trop longue demande.
                foreach (array_chunk(array_values($lines), 100) as $chunk) {
                    DB::table($table)->insert(array_map(fn (array $line) => [...$common, ...$line], $chunk));
                }
            }
        });
    }

    /**
     * Un ancien téléphone envoie un seul choix pour tout le projet. On l'accepte
     * tant que tous les niveaux sont pareils ; sinon il effacerait le détail.
     */
    private function sameForEachLevel(Project $project, array $data): array
    {
        if (collect($this->choices($project))->unique(fn (array $level) => json_encode($level))->count() > 1) {
            throw ValidationException::withMessages(['care_level_ids' => 'Ce projet a des choix différents pour chaque niveau de soins. Mettez à jour l’application pour les modifier.']);
        }

        return array_map(fn (string $id) => [
            'care_level_id' => $id,
            'target_population_ids' => $data['target_population_ids'],
            'pathologies' => $data['pathologies'] ?? [],
        ], array_values(array_unique($data['care_level_ids'])));
    }

    /** Ajout d'une population cible ou d'une pathologie au référentiel de l'organisation. */
    public function createReference(Project|Organization $scope, string $type, array $input): CatalogReference
    {
        abort_unless(in_array($type, self::REFERENCE_TYPES, true), 404);
        $organization = $scope instanceof Project ? $scope->organization : $scope;

        return $organization->catalogReferences()->create([
            'reference_type' => $type,
            'code' => $input['code'],
            'name' => $input['name'],
            'description' => $input['description'] ?? null,
            'is_active' => true,
        ]);
    }

    /** Les références que cette organisation peut choisir. */
    private function references(Project $project, string $type): Collection
    {
        return CatalogReference::where('reference_type', $type)
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $project->organization_id))
            ->orderBy('name')
            ->get(['id', 'organization_id', 'parent_id', 'depth', 'code', 'name', 'is_active']);
    }

    /** Refuse un choix éteint ou d’une autre organisation. */
    private function assertReferences(Project $project, string $type, Collection $ids, string $field): void
    {
        $valid = CatalogReference::whereIn('id', $ids)->where('reference_type', $type)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $project->organization_id))
            ->count();
        if ($valid !== $ids->count()) {
            throw ValidationException::withMessages([$field => 'Une valeur sélectionnée n’existe pas ou n’est pas autorisée pour cette organisation.']);
        }
    }
}
