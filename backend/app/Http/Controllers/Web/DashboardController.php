<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationEffectiveConfiguration;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Backup\BackupStatus;
use App\Services\DashboardService;
use App\Services\GovernanceService;
use App\Services\StockAnalysisService;
use App\Services\UserScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Le tableau de bord de la personne connectée. */
class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    /** Montre le tableau de bord. */
    public function index(Request $request): View
    {
        $user = $request->user();
        if (app(GovernanceService::class)->roleCode($user) === GovernanceService::SAGO_ADMIN) {
            $organizations = Organization::query()->with('countries')
                ->orderBy('name')->get();
            $activities = AuditLog::with('user')->withoutHealthData()->latest()->limit(8)->get();
            $countries = $organizations->flatMap->countries->unique('id');
            $interventions = OrganizationEffectiveConfiguration::with(['organization:id,name,geographic_access_type', 'appliedBy:id,name'])
                ->latest('effective_at')->limit(8)->get();
            $configurationTotal = OrganizationEffectiveConfiguration::where('status', 'active')->count();
            $syncedTotal = OrganizationEffectiveConfiguration::where('status', 'active')->where('synchronization_status', 'synced')->count();
            return view('dashboard.sago', [
                'organizations' => $organizations,
                'activities' => $activities,
                'sagoStats' => [
                    'active' => $organizations->where('is_active', true)->count(),
                    'inactive' => $organizations->where('is_active', false)->count(),
                    'single' => $organizations->where('geographic_access_type', 'single_country')->count(),
                    'multi' => $organizations->where('geographic_access_type', 'multi_country')->count(),
                    'countries' => $countries->count(),
                    'organizations_total' => $organizations->count(),
                    'interventions' => OrganizationEffectiveConfiguration::count(),
                    'pending_sync' => OrganizationEffectiveConfiguration::where('synchronization_status', 'pending')->count(),
                    'compliance' => $configurationTotal > 0 ? (int) round(($syncedTotal / $configurationTotal) * 100) : 0,
                ],
                'interventions' => $interventions,
                // La date des dernières sauvegardes, et les alertes.
                'backups' => app(BackupStatus::class)->forSago(),
            ]);
        }
        // AM-172 : tableau de bord de la Coordination (maquette Coordination 07).
        if (app(GovernanceService::class)->roleCode($user) === GovernanceService::COORDINATION_ADMIN
            && ($missionId = app(\App\Services\UserScopeService::class)->coordinationMissionIds($user)->first())) {
            $mission = \App\Models\Mission::with(['country', 'organization'])->findOrFail($missionId);

            return view('dashboard.coordination', [
                'mission' => $mission,
                'board' => app(\App\Services\CoordinationService::class)->dashboard($user, $mission),
                ...$this->stock($user, $mission->projects()->pluck('id')),
            ]);
        }
        // Tableau de bord de l'Admin Projet (maquette Admin Projet 01).
        if (app(GovernanceService::class)->roleCode($user) === GovernanceService::PROJECT_ADMIN
            && ($project = app(\App\Services\UserScopeService::class)->projects($user)->orderBy('name')->first())) {
            return view('dashboard.project', [
                'project' => $project,
                'board' => app(\App\Services\ProjectDashboardService::class)->dashboard($project),
                ...$this->stock($user, collect([$project->id])),
            ]);
        }
        $context = $this->dashboard->build($user);
        $stats = $context['stats'];
        $widgets = $context['widgets'];
        $organizationIds = $context['organizationIds'];
        $siteIds = $context['siteIds'];

        $activities = app(\App\Services\AuditTrailService::class)->recentFor($user);
        $recentMovements = $user->hasPermission('stocks.view')
            ? StockMovement::with(['product', 'site'])->whereIn('site_id', $siteIds)->latest('validated_at')->limit(6)->get()
            : collect();
        $organizations = $user->hasPermission('organizations.view')
            ? Organization::whereIn('id', $organizationIds)->orderBy('name')->limit(6)->get()
            : collect();

        return view('dashboard.home', compact('stats', 'widgets', 'activities', 'recentMovements', 'organizations'));
    }

    /**
     * Les chiffres du stock pour les accueils Projet et Coordination.
     * Rien si la personne n'a pas le droit de voir les analyses.
     *
     * @return array{stock: ?array<string, mixed>}
     */
    private function stock(User $user, Collection $projectIds): array
    {
        if (! $user->hasPermission('reports.view')) {
            return ['stock' => null];
        }
        $analysis = app(StockAnalysisService::class);
        $scopes = app(UserScopeService::class);
        $sites = $analysis->summary($scopes->siteIds($user));
        // Une FOSA qui sert deux projets compte dans chaque projet, mais une seule fois au total.
        $byProject = $projectIds->mapWithKeys(fn (string $id) => [$id => $sites->only($scopes->projectSiteIds($user, $id)->all())]);

        return ['stock' => [
            'total' => $analysis->totals($sites),
            'projects' => $byProject->map(fn (Collection $rows) => $analysis->totals($rows)),
            // Les FOSA de chaque projet, celles qui ont le plus de ruptures en haut.
            'sites' => $byProject->map(fn (Collection $rows) => $rows->sortBy(fn (array $row) => [-$row['stockouts'], -$row['low'], -$row['risk'], mb_strtolower($row['site'])])->values()),
        ]];
    }
}
