<?php

namespace App\Services;

use App\Models\FacilityProductExclusion;
use App\Models\HealthFacility;
use App\Models\Project;
use App\Models\StockBalance;
use App\Models\User;
use App\Support\FormFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La Liste standard d'une FOSA : celle du projet, moins les articles que la
 * Coordination a retirés pour elle. Les autres FOSA ne changent pas.
 */
class FacilityListService
{
    public function __construct(
        private UserScopeService $scopes,
        private GovernanceService $governance,
        private StandardListGenerationService $lists,
        private AuditService $audit,
        private OperationalNotifier $notifier,
    ) {}

    /**
     * Les FOSA du projet que cette personne voit, avec leurs articles retirés
     * et ce qui leur reste en stock.
     */
    public function facilities(User $user, Project $project): Collection
    {
        $facilities = $project->healthFacilities()
            ->when($this->governance->isSiteRole($user), fn (Builder $query) => $query
                ->whereHas('sites', fn (Builder $sites) => $sites->whereIn('sites.id', $this->scopes->siteIds($user))))
            ->with('sites:id,health_facility_id')->orderBy('health_facilities.name')->get();
        $removed = FacilityProductExclusion::with('product:id,name,code,strength')
            ->whereIn('health_facility_id', $facilities->pluck('id'))->oldest()->get()->groupBy('health_facility_id');
        $stock = StockBalance::whereIn('site_id', $facilities->flatMap->sites->pluck('id'))
            ->where('theoretical_quantity', '>', 0)->get(['site_id', 'product_id', 'theoretical_quantity'])->groupBy('site_id');

        return $facilities->map(fn (HealthFacility $facility) => [
            'id' => $facility->id,
            'name' => $facility->name,
            'code' => $facility->code,
            'removed' => ($removed[$facility->id] ?? collect())->map(fn (FacilityProductExclusion $row) => [
                'product_id' => $row->product_id,
                'name' => trim($row->product?->name.' '.$row->product?->strength),
                'code' => $row->product?->code,
                'reason' => $row->reason,
                'removed_at' => $row->created_at,
            ])->values(),
            // Ce qui reste, par article : ces boîtes peuvent encore être données.
            'stock' => (object) $facility->sites->flatMap(fn ($site) => $stock[$site->id] ?? [])
                ->groupBy('product_id')->map(fn (Collection $rows) => (float) $rows->sum('theoretical_quantity'))->all(),
        ])->values();
    }

    /** Retire et remet des articles pour cette FOSA. Rend la FOSA à jour. */
    public function change(Request $request, Project $project, HealthFacility $facility): array
    {
        abort_unless($project->healthFacilities()->whereKey($facility->id)->exists(), 404);
        $data = $request->validate([
            'remove' => ['array', 'max:2000'],
            'remove.*' => ['uuid', 'distinct'],
            'restore' => ['array', 'max:2000'],
            'restore.*' => ['uuid', 'distinct'],
            'reason' => FormFields::reason(),
        ]);
        $listed = collect($this->lists->publishedProductIds($project));
        $current = FacilityProductExclusion::where('health_facility_id', $facility->id)->pluck('product_id');
        // Déjà retiré, ou déjà remis par quelqu'un d'autre : rien à refaire.
        $remove = collect($data['remove'] ?? [])->diff($current)->values();
        $restore = collect($data['restore'] ?? [])->intersect($current)->values();
        if ($remove->diff($listed)->isNotEmpty()) {
            throw ValidationException::withMessages(['remove' => 'Un de ces articles n’est plus dans la Liste standard du projet. Actualisez la page.']);
        }
        if (($data['remove'] ?? []) === [] && ($data['restore'] ?? []) === []) {
            throw ValidationException::withMessages(['remove' => 'Rien n’a changé : décochez ou cochez au moins un article.']);
        }
        if ($remove->isNotEmpty() || $restore->isNotEmpty()) {
            DB::transaction(function () use ($request, $project, $facility, $data, $remove, $restore): void {
                FacilityProductExclusion::where('health_facility_id', $facility->id)->whereIn('product_id', $restore)->delete();
                foreach ($remove as $productId) {
                    FacilityProductExclusion::create([
                        'health_facility_id' => $facility->id, 'product_id' => $productId,
                        'reason' => $data['reason'], 'excluded_by' => $request->user()->id,
                    ]);
                }
                $this->audit->record($request, 'project_standard_list.facility_adjusted', $facility, [], [
                    'project_id' => $project->id, 'reason' => $data['reason'],
                    'removed' => $remove->all(), 'restored' => $restore->all(),
                ]);
            });
            $this->notifier->facilityListChanged($facility, $request->user(), $remove->count(), $restore->count(), $data['reason']);
        }

        return $this->facilities($request->user(), $project)->firstWhere('id', $facility->id);
    }
}
