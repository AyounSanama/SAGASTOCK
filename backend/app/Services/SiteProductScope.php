<?php

namespace App\Services;

use App\Models\FacilityProductExclusion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\StandardList;
use App\Models\StandardListVersion;
use App\Models\StockBalance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les médicaments permis dans des sites (FOSA) : ceux de la Liste standard
 * publiée de leurs projets, moins les articles retirés pour ces FOSA. Utilisé
 * par la dispensation et le stock.
 */
class SiteProductScope
{
    /**
     * Les médicaments de la Liste standard des sites, moins ceux retirés pour ces FOSA.
     * Sans Liste publiée, ou si la Liste permet les produits hors liste : tous.
     */
    public function allowed(Organization $organization, iterable $siteIds): Builder
    {
        return $this->listed($organization, $siteIds)->whereNotIn('id', $this->removedIds($siteIds));
    }

    /**
     * Les médicaments qu'on peut donner : ceux permis, plus les articles retirés
     * pour cette FOSA tant qu'il en reste en stock (jusqu'à la dernière boîte).
     */
    public function forDispensing(Organization $organization, iterable $siteIds): Builder
    {
        $removed = $this->removedIds($siteIds);
        $stillThere = StockBalance::whereIn('site_id', collect($siteIds))->whereIn('product_id', $removed)
            ->where('theoretical_quantity', '>', 0)->pluck('product_id');

        return $this->listed($organization, $siteIds)->whereNotIn('id', $removed->diff($stillThere));
    }

    /** Pourquoi ce médicament n'entre pas en stock sur ce site ? Rien si c'est permis. */
    public function entryRefusal(Organization $organization, string $siteId, string $productId): ?string
    {
        if ($this->allowed($organization, [$siteId])->whereKey($productId)->exists()) {
            return null;
        }

        return $this->removedIds([$siteId])->contains($productId)
            ? 'La Coordination a retiré ce médicament pour cette FOSA : elle ne peut plus en recevoir.'
            : 'Ce médicament n’est pas dans la Liste standard de cette FOSA : ajoutez-le d’abord à la Liste standard.';
    }

    /** Les articles retirés pour toutes les FOSA de ces sites. */
    private function removedIds(iterable $siteIds): Collection
    {
        $facilityIds = DB::table('sites')->whereIn('id', collect($siteIds))->distinct()->pluck('health_facility_id');

        return FacilityProductExclusion::whereIn('health_facility_id', $facilityIds)
            ->groupBy('product_id')->havingRaw('count(*) = ?', [$facilityIds->count()])->pluck('product_id');
    }

    /** La Liste standard des projets de ces sites, avant les retraits. */
    private function listed(Organization $organization, iterable $siteIds): Builder
    {
        $siteIds = collect($siteIds)->values();
        $projectIds = DB::table('health_facility_project')
            ->join('sites', 'sites.health_facility_id', '=', 'health_facility_project.health_facility_id')
            ->whereIn('sites.id', $siteIds)
            ->pluck('health_facility_project.project_id')->unique();
        $lists = StandardList::where('organization_id', $organization->id)
            ->where('scope_type', 'project')->whereIn('scope_id', $projectIds)
            ->where('is_active', true)->get(['id', 'allow_outside_list']);
        $query = Product::where('organization_id', $organization->id);
        if ($lists->isEmpty() || $lists->contains('allow_outside_list', true)) {
            return $query;
        }
        $versionIds = StandardListVersion::whereIn('standard_list_id', $lists->pluck('id'))
            ->where('status', 'published')->pluck('id');
        $productIds = DB::table('standard_list_items')
            ->whereIn('standard_list_version_id', $versionIds)->pluck('product_id');

        return $query->whereIn('id', $productIds);
    }

    /**
     * Les médicaments d'un mouvement de stock : ceux de la Liste standard,
     * plus ceux qui ont encore du stock sur ces sites (pour pouvoir les sortir,
     * même s'ils ont quitté la Liste).
     */
    public function forMovements(Organization $organization, iterable $siteIds): Builder
    {
        $siteIds = collect($siteIds)->values();
        $allowedIds = $this->allowed($organization, $siteIds)->pluck('id');
        $inStockIds = StockBalance::where('organization_id', $organization->id)
            ->whereIn('site_id', $siteIds)->where('theoretical_quantity', '>', 0)->pluck('product_id');

        return Product::where('organization_id', $organization->id)
            ->whereIn('id', $allowedIds->merge($inStockIds)->unique()->values());
    }
}
