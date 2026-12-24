<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AppSettingsService;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** La page « Paramètres » : apparence, langue, sécurité et réglages de toute l'application. */
class SettingsController extends Controller
{
    public function __construct(
        private AppSettingsService $settings,
        private TwoFactorService $twoFactor,
        private AuditService $audit,
        private GovernanceService $governance,
    ) {}

    /** Montre les paramètres du compte. */
    public function show(Request $request): View
    {
        return $this->page($request);
    }

    /** Changer l'apparence : clair, sombre ou comme l'appareil. */
    public function theme(Request $request): RedirectResponse|Response
    {
        $data = $request->validate(['theme' => ['required', Rule::in(AppSettingsService::THEMES)]]);
        $request->user()->update(['theme_preference' => $data['theme']]);

        // Le bouton de la barre du haut n'a pas besoin de recharger la page.
        return $request->expectsJson() ? response()->noContent() : back()->with('status', 'Apparence enregistrée.');
    }

    /** Étape 1 : on prouve que c'est bien nous (mot de passe), puis on reçoit le dessin à photographier. */
    public function startTwoFactor(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        abort_if($request->user()->hasTwoFactor(), 422, 'La double authentification est déjà active.');
        $this->twoFactor->begin($request->user());

        return $this->backToSecurity();
    }

    /** Étape 2 : on donne un premier code. S'il est bon, la protection s'allume. */
    public function confirmTwoFactor(Request $request): View|RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        if (! $codes = $this->twoFactor->confirm($request->user(), $data['code'])) {
            return $this->backToSecurity()->withErrors(['code' => 'Code incorrect ou déjà utilisé.']);
        }
        $this->audit->record($request, 'two_factor.enabled', $request->user());

        // Les codes de secours sont montrés une seule fois, sans jamais être gardés en clair.
        return $this->page($request, $codes);
    }

    /** Demander de nouveaux codes de secours. */
    public function recoveryCodes(Request $request): View
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        abort_unless($request->user()->hasTwoFactor(), 422, 'La double authentification n’est pas active.');
        $codes = $this->twoFactor->renewRecoveryCodes($request->user());
        $this->audit->record($request, 'two_factor.recovery_codes_renewed', $request->user());

        return $this->page($request, $codes);
    }

    /** Éteindre la protection : il faut le mot de passe ET un code. */
    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();
        // Une préparation abandonnée s'efface sans rien demander : elle ne protégeait encore rien.
        if ($user->hasTwoFactor()) {
            $data = $request->validate(['current_password' => ['required', 'current_password'], 'code' => ['required', 'string', 'max:20']]);
            if ($this->settings->twoFactorRequired()) {
                return $this->backToSecurity()->withErrors(['two_factor' => 'La double authentification est obligatoire pour toute l’application.']);
            }
            if (! $this->twoFactor->verify($user, $data['code'])) {
                return $this->backToSecurity()->withErrors(['code' => 'Code incorrect ou déjà utilisé.']);
            }
            $this->audit->record($request, 'two_factor.disabled', $user);
        }
        $this->twoFactor->disable($user);

        return $this->backToSecurity()->with('status', 'Double authentification désactivée.');
    }

    /** Réservé à l'Admin Sago : les réglages de toute l'application. */
    public function application(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_locale' => ['required', Rule::in(config('pharmacare_languages.translated_locales', ['fr']))],
            'default_theme' => ['required', Rule::in(AppSettingsService::THEMES)],
            'two_factor_required' => ['nullable', 'boolean'],
        ]);
        $data['two_factor_required'] = $request->boolean('two_factor_required') ? '1' : '0';
        // On ne peut pas imposer une règle qu'on ne suit pas soi-même : sinon on s'enferme dehors.
        if ($data['two_factor_required'] === '1' && ! $request->user()->hasTwoFactor()) {
            return back()->withErrors(['two_factor_required' => 'Activez d’abord la double authentification sur votre propre compte.']);
        }
        $old = $this->settings->all();
        $this->settings->save($data);
        $this->audit->record($request, 'application_settings.updated', null, $old, $this->settings->all());

        return redirect()->to(route('settings.show').'#application')->with('status', 'Paramètres de l’application enregistrés.');
    }

    /** Revenir au bon endroit de la page. */
    private function backToSecurity(): RedirectResponse
    {
        return redirect()->to(route('settings.show').'#securite');
    }

    /** Fabriquer la page. */
    private function page(Request $request, array $recoveryCodes = []): View
    {
        $user = $request->user();
        // Une clé est préparée mais pas encore confirmée : on montre le dessin.
        $pending = $user->two_factor_secret !== null && ! $user->hasTwoFactor();

        return view('settings.show', [
            'user' => $user,
            'theme' => $this->settings->themeFor($user),
            'languages' => collect(config('pharmacare_languages.translated_locales', ['fr']))
                ->mapWithKeys(fn (string $locale) => [$locale => config("pharmacare_languages.catalog.$locale", $locale)]),
            'pending' => $pending,
            'qrCode' => $pending ? $this->twoFactor->qrCode($user) : null,
            'recoveryCodes' => $recoveryCodes,
            'application' => $this->settings->all(),
            'isSago' => $this->governance->roleCode($user) === GovernanceService::SAGO_ADMIN,
        ]);
    }
}
