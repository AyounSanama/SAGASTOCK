<?php

namespace App\Services;

use App\Models\CatalogReference;
use App\Models\Organization;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Les niveaux de soins : une simple liste, tous au même rang.
 * Le site et le téléphone passent tous les deux par ici.
 */
class CareLevelHierarchyService
{
    public const TYPE = 'care_level';

    /** Un seul rang. Cette liste est gardée pour les téléphones déjà installés. */
    public const DEPTH_LABELS = [1 => 'Niveau de soins'];

    /** L'ordre du cahier des charges. Les services ajoutés par l'ONG viennent après, par nom. */
    private const ORDER = ['SSP', 'SSS', 'PEC-VIH', 'PEC-PALU', 'PEC-MALNUT', 'PEC-TB', 'PROG-LABO'];

    /**
     * Range une référence au premier rang.
     *
     * @throws ValidationException
     */
    public function apply(array $data, ?string $parentId): array
    {
        if ($parentId) {
            throw ValidationException::withMessages(['parent_id' => 'Les niveaux de soins et les programmes sont tous au même rang : ne choisissez pas de parent.']);
        }

        return [...$data, 'parent_id' => null, 'depth' => 1];
    }

    /**
     * La Coordination ajoute un service (site et téléphone).
     *
     * @param  array{code: string, name: string, description?: ?string, parent_id?: ?string}  $input
     */
    public function createNode(Organization $organization, array $input): CatalogReference
    {
        return $organization->catalogReferences()->create($this->apply([
            'reference_type' => self::TYPE,
            'code' => $input['code'],
            'name' => $input['name'],
            'description' => $input['description'] ?? null,
            'is_active' => true,
        ], $input['parent_id'] ?? null));
    }

    /** Règles de saisie d'un service, identiques sur le site et le téléphone. */
    public function rules(Organization $organization): array
    {
        return [
            'code' => ['required', 'alpha_dash', 'max:60', Rule::unique('catalog_references')
                ->where(fn ($query) => $query->where('organization_id', $organization->id)->where('reference_type', self::TYPE))],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'uuid'],
        ];
    }

    /** Range un niveau aux archives. */
    public function archiveNode(Organization $organization, CatalogReference $reference): void
    {
        abort_unless($reference->organization_id === $organization->id && $reference->reference_type === self::TYPE, 404);
        $reference->update(['is_active' => false]);
        $reference->delete();
    }

    /** Les niveaux visibles par l'organisation : la liste commune, puis les siens. */
    public function tree(Organization $organization, bool $activeOnly = true): Collection
    {
        $levels = CatalogReference::query()->where('reference_type', self::TYPE)
            // Un ancien élément commun éteint ne s'affiche jamais.
            ->where(fn ($query) => $query
                ->where(fn ($common) => $common->whereNull('organization_id')->where('is_active', true))
                ->orWhere('organization_id', $organization->id))
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->get(['id', 'organization_id', 'parent_id', 'depth', 'code', 'name', 'description', 'is_active']);

        return $this->sort($levels)->map(fn (CatalogReference $level) => [
            ...$level->toArray(),
            'level_label' => self::DEPTH_LABELS[1],
            // Toujours vide : les téléphones déjà installés lisent encore cette clé.
            'children' => [],
        ]);
    }

    /** Trie des niveaux dans l'ordre du cahier des charges. */
    public function sort(Collection $levels): Collection
    {
        return $levels->sortBy(function (CatalogReference $level): array {
            $rank = $level->organization_id === null ? array_search($level->code, self::ORDER, true) : false;

            return [$rank === false ? count(self::ORDER) : $rank, $level->name];
        })->values();
    }
}
