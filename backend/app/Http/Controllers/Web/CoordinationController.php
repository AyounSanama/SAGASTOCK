<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Concerns\ReadsRefusalReason;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CoordinationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** AM-172 — Actions de « Ma Coordination » (Web). Mêmes règles que l'API. */
class CoordinationController extends Controller
{
    use ReadsRefusalReason;
    public function __construct(private readonly CoordinationService $coordination) {}

    /** Dit oui à une FOSA qui attend. */
    public function validateFacility(Request $request, string $facility): RedirectResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->validate($request, $model);

        return back()->with('status', "FOSA « {$model->name} » validée. L’Admin Projet peut maintenant créer ses comptes.");
    }

    /** Dit non à une FOSA, avec un motif. */
    public function refuseFacility(Request $request, string $facility): RedirectResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->refuse($request, $model, $this->reason($request));

        return back()->with('status', "FOSA « {$model->name} » refusée. Le motif est visible par l’Admin Projet.");
    }

    /** Met une FOSA en pause, avec un motif. */
    public function suspendFacility(Request $request, string $facility): RedirectResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->suspend($request, $model, $this->reason($request));

        return back()->with('status', "FOSA « {$model->name} » suspendue. Ses comptes n’ont plus accès à PharmaCare.");
    }

    /** Remet une FOSA en service. */
    public function reactivateFacility(Request $request, string $facility): RedirectResponse
    {
        $model = $this->coordination->facility($request->user(), $facility);
        $this->coordination->reactivate($request, $model);

        return back()->with('status', "FOSA « {$model->name} » réactivée.");
    }

    /** Éteint un compte. */
    public function suspendAccount(Request $request, User $user): RedirectResponse
    {
        $this->coordination->setAccountActive($request, $user, false);

        return back()->with('status', "Compte {$user->username} suspendu.");
    }

    /** Débloque un compte fermé après trop d’essais. */
    public function unlockAccount(Request $request, User $user): RedirectResponse
    {
        $this->coordination->unlockAccount($request, $user);

        return back()->with('status', "Compte {$user->username} débloqué. La personne peut se reconnecter.");
    }

    /** Rallume un compte. */
    public function reactivateAccount(Request $request, User $user): RedirectResponse
    {
        $this->coordination->setAccountActive($request, $user, true);

        return back()->with('status', "Compte {$user->username} réactivé.");
    }
}
