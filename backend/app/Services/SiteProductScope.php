<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Product;
use App\Models\StandardList;
use App\Models\StandardListVersion;
use App\Models\StockBalance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Les médicaments permis dans des sites (FOSA) : ceux de la Liste standard
 * publiée de leurs projets. Utilisé par la dispensation et le stock.
 */
class SiteProductScope
{
    /**
     * Les médicaments de la Liste standard des sites.
     * Sans Liste publiée, ou si la Liste permet les produits hors liste : tous.
     */
    public function allowed(Organization $organization, iterable $siteIds): Builder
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

    /** Ce médicament peut-il entrer en stock sur ce site ? */
    public function canEnter(Organization $organization, string $siteId, string $productId): bool
    {
        return $this->allowed($organization, [$siteId])->whereKey($productId)->exists();
    }
}
