<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\GovernanceService;
use App\Services\StockAnalysisService;
use App\Services\StockOriginService;
use App\Services\UserScopeService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Les pages « Analyses » du site : le stock et les livraisons, puis les péremptions. */
class StockAnalysisController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly StockAnalysisService $analysis,
        private readonly GovernanceService $governance,
        private readonly StockOriginService $origins,
    ) {}

    /** Montre les analyses des FOSA de la personne, avec ses filtres. */
    public function index(Request $request): View
    {
        [$sites, $chosen, $filters, $projects, $period, $origins] = $this->scope($request);

        $siteIds = $chosen->pluck('id')->values();
        $all = $this->analysis->rows($siteIds, $period, $filters['origin_id']);
        // Une ligne par FOSA : les retards en haut, puis les fiches à compléter.
        $deliveries = $this->analysis->plans($siteIds)
            ->map(fn (array $plan, string $id) => $plan + ['facility' => $chosen->firstWhere('id', $id)?->healthFacility])
            ->unique(fn (array $plan) => $plan['facility']?->id)
            ->sortBy(fn (array $plan) => [-$plan['late_days'], -$plan['order_overdue_days'], -count($plan['missing']), mb_strtolower((string) $plan['facility']?->name)])
            ->values();
        $inStock = $all->where('stock', '>', 0)->count();
        $dormant = $all->where('status', 'dormant')->count();
        $status = isset(StockAnalysisService::STATUSES[$filters['status'] ?? '']) ? $filters['status'] : null;
        // On cherche sans se soucier des accents ni des majuscules.
        $search = $this->plain($filters['search'] ?? null);
        $rows = $all->when($status, fn ($items) => $items->where('status', $status))
            ->when($search !== '', fn ($items) => $items->filter(fn (array $row) => str_contains($this->plain($row['product'].' '.$row['code']), $search)))
            ->values();

        return view('analyses.index', [
            'rows' => $this->paginate($request, $rows, 'modules.analyses'),
            'stats' => [
                'products' => $all->count(),
                'stockouts' => $all->where('status', 'stockout')->count(),
                'low' => $all->where('status', 'low')->count(),
                'overstock' => $all->where('status', 'overstock')->count(),
                'dormant' => $dormant,
                'dormant_share' => $inStock > 0 ? round($dormant / $inStock * 100, 1) : null,
                'late' => $deliveries->where('late_days', '>', 0)->count(),
                'empty' => $all->where('status', 'empty')->count(),
                'waiting' => $all->whereNull('average')->count(),
            ],
            'deliveries' => $deliveries,
            // Le bouton vers les fiches : seul le Projet peut ouvrir cette page et la remplir.
            'canEditFacility' => $this->governance->roleCode($request->user()) === GovernanceService::PROJECT_ADMIN && $request->user()->hasPermission('health_facilities.manage'),
            'months' => $this->analysis->closedMonths(period: $period),
            'sites' => $sites,
            'projects' => $projects,
            'origins' => $origins,
            'manySites' => $chosen->count() > 1,
            'statuses' => StockAnalysisService::STATUSES,
            'filters' => [...$filters, 'status' => $status],
        ]);
    }

    /** Montre les lots bientôt périmés et ce qui risque d'être perdu. */
    public function expiries(Request $request): View
    {
        [$sites, $chosen, $filters, $projects, $period, $origins] = $this->scope($request);
        // Le risque d'un lot ne change pas avec l'origine choisie : on calcule tout, puis on trie.
        $all = $this->analysis->expiringLots($chosen->pluck('id')->values(), $period)
            ->when($filters['origin_id'], fn ($items, $origin) => $items->where('origin_id', $origin)->values());
        $status = in_array($filters['status'] ?? null, ['soon', 'risk'], true) ? $filters['status'] : null;
        $search = $this->plain($filters['search'] ?? null);
        $rows = $all->when($status === 'soon', fn ($items) => $items->where('soon', true))
            ->when($status === 'risk', fn ($items) => $items->where('at_risk', '>', 0))
            ->when($search !== '', fn ($items) => $items->filter(fn (array $row) => str_contains($this->plain($row['product'].' '.$row['code'].' '.$row['batch']), $search)))
            ->values();

        return view('analyses.expiries', [
            'rows' => $this->paginate($request, $rows, 'modules.analyses.expiries'),
            'stats' => [
                'soon' => $all->where('soon', true)->count(),
                'soon_units' => $all->where('soon', true)->sum('quantity'),
                'risk' => $all->where('at_risk', '>', 0)->count(),
                'risk_units' => $all->sum('at_risk'),
            ],
            'sites' => $sites,
            'projects' => $projects,
            'origins' => $origins,
            'manySites' => $chosen->count() > 1,
            'filters' => [...$filters, 'status' => $status],
        ]);
    }

    /**
     * Les FOSA de la personne, celles choisies, les filtres vérifiés, ses
     * projets, la période de la moyenne et les origines à proposer.
     *
     * @return array{0: Collection, 1: Collection, 2: array<string, mixed>, 3: Collection, 4: int, 5: Collection}
     */
    private function scope(Request $request): array
    {
        // L'Admin Sago ne lit pas le stock des organisations.
        abort_if($this->governance->roleCode($request->user()) === GovernanceService::SAGO_ADMIN, 403);
        $filters = $request->validate([
            'project_id' => ['nullable', 'string', 'max:64'],
            'site_id' => ['nullable', 'string', 'max:64'],
            'origin_id' => ['nullable', 'string', 'max:64'],
            'months' => ['nullable', 'string', 'max:3'],
            'status' => ['nullable', 'string', 'max:20'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $sites = $this->scopes->sites($request->user())->with('healthFacility:id,name')->get()
            ->sortBy(fn ($site) => $site->placeLabel(), SORT_NATURAL | SORT_FLAG_CASE)->values();
        $siteId = $filters['site_id'] ?? null;
        // Un site qui n'est pas à la personne : introuvable.
        abort_if(filled($siteId) && ! $sites->contains('id', $siteId), 404);
        // La Coordination et le Projet choisissent parmi leurs projets. La FOSA n'en a pas ici.
        $projects = $this->scopes->projects($request->user())->orderBy('name')->get(['id', 'code', 'name']);
        $projectId = $filters['project_id'] ?? null;
        if (filled($projectId)) {
            abort_unless($projects->contains('id', $projectId), 404);
            $sites = $sites->whereIn('id', $this->scopes->projectSiteIds($request->user(), $projectId))->values();
            // La FOSA choisie avant n'est pas dans ce projet : on montre tout le projet.
            $siteId = $sites->contains('id', $siteId) ? $siteId : null;
        }
        $chosen = filled($siteId) ? $sites->where('id', $siteId) : $sites;
        // Les origines des FOSA montrées. Une autre origine ne compte pas : on montre tout.
        $origins = $this->origins->used($chosen->pluck('id')->values());
        $originId = $origins->contains('id', $filters['origin_id'] ?? null) ? $filters['origin_id'] : null;
        // Une période inconnue : on garde les 3 mois habituels.
        $period = in_array((int) ($filters['months'] ?? 0), StockAnalysisService::PERIODS, true) ? (int) $filters['months'] : StockAnalysisService::MONTHS;

        return [$sites, $chosen, [
            'project_id' => $projectId,
            'site_id' => $siteId,
            'origin_id' => $originId,
            'months' => $period === StockAnalysisService::MONTHS ? null : $period,
            'status' => $filters['status'] ?? null,
            'search' => $filters['search'] ?? null,
        ], $projects, $period, $origins];
    }

    /** Un texte sans accents ni majuscules, pour bien chercher. */
    private function plain(?string $text): string
    {
        return Str::lower(Str::ascii(trim((string) $text)));
    }

    /** Coupe la liste en pages, en gardant les filtres dans l'adresse. */
    private function paginate(Request $request, Collection $rows, string $route): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, ['path' => route($route), 'query' => array_filter($request->only(['project_id', 'site_id', 'origin_id', 'months', 'status', 'search']))]);
    }
}
