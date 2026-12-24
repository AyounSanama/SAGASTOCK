<?php

namespace App\Services;

use App\Models\StockMovement;
use App\Models\User;

/**
 * Dit si le stock a bougé.
 *
 * Chaque entrée ou sortie ajoute une ligne, et aucune ligne n'est effacée :
 * il suffit donc de compter les lignes que la personne a le droit de voir.
 * Si le nombre change, la page ouverte sait qu'elle doit se recharger.
 */
class StockWatchService
{
    public function __construct(private readonly UserScopeService $scopes) {}

    /** Le numéro du stock pour cette personne (vide si elle n'a pas le droit de le voir). */
    public function version(User $user): string
    {
        if (! $user->hasPermission('stocks.view')) {
            return '';
        }

        return (string) StockMovement::whereIn('site_id', $this->scopes->siteIds($user))->count();
    }
}
