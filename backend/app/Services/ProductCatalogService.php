<?php

namespace App\Services;

use App\Models\CatalogReference;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Les produits d'une organisation. Le site, le téléphone et l'import Excel passent tous par ici. */
class ProductCatalogService
{
    public const TYPES = [
        'medicine' => 'Médicament', 'consumable' => 'Consommable médical', 'device' => 'Dispositif médical',
        'reagent' => 'Réactif de laboratoire', 'program_input' => 'Intrant de programme', 'other' => 'Autre produit médical',
    ];

    /** Les trois parties d'un lien, et la liste où chacune se choisit. */
    public const LINK_FIELDS = ['care_level_id' => 'care_level', 'target_population_id' => 'target_population', 'pathology_id' => 'pathology'];

    /** Les listes de la fiche produit (catégorie, unité…). */
    private const REFERENCE_FIELDS = [
        'category_id' => 'category', 'therapeutic_family_id' => 'therapeutic_family', 'base_unit_id' => 'unit',
        'dosage_form_id' => 'dosage_form', 'administration_route_id' => 'administration_route',
    ];

    public function __construct(private readonly CareLevelHierarchyService $careLevels) {}

    /** Les règles de saisie d'un produit. */
    public function rules(Organization $organization, ?Product $product = null): array
    {
        return [
            ...array_fill_keys(array_keys(self::REFERENCE_FIELDS), ['nullable', 'uuid']),
            'code' => ['required', 'alpha_dash', 'max:60', Rule::unique('products')->where('organization_id', $organization->id)->ignore($product?->id)],
            'name' => ['required', 'string', 'max:190'],
            'generic_name' => ['nullable', 'string', 'max:190'],
            'product_type' => ['required', Rule::in(array_keys(self::TYPES))],
            'strength' => ['nullable', 'string', 'max:100'],
            'packaging' => ['nullable', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'is_controlled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'codes' => ['nullable', 'array', 'max:20'],
            'codes.*.code_type' => ['required', Rule::in(['internal', 'barcode', 'qr', 'gs1'])],
            'codes.*.value' => ['required', 'string', 'max:190', 'distinct'],
            'codes.*.is_primary' => ['sometimes', 'boolean'],
            'links' => ['sometimes', 'array', 'max:200'],
            'links.*.care_level_id' => ['required', 'uuid'],
            'links.*.target_population_id' => ['nullable', 'uuid'],
            'links.*.pathology_id' => ['nullable', 'uuid'],
        ];
    }

    /** Des messages que tout le monde comprend. */
    public function messages(): array
    {
        return [
            'code.unique' => 'Ce code est déjà utilisé par un autre produit, peut-être archivé.',
            'code.alpha_dash' => 'Le code accepte seulement des lettres, des chiffres, des tirets et des tirets bas.',
            'links.*.care_level_id.required' => 'Choisissez un niveau de soins sur chaque ligne, ou retirez la ligne.',
        ];
    }

    /** Crée ou modifie un produit, avec ses codes et ses liens : tout est enregistré, ou rien. */
    public function save(Organization $organization, array $data, ?Product $product = null): Product
    {
        $codes = $data['codes'] ?? null;
        $links = $data['links'] ?? null;
        unset($data['codes'], $data['links']);

        foreach (self::REFERENCE_FIELDS as $field => $type) {
            if (! empty($data[$field])) {
                $this->mustExist($organization, $type, [$data[$field]], $field);
            }
        }
        foreach ($codes ?? [] as $code) {
            if ($this->codeIsTaken($organization, $code['code_type'], $code['value'], $product)) {
                throw ValidationException::withMessages(['codes' => "Le code « {$code['value']} » appartient déjà à un autre produit."]);
            }
        }

        return DB::transaction(function () use ($organization, $data, $product, $codes, $links): Product {
            if ($product) {
                $product->update($data);
            } else {
                $product = $organization->products()->create($data);
            }
            if ($codes !== null) {
                $product->codes()->delete();
                foreach (array_values($codes) as $index => $code) {
                    $product->codes()->create([...$code, 'is_primary' => $code['is_primary'] ?? $index === 0]);
                }
            }
            if ($links !== null) {
                $this->replaceLinks($organization, $product, $links);
            }

            return $product->load(['codes', 'standardLinks']);
        });
    }

    /**
     * Garde seulement les liens demandés. Un lien qui ne change pas n'est pas touché :
     * il conserve ses précisions (examen, catégorie).
     */
    public function replaceLinks(Organization $organization, Product $product, array $links): void
    {
        $wanted = collect($links)->mapWithKeys(fn (array $link) => [$this->linkKey($link) => $link]);
        foreach (self::LINK_FIELDS as $field => $type) {
            $this->mustExist($organization, $type, $wanted->pluck($field)->filter()->unique()->all(), 'links');
        }
        $kept = [];
        foreach ($product->standardLinks()->get() as $link) {
            $key = $this->linkKey($link->only(array_keys(self::LINK_FIELDS)));
            if ($wanted->has($key)) {
                $kept[] = $key;
            } else {
                $link->delete();
            }
        }
        $this->createLinks($product, $wanted->except($kept));
    }

    /** Ajoute des liens sans jamais en retirer (import Excel). Rend le nombre de liens nouveaux. */
    public function addLinks(Product $product, Collection $links): int
    {
        $existing = $product->standardLinks()->get()->map(fn ($link) => $this->linkKey($link->only(array_keys(self::LINK_FIELDS))))->all();
        $new = $links->mapWithKeys(fn (array $link) => [$this->linkKey($link) => $link])->except($existing);
        $this->createLinks($product, $new);

        return $new->count();
    }

    /** La liste des produits, avec recherche et filtre par niveau de soins. */
    public function search(Organization $organization, array $filters): LengthAwarePaginator
    {
        $term = trim((string) ($filters['search'] ?? ''));
        $level = (string) ($filters['level'] ?? '');
        $query = ($filters['status'] ?? '') === 'archived' ? $organization->products()->onlyTrashed() : $organization->products();

        return $query
            ->with(['codes', 'standardLinks.careLevel:id,name', 'standardLinks.targetPopulation:id,name', 'standardLinks.pathology:id,name'])
            ->tap(fn ($query) => $this->matching($query, $term))
            // « Sans lien » montre les produits qu'aucune Liste Standard ne proposera.
            ->when($level === 'none', fn ($query) => $query->whereDoesntHave('standardLinks'))
            ->when($level !== '' && $level !== 'none', fn ($query) => $query->whereHas('standardLinks', fn ($link) => $link->where('care_level_id', $level)))
            ->orderBy('name')->paginate(20)->withQueryString();
    }

    /** Garde les produits qui contiennent tous les mots : « amoxi 500 » trouve « Amoxicilline 500 mg ». */
    public function matching($query, string $term): void
    {
        foreach (preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            // « % » et « _ » sont des jokers pour la base : on les prend ici comme de simples lettres.
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function ($any) use ($like): void {
                foreach (['name', 'generic_name', 'code', 'strength'] as $column) {
                    $any->orWhereRaw("products.$column like ? escape '\\'", [$like]);
                }
                $any->orWhereHas('codes', fn ($code) => $code->whereRaw("value like ? escape '\\'", [$like]));
            });
        }
    }

    /** Les choix proposés dans la fiche : la liste commune et celle de l'organisation. */
    public function choices(Organization $organization): array
    {
        $references = $this->available($organization, [...array_values(self::LINK_FIELDS), ...array_values(self::REFERENCE_FIELDS)])
            ->orderBy('name')->get(['id', 'organization_id', 'reference_type', 'code', 'name'])->groupBy('reference_type');

        return $references->put('care_level', $this->careLevels->sort($references->get('care_level', collect())))->all();
    }

    /** Vrai si un autre produit de la même organisation utilise déjà ce code. */
    public function codeIsTaken(Organization $organization, string $type, string $value, ?Product $except = null): bool
    {
        return ProductCode::where('code_type', $type)->where('value', $value)
            ->when($except, fn ($query) => $query->where('product_id', '!=', $except->id))
            ->whereHas('product', fn ($query) => $query->withTrashed()->where('organization_id', $organization->id))
            ->exists();
    }

    /** Chaque choix doit exister, être actif et appartenir à cette organisation ou à la liste commune. */
    private function mustExist(Organization $organization, string $type, array $ids, string $field): void
    {
        $ids = array_values(array_unique($ids));
        if ($ids !== [] && $this->available($organization, [$type])->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => 'Un des choix n’existe pas ou n’est plus actif. Rechargez la page.']);
        }
    }

    /** Les références en service que cette organisation peut utiliser. */
    private function available(Organization $organization, array $types)
    {
        return CatalogReference::query()->whereIn('reference_type', $types)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $organization->id));
    }

    /** Écrit les liens d’un produit. */
    private function createLinks(Product $product, Collection $links): void
    {
        foreach ($links as $link) {
            $product->standardLinks()->create([
                'organization_id' => $product->organization_id,
                ...array_map(fn ($value) => $value ?: null, array_intersect_key($link, self::LINK_FIELDS)),
            ]);
        }
    }

    /** Une étiquette pour reconnaître deux liens identiques. */
    private function linkKey(array $link): string
    {
        return implode('|', array_map(fn ($field) => $link[$field] ?? '', array_keys(self::LINK_FIELDS)));
    }
}
