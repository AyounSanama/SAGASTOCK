<?php

namespace App\Services;

use App\Models\HealthFacility;
use App\Models\Inventory;
use App\Models\Site;
use App\Models\Project;
use App\Models\StandardList;
use App\Models\User;

/**
 * Tableau de bord de l'Admin Projet (maquettes Admin Projet 01 et 05).
 * Chiffres réels seulement : FOSA, comptes, synchronisation, Liste Standard.
 * Partagé par le site et le téléphone.
 */
class ProjectDashboardService
{
    public function __construct(private readonly CoordinationService $coordination) {}

    /**
     * Tout ce que montre le tableau de bord d'un projet.
     *
     * @return array<string, mixed>
     */
    public function dashboard(Project $project): array
    {
        $project->loadMissing(['donors:id,code,name', 'programs:id,code,name']);
        // Les FOSA du projet, avec ce qu'on affiche à côté de leur nom.
        $facilities = $project->healthFacilities()->with(['facilityCategory:id,name', 'projects:id,code', 'careLevels:id,name'])->orderBy('name')->get();
        $accounts = $this->coordination->facilityAccounts($facilities->pluck('id'))->get();
        $sync = $this->coordination->syncRows($facilities, $accounts)->keyBy('id');

        // Une ligne par FOSA : sa validation, puis sa synchronisation si elle travaille.
        $rows = $facilities->map(fn (HealthFacility $facility) => [
            'id' => $facility->id,
            'code' => $facility->code,
            'name' => $facility->name,
            'category' => $facility->facilityCategory?->name,
            'care_levels' => $facility->careLevels->pluck('name')->join(', ') ?: null,
            'validation_status' => $facility->validation_status,
            'validation_label' => $facility->validation_status_label,
            'refusal_reason' => $facility->refusal_reason,
            'sync_status' => $sync[$facility->id]['sync_status'] ?? 'none',
            'sync_label' => $sync[$facility->id]['sync_label'] ?? $facility->validation_status_label,
            'last_contact_at' => $sync[$facility->id]['last_contact_at'] ?? null,
            'last_contact_days' => $sync[$facility->id]['last_contact_days'] ?? null,
            'failed_operations' => $sync[$facility->id]['failed_operations'] ?? 0,
        ])->values();

        $pending = $facilities->where('validation_status', HealthFacility::STATUS_PENDING);
        $refused = $facilities->where('validation_status', HealthFacility::STATUS_REFUSED);
        $toActivate = $accounts->filter(fn (User $user) => CoordinationService::accountStatus($user)['label'] === 'À activer');

        // « À traiter » : ce que l'Admin Projet peut faire lui-même, le plus urgent d'abord.
        $todo = collect();
        // Les inventaires soumis par les FOSA, que l'Admin Projet valide
        // (décision du porteur, 22/12/2026) : tant qu'ils attendent, le stock
        // de la FOSA est gelé, donc ils passent en premier.
        $submitted = Inventory::with('site:id,name')->where('status', 'submitted')
            ->whereIn('site_id', Site::whereIn('health_facility_id', $facilities->pluck('id'))->pluck('id'))->get();
        if ($submitted->isNotEmpty()) {
            $todo->push(['tone' => 'danger', 'action' => 'inventories',
                'title' => $submitted->count().' '.($submitted->count() > 1 ? 'inventaires à valider' : 'inventaire à valider'),
                'detail' => 'Stock gelé en attendant : '.$submitted->pluck('site.name')->unique()->join(', ')]);
        }
        foreach ($refused as $facility) {
            $todo->push(['tone' => 'danger', 'action' => 'facility', 'facility_id' => $facility->id,
                'title' => $facility->name.' a été refusée par la Coordination',
                'detail' => $facility->refusal_reason ? 'Motif : '.$facility->refusal_reason : 'Corrigez la fiche puis renvoyez-la.']);
        }
        foreach ($rows->where('sync_status', 'failed') as $row) {
            $todo->push(['tone' => 'danger', 'action' => 'facility', 'facility_id' => $row['id'],
                'title' => $row['name'].' : '.$row['failed_operations'].' '.($row['failed_operations'] > 1 ? 'opérations refusées' : 'opération refusée').' par le serveur',
                'detail' => CoordinationService::SYNC_FAILURE_DAYS.' derniers jours']);
        }
        foreach ($rows->where('sync_status', 'late') as $row) {
            $todo->push(['tone' => 'danger', 'action' => 'facility', 'facility_id' => $row['id'],
                'title' => $row['name'].' ne s’est pas synchronisée depuis '.$row['last_contact_days'].' jours',
                'detail' => 'Vérifiez que la FOSA a du réseau.']);
        }
        if ($pending->isNotEmpty()) {
            $todo->push(['tone' => 'info', 'action' => 'none',
                'title' => $pending->count().' '.($pending->count() > 1 ? 'FOSA attendent' : 'FOSA attend').' la validation de la Coordination',
                'detail' => $pending->pluck('name')->join(', ')]);
        }
        if ($toActivate->isNotEmpty()) {
            $todo->push(['tone' => 'info', 'action' => 'accounts',
                'title' => $toActivate->count().' '.($toActivate->count() > 1 ? 'comptes ne se sont' : 'compte ne s’est').' jamais connecté'.($toActivate->count() > 1 ? 's' : ''),
                'detail' => $toActivate->pluck('name')->take(3)->join(', ')]);
        }

        // La Liste Standard en vigueur pour le projet.
        $list = StandardList::where('scope_type', 'project')->where('scope_id', $project->id)->first();
        $published = $list?->versions()->where('status', 'published')->withCount('products')->latest('version_number')->first();

        return [
            'generated_at' => now()->toIso8601String(),
            'project' => [
                ...$project->only(['id', 'code', 'name', 'status', 'status_label', 'implementing_partner', 'responsible_name', 'responsible_contact',
                    'order_period_months', 'delivery_lead_time_months', 'safety_stock_months']),
                'starts_on' => $project->starts_on?->toDateString(),
                'ends_on' => $project->ends_on?->toDateString(),
                'donors' => $project->donors->pluck('name')->values(),
                'programs' => $project->programs->pluck('name')->values(),
            ],
            'stats' => [
                'validated' => $facilities->where('validation_status', HealthFacility::STATUS_VALIDATED)->count(),
                'total' => $facilities->count(),
                'pending' => $pending->count(),
                'refused' => $refused->count(),
                'accounts_active' => $accounts->where('is_active', true)->count(),
                'accounts_total' => $accounts->count(),
                'accounts_to_activate' => $toActivate->count(),
                'sync_ok' => $rows->where('sync_status', 'ok')->count(),
                'sync_problems' => $rows->whereIn('sync_status', ['failed', 'late', 'never'])->count(),
            ],
            'facilities' => $rows,
            'todo' => $todo->values(),
            'standard_list' => [
                'status' => $published ? 'published' : 'none',
                'version' => $published?->version_number,
                'products' => $published?->products_count ?? 0,
                'published_at' => $published?->published_at?->toIso8601String(),
            ],
        ];
    }
}
