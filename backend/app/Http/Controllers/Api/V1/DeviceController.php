<?php

namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
/** Les téléphones reliés au compte. */
class DeviceController extends Controller
{
    public function __construct(private AuditService $audit)
    {
    }

    /**
     * Montre les appareils.
     *
     * Adresse : GET /auth/devices.
     * Qui : toute personne connectée.
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Mon profil ».
     * Change : rien, on lit seulement.
     * Protection : chacun ne touche qu’à son propre compte.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'devices' => $request->user()
                ->devices()
                ->latest('last_seen_at')
                ->get(['id', 'name', 'platform', 'last_seen_at', 'revoked_at']),
        ]);
    }

    /**
     * Coupe un appareil : il devra se reconnecter.
     *
     * Adresse : DELETE /auth/devices/{device}.
     * Qui : toute personne connectée.
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Mon profil ».
     * Change : la clé de l’appareil est coupée. C’est noté au journal.
     * Protection : l’appareil d’un autre répond « introuvable ».
     */
    public function revoke(Request $request, Device $device): JsonResponse
    {
        abort_unless($device->user_id === $request->user()->id, 404);
        $device->update(['revoked_at' => now()]);
        $request->user()->tokens()->where('name', $device->id)->delete();
        $this->audit->record($request, 'device.revoked', $device);
        return response()->json(['message' => 'Appareil révoqué.']);
    }
}
