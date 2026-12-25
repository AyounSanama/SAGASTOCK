<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\GovernanceService;
use App\Services\StockAnalysisService;
use App\Services\StockOriginService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Les analyses pour le téléphone.
 *
 * On envoie tout d'un coup : le téléphone le garde, puis il filtre tout seul,
 * même sans Internet. Les chiffres viennent du même calcul que le site.
 */
class StockAnalysisController extends Controller
{
    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly StockAnalysisService $analysis,
        private readonly GovernanceService $governance,
        private readonly StockOriginService $origins,
    ) {
    }

    /**
     * Toutes les analyses des FOSA de la personne, pour une période.
     *
     * Adresse : GET /stock-analysis.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit « reports.view
     *   »).
     * Téléphone : page « Analyses ».
     * Site : page « Analyses », avec le même calcul.
     * Change : rien, on lit seulement.
     * Protection : seulement les FOSA de la personne. Sago n’y entre pas.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        // L'Admin Sago ne lit pas le stock des organisations.
        abort_if($this->governance->roleCode($user) === GovernanceService::SAGO_ADMIN, 403);
        $asked = (int) $request->query('months', (string) StockAnalysisService::MONTHS);
        $period = in_array($asked, StockAnalysisService::PERIODS, true) ? $asked : StockAnalysisService::MONTHS;

        $siteIds = $this->scopes->siteIds($user)->values();
        $rows = $this->analysis->rows($siteIds, $period);
        $lots = $this->analysis->expiringLots($siteIds, $period, $rows);
        $plans = $this->analysis->plans($siteIds);
        $origins = $this->origins->used($siteIds);
        $projects = $this->scopes->projects($user)->orderBy('name')->get(['id', 'code', 'name']);
        $projectSites = $projects->mapWithKeys(fn ($project) => [$project->id => $this->scopes->projectSiteIds($user, $project->id)]);
        $facilities = Site::whereIn('id', $siteIds)->pluck('health_facility_id', 'id');

        return response()->json(['data' => [
            'generated_at' => now()->toIso8601String(),
            'period' => $period,
            'months' => array_map(fn ($month) => $month->format('Y-m'), $this->analysis->closedMonths(period: $period)),
            'projects' => $projects->map->only(['id', 'code', 'name'])->values(),
            // Une ligne par FOSA : ses chiffres, ses projets et sa prochaine livraison.
            'sites' => $this->analysis->summary($siteIds, $rows, $lots)
                ->sortBy(fn (array $site) => mb_strtolower($site['site']))->values()
                ->map(fn (array $site) => $site + [
                    'facility_id' => $facilities[$site['site_id']] ?? null,
                    'project_ids' => $projectSites->filter(fn ($ids) => $ids->contains($site['site_id']))
                        ->keys()
                        ->all(),
                    'plan' => $plans[$site['site_id']] ?? null,
                ]),
            // Le nom de la FOSA est déjà dans « sites » : on ne le répète pas à chaque ligne.
            'products' => $this->light($rows),
            // Les mêmes lignes, mais avec les boîtes d'une seule origine (ONG/Bailleur).
            // Une seule origine : ce sont les mêmes chiffres, on ne les envoie pas deux fois.
            'origins' => $origins,
            'products_by_origin' => (object) ($origins->count() < 2 ? [] : $origins->mapWithKeys(fn (array $origin) => [
                $origin['id'] => $this->light($this->analysis->rows($siteIds, $period, $origin['id'])),
            ])->all()),
            'lots' => $this->light($lots),
        ]]);
    }

    /** Enlève ce que le téléphone n'utilise pas : la copie reste petite. */
    private function light($rows): array
    {
        return $rows->map(fn (array $row) => array_diff_key($row, ['site' => 1, 'product_id' => 1]))->values()->all();
    }
}
