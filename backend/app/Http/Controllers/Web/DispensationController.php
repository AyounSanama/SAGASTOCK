<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\DispensationController as ClinicalApiController;
use App\Support\LocalTime;
use App\Http\Controllers\Controller;
use App\Models\Dispensation;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\Site;
use App\Services\PrescriptionPhotos;
use App\Services\UserScopeService;
use App\Support\ListPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Support\FormFields;

/** Les patients, leurs ordonnances et les médicaments remis. */
class DispensationController extends Controller
{
    public function __construct(private UserScopeService $scopes, private ClinicalApiController $clinical, private PrescriptionPhotos $photos) {}

    /** Montre les patients, ordonnances et remises. */
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPermission('dispensations.view') || $request->user()->hasPermission('dispensing.view'), 403);
        $organizations = $this->scopes->organizations($request->user())->orderBy('name')->get();
        $organization = $request->filled('organization_id')
            ? $organizations->firstWhere('id', $request->string('organization_id')->toString())
            : ($organizations->firstWhere('id', $request->user()->organization_id) ?? $organizations->first());
        abort_if(! $organization, $request->filled('organization_id') ? 404 : 403);
        $siteIds = $this->scopes->sites($request->user())->where('organization_id', $organization->id)->pluck('id');
        // Seulement les patients des sites de cet utilisateur, jamais ceux des autres FOSA.
        $patients = $this->scopes->patients($request->user(), $organization)->orderBy('last_name')->orderBy('first_name')->get();
        $prescriptions = Prescription::with(['patient', 'site', 'items.product'])->where('organization_id', $organization->id)->whereIn('site_id', $siteIds)->latest('prescribed_on')->get();
        $dispensations = Dispensation::with(['patient', 'prescription', 'site', 'items.product', 'items.batch'])->where('organization_id', $organization->id)->whereIn('site_id', $siteIds)->latest('dispensed_at')->get();
        $sites = Site::with('healthFacility:id,name')->whereIn('id', $siteIds)->orderBy('name')->get();
        // Les mêmes produits que le téléphone : ceux de la Liste standard des sites.
        $products = app(\App\Services\SiteProductScope::class)->forDispensing($organization, $siteIds)->where('is_active', true)->orderBy('name')->get();
        // Les tableaux sont coupés en pages ; les formulaires gardent toute la liste.
        $pages = [
            'prescriptionRows' => ListPages::of($prescriptions, 'ordonnances'),
            'dispensationRows' => ListPages::of($dispensations, 'remises'),
            'patientRows' => ListPages::of($patients, 'patients'),
        ];
        $seesPhotos = $this->photos->visibleTo($request->user());
        return view('dispensations.index', compact('organizations', 'organization', 'patients', 'prescriptions', 'dispensations', 'sites', 'products', 'seesPhotos') + $pages);
    }

    /** Crée un patient, après avoir vérifié les informations. */
    public function storePatient(Request $request, Organization $organization): RedirectResponse
    {
        $this->clinical->storePatient($request, $organization);
        return back()->with('status', 'Patient enregistré avec succès.');
    }
    /** Complète une ancienne fiche : le sexe et l'âge qui manquent. */
    public function completePatient(Request $request, Organization $organization): RedirectResponse
    {
        $this->clinical->completePatient($request, $organization);
        return back()->with('status', 'Fiche du patient complétée.');
    }
    /** Crée une ordonnance, après avoir vérifié les informations. */
    public function storePrescription(Request $request, Organization $organization): RedirectResponse
    {
        $this->clinical->storePrescription($request, $organization);
        // Une vieille ordonnance est acceptée, mais on le fait remarquer.
        if (LocalTime::today()->subMonthsNoOverflow(3)->toDateString() > (string) $request->input('prescribed_on')) {
            return back()->with('status', 'Ordonnance enregistrée. Attention : elle a plus de 3 mois.');
        }
        return back()->with('status', 'Ordonnance enregistrée et transmise pour validation clinique.');
    }
    /** Montre la photo d'une ordonnance. */
    public function prescriptionPhoto(Request $request, Organization $organization, string $prescription): Response
    {
        return $this->clinical->prescriptionPhoto($request, $organization, $prescription);
    }
    /** Montre la photo gardée avec une remise. */
    public function dispensationPhoto(Request $request, Organization $organization, string $dispensation): Response
    {
        return $this->clinical->dispensationPhoto($request, $organization, $dispensation);
    }
    /** Dit oui à une ordonnance. */
    public function validatePrescription(Request $request, Organization $organization, Prescription $prescription): RedirectResponse
    {
        $response = $this->clinical->validatePrescription($request, $organization, $prescription);
        $status = data_get($response->getData(true), 'prescription.status') === 'rejected' ? 'Ordonnance rejetée avec justification.' : 'Ordonnance validée cliniquement.';
        return back()->with('status', $status);
    }
    /** Crée une remise de médicaments, après avoir vérifié les informations. */
    public function storeDispensation(Request $request, Organization $organization): RedirectResponse
    {
        // Le droit d'abord : sinon la personne lirait « il manque la photo » au lieu de « droit désactivé ».
        abort_unless($request->user()->hasPermission('dispensations.manage'), 403);
        // Comme sur le téléphone : sans ordonnance enregistrée, la photo de l'ordonnance est obligatoire.
        $request->validate([
            'attachment' => [Rule::requiredIf(! $request->filled('prescription_id')), ...FormFields::attachment()],
        ], ['attachment.required' => 'Photographiez ou sélectionnez l’ordonnance.']);
        // L'heure tapée est celle du pays. On la traduit sur une copie, pour que
        // le formulaire garde ce que la personne a tapé s'il y a une erreur.
        $translated = clone $request;
        $translated->merge(['dispensed_at' => LocalTime::fromForm($request->input('dispensed_at'))]);
        $response = $this->clinical->storeDispensation($translated, $organization);
        $status = data_get($response->getData(true), 'dispensation.status');
        return back()->with('status', match ($status) { 'partial' => 'Dispensation partielle enregistrée ; reliquat en attente.', 'stockout' => 'Rupture enregistrée ; ordonnance mise en attente.', default => 'Dispensation validée et stock mis à jour.' });
    }
    /** Reprend des médicaments déjà remis. */
    public function returnDispensation(Request $request, Organization $organization, Dispensation $dispensation): RedirectResponse
    {
        $this->clinical->returnDispensation($request, $organization, $dispensation);
        return back()->with('status', $request->input('items.0.condition') === 'doubtful'
            ? 'Retour enregistré. Les boîtes sont en quarantaine.'
            : 'Retour enregistré. Les boîtes reviennent dans le stock.');
    }
}
