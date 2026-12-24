<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CatalogReference;
use App\Models\Organization;
use App\Services\GovernanceService;
use Illuminate\Http\Request;

/** Lit les références médicales de l’organisation. */
trait ReadsMedicalReferences
{
    /** Retrouve l’organisation de la personne. */
    private function organization(Request $request): Organization
    {
        return $this->scopes->organizations($request->user())
            ->where('is_active', true)->orderBy('name')->firstOrFail();
    }

    /** Les références d’un type, toutes au même rang. */
    private function flat(Organization $organization, string $type)
    {
        return CatalogReference::where('reference_type', $type)
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $organization->id))
            ->orderBy('name')->get(['id', 'organization_id', 'code', 'name', 'is_active']);
    }

    /** Dit si la personne peut modifier le référentiel. */
    private function canManage(Request $request): bool
    {
        return app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::COORDINATION_ADMIN
            && $request->user()->hasPermission('standard_lists.manage');
    }
}
