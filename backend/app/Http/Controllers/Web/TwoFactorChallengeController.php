<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LoginGuardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** La deuxième porte du site : après le mot de passe, on demande le code du téléphone. */
class TwoFactorChallengeController extends Controller
{
    /** Le petit papier gardé entre les deux portes. */
    public const SESSION_KEY = 'two_factor_login';

    /** On a 10 minutes pour donner son code. */
    private const MINUTES = 10;

    /** Montre la page qui demande le code. */
    public function create(Request $request): View|RedirectResponse
    {
        return $this->pendingUser($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    /** Vérifie le code à six chiffres. */
    public function store(Request $request, LoginGuardService $guard, AuthController $login, AuditService $audit): RedirectResponse
    {
        // Pas de mot de passe donné avant, ou trop tard : retour à la première porte.
        if (! $user = $this->pendingUser($request)) {
            return redirect()->route('login')->withErrors(['login' => 'Le temps est écoulé. Reconnectez-vous.']);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        // Le compte a pu être désactivé entre les deux portes.
        if ($reason = EnsureAccountIsActive::blockingReason($user)) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('login')->withErrors(['login' => $reason]);
        }
        if (! $guard->codeIsValid($user, $data['code'])) {
            $audit->record($request, 'auth.two_factor_failed', $user);
            // Trop d'erreurs : la porte est fermée, on recommence depuis le début.
            if ($user->locked_until?->isFuture()) {
                $request->session()->forget(self::SESSION_KEY);

                return redirect()->route('login')->withErrors(['login' => 'Compte temporairement verrouillé. Réessayez plus tard.']);
            }

            return back()->withErrors(['code' => 'Code incorrect ou déjà utilisé.']);
        }

        // Les deux clés sont bonnes : la personne entre.
        $remember = (bool) $request->session()->pull(self::SESSION_KEY)['remember'];

        return $login->enter($request, $user, $remember);
    }

    /** Retrouver la personne qui a déjà donné le bon mot de passe. */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        if (! $pending || $pending['at'] < now()->subMinutes(self::MINUTES)->getTimestamp()) {
            return null;
        }
        $user = User::find($pending['user_id']);

        // Le mot de passe a changé entre-temps : le petit papier ne vaut plus rien.
        return $user && hash_equals($pending['password'], hash('sha256', $user->password)) ? $user : null;
    }
}
