<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DelegatedRightsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lot D6 : les boutons de droits sur le téléphone. Mêmes règles que le site (DelegatedRightsService). */
class RightsController extends Controller
{
    public function __construct(private DelegatedRightsService $rights)
    {
    }

    /**
     * Tous les endroits de ce chef, avec leurs boutons : le téléphone les garde pour les lire sans Internet.
     *
     * Adresse : GET /profile/rights.
     * Qui : toute personne connectée. La réponse est vide pour qui ne commande personne.
     * Téléphone : page « Paramètres », carte des droits.
     * Site : page « Paramètres », carte des droits.
     * Change : rien, on lit seulement.
     * Protection : le service rend seulement les endroits que ce chef commande.
     */
    public function index(Request $request): JsonResponse
    {
        $panel = $this->rights->panel($request->user());

        return response()->json($panel === null ? ['type' => null, 'places' => []] : [
            ...$panel,
            'places' => $panel['places']->map(fn (string $name, int|string $id): array => [
                'id' => (string) $id,
                'name' => $name,
                'buttons' => array_map(
                    // La même heure que sur le site, déjà écrite.
                    fn (array $button): array => [
                        ...$button,
                        'changed_at' => $button['changed_at']?->local()->format('d/m/Y H:i'),
                    ],
                    $this->rights->buttons($panel['type'], (string) $id),
                ),
            ])->values(),
        ]);
    }

    /**
     * Touche un bouton. Le service vérifie tout et note au journal.
     *
     * Adresse : PUT /profile/rights/{type}/{place}/{key}.
     * Qui : Admin Sago, Coordination, Admin Projet et Admin FOSA, chacun pour l’étage juste en dessous.
     * Téléphone : page « Paramètres », les boutons de droits.
     * Site : page « Paramètres » et « Ma Coordination », les boutons de droits.
     * Change : le droit est allumé ou éteint pour cet endroit. C’est noté au journal, avec l’heure du geste.
     * Protection : on ne règle que les personnes juste en dessous de soi. On ne rend pas un droit coupé plus haut.
     *   Un réglage plus vieux que celui du serveur est refusé.
     */
    public function update(Request $request, string $type, string $place, string $key): JsonResponse
    {
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->rights->set($request, $type, $place, $key, (bool) $enabled);

        return response()->json([
            'message' => $enabled ? 'Droit activé.' : 'Droit désactivé.',
            // Le téléphone retrouve ainsi son bouton « en attente » et le marque comme envoyé.
            'right' => ['id' => "$type/$place/$key", 'enabled' => (bool) $enabled],
        ]);
    }
}
