<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\PeriodicReportController;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Reports\PeriodicReportService;
use App\Services\Reports\ReportFileExporter;
use App\Services\UserScopeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Les rapports du site Web : on choisit un rapport et une période (jour,
 * semaine, mois, année), on le voit à l'écran, puis on le télécharge en Excel, Word,
 * CSV, ou on l'imprime en PDF. Même calcul que le téléphone.
 */
class OperationalReportController extends Controller
{
    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly PeriodicReportService $reports,
        private readonly ReportFileExporter $exporter,
    ) {}

    /** La page des rapports. */
    public function index(Request $request): View
    {
        [$organization, $organizations, $choice] = $this->choice($request);
        $report = $this->reports->build($request->user(), $organization, $choice['type'], $choice['period'], $choice['date'], $choice['site_id']);
        $sites = collect($report['scope']['available_sites'])->map(fn (array $site) => (object) $site);
        $canExport = PeriodicReportController::canExport($request->user());
        // Les liens « période précédente » et « suivante ».
        $day = CarbonImmutable::parse($report['period']['start']);
        $step = ['day' => 'addDays', 'week' => 'addWeeks', 'month' => 'addMonths', 'year' => 'addYears'][$choice['period']];
        $previous = [...$choice, 'date' => $day->{$step}(-1)->toDateString()];
        $next = [...$choice, 'date' => $day->{$step}(1)->toDateString()];
        $isFuture = $next['date'] > \App\Support\LocalTime::today()->toDateString();

        return view('reports.index', compact('organizations', 'organization', 'report', 'choice', 'sites', 'canExport', 'previous', 'next', 'isFuture') + [
            'types' => PeriodicReportService::TYPES,
            'periods' => PeriodicReportService::PERIODS,
            'formats' => ReportFileExporter::FORMATS,
        ]);
    }

    /** Le rapport prêt à imprimer (ou à enregistrer en PDF avec le navigateur). */
    public function print(Request $request): View
    {
        abort_unless(PeriodicReportController::canExport($request->user()), 403);
        [$organization, , $choice] = $this->choice($request);
        $report = $this->reports->build($request->user(), $organization, $choice['type'], $choice['period'], $choice['date'], $choice['site_id']);

        return view('reports.print', ['report' => $report, 'filename' => basename($this->exporter->filename($report, 'pdf'), '.pdf')]);
    }

    /** Le fichier à télécharger : Excel, Word ou CSV. */
    public function export(Request $request): Response
    {
        abort_unless(PeriodicReportController::canExport($request->user()), 403);
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(isset(ReportFileExporter::FORMATS[$format]), 404);
        [$organization, , $choice] = $this->choice($request);
        $report = $this->reports->build($request->user(), $organization, $choice['type'], $choice['period'], $choice['date'], $choice['site_id']);

        return response($this->exporter->render($report, $format), 200, [
            'Content-Type' => ReportFileExporter::FORMATS[$format][1],
            'Content-Disposition' => 'attachment; filename="'.$this->exporter->filename($report, $format).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Lit le choix de la personne (organisation, rapport, période, date, site)
     * avec des valeurs par défaut sûres.
     *
     * @return array{0: Organization, 1: \Illuminate\Support\Collection, 2: array<string, ?string>}
     */
    private function choice(Request $request): array
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);
        $organizations = $this->scopes->organizations($request->user())->orderBy('name')->get();
        // L'organisation demandée, sinon celle de la personne, sinon la première.
        $organization = $request->filled('organization_id')
            ? $organizations->firstWhere('id', $request->string('organization_id')->toString())
            : ($organizations->firstWhere('id', $request->user()->organization_id) ?? $organizations->first());
        abort_if(! $organization, $request->filled('organization_id') ? 404 : 403);
        $type = (string) $request->query('type', 'activity');
        $period = (string) $request->query('period', 'month');
        $date = (string) $request->query('date', '');

        return [$organization, $organizations, [
            'organization_id' => $organization->id,
            'type' => isset(PeriodicReportService::TYPES[$type]) ? $type : 'activity',
            'period' => isset(PeriodicReportService::PERIODS[$period]) ? $period : 'month',
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : \App\Support\LocalTime::today()->toDateString(),
            'site_id' => $request->filled('site_id') ? (string) $request->query('site_id') : null,
        ]];
    }
}
