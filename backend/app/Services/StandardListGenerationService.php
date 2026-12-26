<?php

namespace App\Services;

use App\Models\CatalogReference;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductStandardMapping;
use App\Models\Project;
use App\Models\StandardList;
use App\Models\StandardListVersion;
use Illuminate\Support\Collection;

/** Propose les produits d'une Liste Standard à partir des réglages du projet. */
class StandardListGenerationService
{
    public function __construct(
        private readonly ProjectMedicalConfigurationService $configuration,
        private readonly CareLevelHierarchyService $careLevels,
    ) {}

    /** Les choix possibles pour fabriquer la liste. */
    public function options(Organization $organization): array
    {
        $types = ['care_level', 'target_population', 'pathology', 'laboratory_exam', 'facility_category'];
        $references = CatalogReference::query()
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $organization->id))
            ->where('is_active', true)->whereIn('reference_type', $types)->orderBy('name')->get()->groupBy('reference_type');

        return collect($types)->mapWithKeys(function (string $type) use ($references): array {
            $items = $references->get($type, collect())->values();

            return [$type => $type === 'care_level' ? $this->careLevels->sort($items) : $items];
        })->all();
    }

    /** Complète le formulaire avec les réglages du projet : rien n'est à ressaisir. */
    public function withProjectDefaults(Project $project, array $context): array
    {
        $configuration = $this->configuration->get($project);
        $context['care_level_id'] ??= $configuration['care_levels']->first()?->id;
        if (empty($context['target_population_ids'])) {
            $context['target_population_ids'] = $configuration['target_populations']->pluck('id')->all();
        }
        if (empty($context['pathology_ids'])) {
            $context['pathology_ids'] = $configuration['pathologies']->pluck('id')->all();
        }

        return $context;
    }

    /**
     * Un produit est proposé si l'un de ses liens correspond à un trio choisi :
     * ce niveau, ET cette population DANS ce niveau, ET cette pathologie POUR cette population.
     * Une case vide dans le lien veut dire « pour tous ».
     *
     * Une FOSA envoie ses propres niveaux (`care_level_ids`) : ils limitent ceux du projet.
     */
    public function generate(Project $project, array $context): Collection
    {
        $choices = $this->choicesFor($project, $context);
        $exams = $context['laboratory_exam_ids'] ?? [];
        $links = ProductStandardMapping::query()->where('organization_id', $project->organization_id)
            ->whereIn('care_level_id', array_keys($choices))
            // La catégorie ne compte que pour une FOSA, qui donne la sienne.
            ->when($context['facility_category_id'] ?? null, fn ($query, $id) => $query->where(fn ($either) => $either->whereNull('facility_category_id')->orWhere('facility_category_id', $id)))
            ->when($exams, fn ($query) => $query->where(fn ($either) => $either->whereNull('laboratory_exam_id')->orWhereIn('laboratory_exam_id', $exams)))
            ->get()
            ->filter(function (ProductStandardMapping $link) use ($choices): bool {
                $populations = $choices[$link->care_level_id];
                if ($link->target_population_id !== null) {
                    $populations = array_intersect_key($populations, [$link->target_population_id => true]);
                }

                return $populations !== [] && ($link->pathology_id === null
                    || collect($populations)->contains(fn (array $pathologies) => in_array($link->pathology_id, $pathologies, true)));
            });

        return Product::query()->where('organization_id', $project->organization_id)->where('is_active', true)
            ->whereIn('id', $links->pluck('product_id')->unique())
            ->with(['baseUnit:id,name', 'dosageForm:id,name', 'category:id,name'])->orderBy('name')->get();
    }

    /** Vrai lorsque les réglages du projet ont changé depuis la version publiée. */
    public function needsRegeneration(Project $project, ?StandardListVersion $published): bool
    {
        if (! $published) {
            return false;
        }
        if ($published->configuration !== null) {
            return $published->configuration !== $this->configuration->choices($project);
        }
        // Une ancienne version n'a pas de photo : on compare ce qu'elle a gardé.
        $same = fn ($a, $b) => collect($a ?? [])->sort()->values()->all() === collect($b ?? [])->sort()->values()->all();
        $current = $this->withProjectDefaults($project, []);
        if ($current['target_population_ids'] === []) {
            return false;
        }

        return ! $same($published->target_population_ids, $current['target_population_ids'])
            || (empty($published->laboratory_exam_ids) && ! $same($published->pathology_ids, $current['pathology_ids']));
    }

    /**
     * Où en est la liste d'un projet : « draft » (un brouillon attend), « outdated » (la configuration a changé),
     * « current » (à jour), « none » (sans liste) ou « unconfigured » (projet pas encore configuré).
     */
    public function stateOf(Project $project, ?StandardList $list): string
    {
        $versions = $list?->versions->sortByDesc('version_number');
        // Un brouillon plus vieux que la version en vigueur n'attend plus personne.
        if ($versions?->first()?->status === 'draft') {
            return 'draft';
        }
        $published = $versions?->firstWhere('status', 'published');
        if ($published) {
            return $this->needsRegeneration($project, $published) ? 'outdated' : 'current';
        }

        return $this->configuration->choices($project) === [] ? 'unconfigured' : 'none';
    }

    /** La photo des réglages, gardée avec chaque version (vide si le projet n'est pas réglé). */
    public function snapshot(Project $project): ?array
    {
        return $this->configuration->choices($project) ?: null;
    }

    /**
     * Produits retenus par la Coordination dans la dernière version publiée de
     * la Liste Standard du projet (null : aucune version publiée).
     *
     * @return array<int, string>|null
     */
    public function publishedProductIds(Project $project): ?array
    {
        $version = StandardListVersion::where('status', 'published')
            ->whereHas('standardList', fn ($query) => $query->where('scope_type', 'project')->where('scope_id', $project->id))
            ->orderByDesc('version_number')->first();

        return $version?->products()->pluck('products.id')->all();
    }

    /** @return array<string, array<string, list<string>>> */
    private function choicesFor(Project $project, array $context): array
    {
        $populationIds = $context['target_population_ids'] ?? [];
        $pathologyIds = $context['pathology_ids'] ?? [];
        $choices = $this->configuration->choices($project);
        if ($choices === []) {
            // Projet pas encore réglé : seulement ce qui a été saisi.
            return empty($context['care_level_id']) ? [] : [$context['care_level_id'] => array_fill_keys($populationIds, $pathologyIds)];
        }
        if (isset($context['care_level_ids'])) {
            $choices = array_intersect_key($choices, array_flip($context['care_level_ids']));
        }

        return array_map(function (array $populations) use ($populationIds, $pathologyIds): array {
            $kept = $populationIds === [] ? $populations : array_intersect_key($populations, array_flip($populationIds));

            return $pathologyIds === [] ? $kept : array_map(fn (array $ids) => array_values(array_intersect($ids, $pathologyIds)), $kept);
        }, $choices);
    }
}
