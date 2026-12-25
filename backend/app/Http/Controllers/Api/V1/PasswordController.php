<?php

namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Support\PasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
/** Le changement de mot de passe. */
class PasswordController extends Controller
{
    public function __construct(private AuditService $audit)
    {
    }

    /**
     * Change le mot de passe, après avoir vérifié l’ancien.
     *
     * Adresse : PUT /auth/password.
     * Qui : toute personne connectée.
     * Téléphone : page « Changer mon mot de passe ».
     * Site : page « Mon profil ».
     * Change : le mot de passe. Les autres téléphones sont déconnectés. C’est noté au journal, sans le mot de
     *   passe.
     * Protection : l’ancien mot de passe est redemandé. On range seulement une empreinte : personne ne peut relire
     *   le mot de passe.
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ]);
        $request->user()->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        // Le ticket (jeton) du téléphone qui vient de changer le mot de passe.
        $current = $request->user()->currentAccessToken();
        // On garde ce ticket-là et on déchire tous les autres : les autres téléphones sont déconnectés.
        $request->user()
            ->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($query) => $query->whereKeyNot($current->getKey()))
            ->delete();
        $this->audit->record($request, 'user.password_changed', $request->user());
        return response()->json(['message' => 'Mot de passe modifié.']);
    }
}
