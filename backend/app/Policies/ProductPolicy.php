<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Services\GovernanceService;
use App\Services\UserScopeService;
use Illuminate\Auth\Access\Response;

/** Qui peut créer, changer ou importer des produits : la Coordination, dans son organisation. */
class ProductPolicy
{
    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly GovernanceService $governance,
    ) {}

    /** Créer ou importer des produits dans cette organisation. */
    public function manage(User $actor, Organization $organization): Response
    {
        // Une autre organisation : on répond « introuvable », pour ne rien révéler.
        if (! $this->scopes->organizations($actor)->whereKey($organization->id)->exists()) {
            return Response::denyAsNotFound();
        }

        return $this->governance->roleCode($actor) === GovernanceService::COORDINATION_ADMIN
            && $actor->hasPermission('products.manage')
            ? Response::allow()
            : Response::deny();
    }

    /** Modifier, archiver ou restaurer ce produit. */
    public function update(User $actor, Product $product): Response
    {
        return $this->manage($actor, $product->organization);
    }
}
