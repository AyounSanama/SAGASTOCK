<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Reports\PeriodicReportService;
use App\Services\Reports\ReportFileExporter;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les rapports par période (semaine, mois, année) pour le téléphone.
 * - « index » rend le rapport en données : le téléphone le garde pour
 *   pouvoir l'exporter même sans Internet.
 * - « export » rend directement le fichier (Excel, Word ou CSV).
 */
class PeriodicReportController extends Controller
{
    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly PeriodicReportService $reports,
        private readonly ReportFileExporter $exporter,
    ) {
    }

    /**
     * Le rapport demandé, en données.
     *
     * Adresse : GET /organizations/{organization}/reports.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA.
     * Téléphone : page « Rapports ».
     * Site : page « Rapports ».
     * Change : rien, on lit seulement.
     * Protection : seulement les FOSA de la personne.
     */
    public function index(Request $request, Organization $organization): JsonResponse
    {
        return response()->json(['data' => $this->build($request, $organization)]);
    }

    /**
     * Le rapport demandé, en fichier à télécharger.
     *
     * Adresse : GET /organizations/{organization}/reports/export.
     * Qui : Coordination, Admin Projet et Admin FOSA.
     * Téléphone : ne l’appelle pas : il fabrique ses fichiers lui-même, même sans Internet.
     * Site : page « Rapports », télécharger (même calcul).
     * Change : rien, on fabrique un fichier.
     * Protection : il faut en plus le droit d’exporter. Le fichier n’est pas gardé en mémoire par le navigateur.
     */
    public function export(Request $request, Organization $organization): Response
    {
        abort_unless(self::canExport($request->user()), 403, 'Vous ne pouvez pas exporter les rapports.');
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(isset(ReportFileExporter::FORMATS[$format]), 422, 'Format inconnu.');
        $report = $this->build($request, $organization);

        return response($this->exporter->render($report, $format), 200, [
            'Content-Type' => ReportFileExporter::FORMATS[$format][1],
            'Content-Disposition' => 'attachment; filename="'.$this->exporter->filename($report, $format).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Vrai si la personne peut télécharger les rapports (Admin Site : son site seulement, grâce au périmètre). */
    public static function canExport($user): bool
    {
        return $user->hasPermission('reports.export') || $user->hasPermission('reports.export_local');
    }

    /** Contrôle le droit et le périmètre, puis fabrique le rapport. */
    private function build(Request $request, Organization $organization): array
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);
        abort_unless($this->scopes->organizations($request->user())->whereKey($organization->id)->exists(), 404);
        $data = $request->validate([
            'type' => ['required', 'string'],
            'period' => ['required', 'string'],
            'date' => ['nullable', 'date'],
            'site_id' => ['nullable', 'string'],
        ]);

        return $this->reports->build(
            $request->user(),
            $organization,
            $data['type'],
            $data['period'],
            $data['date'] ?? null,
            $data['site_id'] ?? null,
        );
    }
}
