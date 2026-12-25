<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AppSettingsService;
use App\Services\AuditService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Les réglages personnels, côté téléphone : apparence et double authentification. */
class PreferenceController extends Controller
{
    public function __construct(
        private TwoFactorService $twoFactor,
        private AuditService $audit,
        private AppSettingsService $settings,
    ) {
    }

    /**
     * Changer l'apparence. Elle suit la personne sur le site et sur le téléphone.
     *
     * Adresse : PUT /auth/theme.
     * Qui : toute personne connectée.
     * Téléphone : page « Paramètres », apparence claire ou sombre.
     * Site : menu du haut et page « Paramètres ».
     * Change : l’apparence, sur le site et sur le téléphone.
     * Protection : chacun ne touche qu’à son propre compte.
     */
    public function theme(Request $request): JsonResponse
    {
        $data = $request->validate(['theme_preference' => ['required', Rule::in(AppSettingsService::THEMES)]]);
        $request->user()->update($data);

        return response()->json($data);
    }

    /**
     * Étape 1 : le mot de passe, puis on reçoit la clé secrète.
     *
     * Adresse : POST /auth/two-factor.
     * Qui : toute personne connectée.
     * Téléphone : page « Paramètres », bouton « Activer ».
     * Site : page « Paramètres », double authentification.
     * Change : une clé secrète est préparée. Rien n’est encore allumé.
     * Protection : le mot de passe est redemandé. 6 essais par minute. La réponse n’est jamais recopiée dans la
     *   base.
     */
    public function start(Request $request): JsonResponse
    {
        $this->checkPassword($request);
        abort_if($request->user()->hasTwoFactor(), 422, 'La double authentification est déjà active.');
        $secret = $this->twoFactor->begin($request->user());

        return response()->json(['secret' => $secret, 'uri' => $this->twoFactor->uri($request->user())]);
    }

    /**
     * Étape 2 : un premier code juste, et la protection s'allume.
     *
     * Adresse : POST /auth/two-factor/confirm.
     * Qui : toute personne connectée.
     * Téléphone : page « Paramètres », bouton « Valider ».
     * Site : page « Paramètres », double authentification.
     * Change : la protection s’allume et les codes de secours sont donnés. C’est noté au journal.
     * Protection : il faut un code juste. 6 essais par minute. La réponse n’est jamais recopiée dans la base.
     */
    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $codes = $this->twoFactor->confirm($request->user(), $data['code']) ?? $this->wrongCode();
        $this->audit->record($request, 'two_factor.enabled', $request->user());

        return response()->json(['recovery_codes' => $codes]);
    }

    /**
     * Éteindre : mot de passe ET code.
     *
     * Adresse : DELETE /auth/two-factor.
     * Qui : toute personne connectée.
     * Téléphone : page « Paramètres », double authentification.
     * Site : page « Paramètres », double authentification.
     * Change : la protection s’éteint. C’est noté au journal.
     * Protection : mot de passe ET code. Refusé si Sago l’a rendue obligatoire pour tous.
     */
    public function disable(Request $request): JsonResponse
    {
        $this->checkPassword($request);
        abort_if(
            $this->settings->twoFactorRequired(),
            422,
            'La double authentification est obligatoire pour toute l’application.',
        );
        if (! $this->twoFactor->verify($request->user(), (string) $request->input('code'))) {
            $this->wrongCode();
        }
        $this->twoFactor->disable($request->user());
        $this->audit->record($request, 'two_factor.disabled', $request->user());

        return response()->json(['message' => 'Double authentification désactivée.']);
    }

    /** Le mot de passe est redemandé : un téléphone laissé ouvert ne suffit pas. */
    private function checkPassword(Request $request): void
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password:sanctum']]);
    }

    /** Répond que le code n’est pas le bon. */
    private function wrongCode(): never
    {
        throw ValidationException::withMessages(['code' => ['Code incorrect ou déjà utilisé.']]);
    }
}
