<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DelegatedRightsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lot D6 : les boutons de droits sur le téléphone. Mêmes règles que le site (DelegatedRightsService). */
class RightsController extends Controller
{
    public function __construct(private DelegatedRightsService $rights) {}

    /** Tous les endroits de ce chef, avec leurs boutons : le téléphone les garde pour les lire sans Internet. */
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
                    fn (array $button): array => [...$button, 'changed_at' => $button['changed_at']?->local()->format('d/m/Y H:i')],
                    $this->rights->buttons($panel['type'], (string) $id),
                ),
            ])->values(),
        ]);
    }

    /** Touche un bouton. Le service vérifie tout et note au journal. */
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
