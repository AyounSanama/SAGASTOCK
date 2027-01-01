<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Donor;
use App\Models\Mission;
use App\Models\Product;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Les propositions affichées sous une barre de recherche.
 * Une personne ne voit que ce qu'elle a déjà le droit de voir dans les listes.
 */
class SuggestionService
{
    /** Le nombre de propositions montrées. */
    private const LIMIT = 8;

    /** Ce qu'on peut chercher, et les droits qui l'autorisent (un seul suffit). */
    public const SOURCES = [
        'products' => ['products.view', 'catalog.view'],
        // Les Analyses montrent déjà ces produits et ces lots : leur droit suffit.
        'stock' => ['stocks.view', 'reports.view'],
        'stock-products' => ['stocks.view', 'reports.view'],
        'receipts' => ['receipts.view'],
        'facilities' => ['health_facilities.view', 'missions.view'],
        'sites' => ['dispensing_sites.view'],
        'users' => ['users.view', 'audit.view'],
        'archived-users' => ['users.view'],
        'team' => ['missions.view'],
        'organizations' => ['organizations.view', 'configuration.view'],
        'missions' => ['missions.view'],
        'projects' => ['projects.view', 'project.view'],
        'donors' => ['funding.view'],
        'programs' => ['funding.view'],
    ];

    public function __construct(private readonly UserScopeService $scopes) {}

    /** Dit si la personne peut chercher dans cette liste. */
    public function allows(User $user, string $source): bool
    {
        return collect(self::SOURCES[$source] ?? [])->contains(fn (string $permission) => $user->hasPermission($permission));
    }

    /** @return Collection<int, array{label: string, detail: string}> */
    public function search(User $user, string $source, string $term): Collection
    {
        $term = trim($term);
        // Une seule lettre suffit ; une case vide ne propose rien.
        if ($term === '') {
            return collect();
        }
        // « % » et « _ » sont des jokers pour la base : on les prend ici comme de simples lettres.
        $like = '%'.addcslashes($term, '%_\\').'%';

        $found = match ($source) {
            'products' => $this->rows($this->products($user), ['name', 'code', 'generic_name', 'strength'], $like, 'code'),
            'stock' => $this->stock($user, $like),
            'stock-products' => $this->stockProducts($user, $like),
            'receipts' => $this->rows(Receipt::query()->whereIn('site_id', $this->scopes->siteIds($user)), ['reference', 'order_reference'], $like, 'order_reference', 'reference'),
            'facilities' => $this->rows($this->scopes->facilities($user), ['name', 'code'], $like, 'code'),
            'sites' => $this->rows($this->scopes->sites($user), ['name', 'code', 'location'], $like, 'code'),
            'users' => $this->rows($this->scopes->users($user), ['name', 'email', 'username'], $like, 'email'),
            'archived-users' => $this->rows($this->scopes->users($user, User::onlyTrashed()), ['name', 'email', 'username'], $like, 'email'),
            // La page « Ma Coordination » cherche une FOSA ou un compte dans la même case.
            'team' => $this->search($user, 'facilities', $term)->concat($this->rows($this->scopes->users($user), ['name', 'email', 'username'], $like, 'email')),
            'organizations' => $this->rows($this->scopes->organizations($user), ['name', 'code'], $like, 'code'),
            'missions' => $this->rows($this->missions($user), ['name', 'code'], $like, 'code'),
            'projects' => $this->rows($this->scopes->projects($user), ['name', 'code'], $like, 'code'),
            'donors' => $this->rows(Donor::query()->whereIn('organization_id', $this->scopes->organizationIds($user)), ['name', 'code'], $like, 'code'),
            'programs' => $this->rows(Program::query()->whereIn('organization_id', $this->scopes->organizationIds($user)), ['name', 'code'], $like, 'code'),
            default => collect(),
        };

        return $found->unique('label')->take(self::LIMIT)->values();
    }

    /** Les produits de ses organisations. */
    private function products(User $user): Builder
    {
        return Product::query()->whereIn('organization_id', $this->scopes->organizationIds($user));
    }

    /** Les coordinations qu’elle peut voir. */
    private function missions(User $user): Builder
    {
        $own = $this->scopes->coordinationMissionIds($user);

        return Mission::query()->whereIn('organization_id', $this->scopes->organizationIds($user))
            // Une Coordination ne voit que ses propres missions.
            ->when($own->isNotEmpty(), fn (Builder $query) => $query->whereIn('id', $own));
    }

    /** Dans le stock : les produits présents dans les sites de la personne, puis leurs numéros de lot. */
    private function stock(User $user, string $like): Collection
    {
        $stocks = StockBalance::query()->whereIn('site_id', $this->scopes->siteIds($user));
        $batches = $this->rows(Batch::query()->whereIn('id', $stocks->select('batch_id')), ['batch_number'], $like, null, 'batch_number');

        return $this->stockProducts($user, $like)->concat($batches);
    }

    /** Les produits présents dans les sites de la personne. */
    private function stockProducts(User $user, string $like): Collection
    {
        $products = StockBalance::query()->whereIn('site_id', $this->scopes->siteIds($user))->select('product_id');

        return $this->rows(Product::query()->whereIn('id', $products), ['name', 'code'], $like, 'code');
    }

    /** Cherche dans les colonnes données et prépare les lignes à afficher. */
    private function rows(Builder $query, array $columns, string $like, ?string $detail, string $label = 'name'): Collection
    {
        $grammar = $query->getQuery()->getGrammar();

        // Chaque mot doit être quelque part : « amoxi 500 » trouve « Amoxicilline 500 mg ».
        foreach (preg_split('/\s+/', trim($like, '% '), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function (Builder $any) use ($columns, $word, $grammar): void {
                foreach ($columns as $column) {
                    $any->orWhereRaw($grammar->wrap($column)." like ? escape '\\'", ["%$word%"]);
                }
            });
        }

        // D'abord les noms qui commencent par ces lettres, puis ceux dont un mot commence ainsi, puis les autres.
        $name = $grammar->wrap($label);
        $start = substr($like, 1);
        $query->orderByRaw("case when $name like ? escape '\\' then 0 when $name like ? escape '\\' then 1 else 2 end", [$start, "% $start"]);

        return $query->orderBy($label)->limit(self::LIMIT)->get()
            ->map(fn ($row) => ['label' => (string) $row->{$label}, 'detail' => $detail ? (string) $row->{$detail} : ''])
            ->toBase();
    }
}
