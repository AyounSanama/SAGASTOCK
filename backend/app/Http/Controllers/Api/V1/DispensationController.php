<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissionAndOrganization;
use App\Http\Controllers\Concerns\FindsUserSites;
use App\Http\Controllers\Controller;
use App\Models\Dispensation;
use App\Models\DispensationItem;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Site;
use App\Services\AccountCountryService;
use App\Services\AuditService;
use App\Services\OperationalNotifier;
use App\Services\PrescriptionPhotos;
use App\Services\SiteProductScope;
use App\Services\StockLedgerService;
use App\Services\UserScopeService;
use App\Support\FormFields;
use App\Support\PatientIdentity;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Les patients, leurs ordonnances et les médicaments remis. */
class DispensationController extends Controller
{
    use ChecksPermissionAndOrganization;
    use FindsUserSites;

    public function __construct(
        private UserScopeService $scopes,
        private StockLedgerService $ledger,
        private AuditService $audit,
        private PrescriptionPhotos $photos,
    ) {
    }

    /**
     * Montre les patients que la personne peut voir.
     *
     * Adresse : GET /organizations/{organization}/patients.
     * Qui : Admin FOSA et Agent FOSA (droit « patients.view »).
     * Téléphone : page « Patients ».
     * Site : page « Dispensation », les patients.
     * Change : rien, on lit seulement.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ».
     */
    public function patients(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'patients.view');
        return response()->json($this->patientQuery($request, $organization)
            ->when(
                $request->string('search')->toString(),
                fn ($q, $s) => $q->whereContains(['code', 'first_name', 'last_name', 'phone'], $s),
            )
            ->orderBy('last_name')->orderBy('first_name')->paginate(30));
    }

    /**
     * Montre les ordonnances et les remises d’un patient.
     *
     * Adresse : GET /organizations/{organization}/patients/{patient}/history.
     * Qui : Admin FOSA et Agent FOSA (droit « patients.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : aucun bouton aujourd’hui.
     * Change : rien, on lit seulement.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ».
     */
    public function patientHistory(Request $request, Organization $organization, Patient $patient): JsonResponse
    {
        $this->access($request, $organization, 'patients.view');
        abort_unless($this->patientQuery($request, $organization)->whereKey($patient->id)->exists(), 404);
        return response()->json([
            'patient' => $patient,
            'prescriptions' => $patient->prescriptions()
                ->with(['site', 'items.product', 'dispensations.items.batch'])->latest('prescribed_on')->get(),
            'dispensations' => $patient->dispensations()
                ->with(['site', 'prescription', 'items.product', 'items.batch'])
                ->latest('dispensed_at')
                ->get(),
        ]);
    }

    /**
     * Crée un patient, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/patients.
     * Qui : Admin FOSA (droit « patients.manage »).
     * Téléphone : bouton « Nouveau patient ».
     * Site : page « Dispensation », nouveau patient.
     * Change : une fiche patient de plus. C’est noté au journal.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ». Le même envoi reçu deux fois ne
     *   compte qu’une fois.
     */
    public function storePatient(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'patients.manage');
        if (
            $request->filled('client_reference')
            && ($existing = Patient::where('client_reference', $request->input('client_reference'))->first())
        ) {
            abort_unless($this->patientQuery($request, $organization)->whereKey($existing->id)->exists(), 404);
            return response()->json(['patient' => $existing]);
        }
        $data = $this->patientData($request, $organization);
        $site = $this->patientSite($request, $organization, $data['site_id'] ?? null);
        $patient = Patient::create([
            ...$data,
            'organization_id' => $organization->id,
            'site_id' => $site->id,
            'health_facility_id' => $site->health_facility_id,
        ]);
        $this->audit->record($request, 'patient.created', $patient);
        return response()->json(['patient' => $patient], 201);
    }

    /**
     * Modifie le patient.
     *
     * Adresse : PUT /organizations/{organization}/patients/{patient}.
     * Qui : Admin FOSA (droit « patients.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : aucun bouton aujourd’hui.
     * Change : la fiche du patient. C’est noté au journal, avant et après.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ».
     */
    public function updatePatient(Request $request, Organization $organization, Patient $patient): JsonResponse
    {
        $this->access($request, $organization, 'patients.manage');
        abort_unless($this->patientQuery($request, $organization)->whereKey($patient->id)->exists(), 404);
        $old = $patient->toArray();
        $data = $this->patientData($request, $organization, $patient);
        if (array_key_exists('site_id', $data)) {
            $site = $this->patientSite($request, $organization, $data['site_id']);
            $data['health_facility_id'] = $site->health_facility_id;
        }
        $patient->update($data);
        $this->audit->record($request, 'patient.updated', $patient, $old, $patient->fresh()->toArray());
        return response()->json(['patient' => $patient]);
    }

    /**
     * Complète une ancienne fiche : le sexe et l’âge qui manquent.
     *
     * Adresse : POST /organizations/{organization}/patients/complete.
     * Qui : Admin FOSA (droit « patients.manage »).
     * Téléphone : liste des patients, bouton « Compléter ».
     * Site : page « Dispensation », bouton « Compléter une fiche ».
     * Change : le sexe et la date de naissance, seulement s’ils manquent. C’est noté au journal.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ». Une valeur déjà écrite n’est
     *   jamais remplacée.
     */
    public function completePatient(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'patients.manage');
        $id = $request->validate(['patient_id' => ['required', 'uuid']])['patient_id'];
        $patient = $this->patientQuery($request, $organization)->findOrFail($id);
        PatientIdentity::prepare($request);
        $data = PatientIdentity::clean($request->validate(PatientIdentity::rules($request, $patient, complete: true), ['date_of_birth.required' => PatientIdentity::AGE_MESSAGE]));
        $old = $patient->toArray();
        if ($patient->date_of_birth === null) {
            $patient->fill(['date_of_birth' => $data['date_of_birth'], 'date_of_birth_estimated' => $data['date_of_birth_estimated']]);
        }
        if (in_array($patient->sex, [null, '', 'unknown'], true)) {
            $patient->sex = $data['sex'];
        }
        $patient->save();
        $this->audit->record($request, 'patient.updated', $patient, $old, $patient->fresh()->toArray());

        return response()->json(['patient' => $patient]);
    }

    /**
     * Range le patient aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/patients/{patient}.
     * Qui : Admin FOSA (droit « patients.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : aucun bouton aujourd’hui.
     * Change : le patient est rangé aux archives. C’est noté au journal.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ».
     */
    public function archivePatient(Request $request, Organization $organization, Patient $patient): JsonResponse
    {
        $this->access($request, $organization, 'patients.manage');
        abort_unless($this->patientQuery($request, $organization)->whereKey($patient->id)->exists(), 404);
        $patient->update(['is_active' => false]);
        $patient->delete();
        $this->audit->record($request, 'patient.archived', $patient);
        return response()->json(status: 204);
    }

    /**
     * Ressort le patient des archives.
     *
     * Adresse : POST /organizations/{organization}/patients/archived/{patient}/restore.
     * Qui : Admin FOSA (droit « patients.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : aucun bouton aujourd’hui.
     * Change : le patient revient. C’est noté au journal.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ».
     */
    public function restorePatient(Request $request, Organization $organization, string $patient): JsonResponse
    {
        $this->access($request, $organization, 'patients.manage');
        $model = Patient::onlyTrashed()->where('organization_id', $organization->id)
            ->whereIn('site_id', $this->siteIds($request, $organization))->findOrFail($patient);
        $model->restore();
        $model->update(['is_active' => true]);
        $this->audit->record($request, 'patient.restored', $model);
        return response()->json(['patient' => $model]);
    }

    /**
     * Montre les ordonnances.
     *
     * Adresse : GET /organizations/{organization}/prescriptions.
     * Qui : Admin FOSA et Agent FOSA (droit « prescriptions.view »).
     * Téléphone : page « Ordonnances ».
     * Site : page « Dispensation », les ordonnances.
     * Change : rien, on lit seulement.
     * Protection : droit et organisation vérifiés. On ne voit que les sites de la personne.
     */
    public function prescriptions(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'prescriptions.view');
        return response()->json(Prescription::with(['patient', 'site', 'items.product'])->where('organization_id', $organization->id)
            ->whereIn('site_id', $this->siteIds($request, $organization))
            ->when(
                $request->input('status'),
                fn ($q, $v) => $q->where('status', $v),
            )->latest('prescribed_on')->paginate(30));
    }

    /**
     * Montre la photo d’une ordonnance.
     *
     * Adresse : GET /organizations/{organization}/prescriptions/{id}/photo.
     * Qui : Admin FOSA et Agent FOSA (droit « prescriptions.view »).
     * Téléphone : page « Ordonnances », bouton « Voir l’ordonnance ».
     * Site : page « Dispensation », bouton « Voir l’ordonnance ».
     * Change : rien, mais l’ouverture est notée dans le journal.
     * Protection : droit et organisation vérifiés. Seulement les sites de la personne. Jamais gardée par le navigateur.
     */
    public function prescriptionPhoto(Request $request, Organization $organization, string $prescription): Response
    {
        $this->access($request, $organization, 'prescriptions.view');
        $paper = Prescription::where('organization_id', $organization->id)
            ->whereIn('site_id', $this->siteIds($request, $organization))->findOrFail($prescription);

        return $this->photo($request, $paper, $paper->attachment_path, $paper->attachment_mime_type, 'prescription.photo_viewed');
    }

    /**
     * Crée une ordonnance, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/prescriptions.
     * Qui : Admin FOSA et Agent FOSA (droit « prescriptions.manage »).
     * Téléphone : bouton « Nouvelle ordonnance ».
     * Site : page « Dispensation », bouton « Créer l’ordonnance ».
     * Change : une ordonnance et sa photo. Le stock ne bouge pas. C’est noté au journal.
     * Protection : on ne voit que les patients de ses FOSA, sinon « introuvable ». Seulement les médicaments de la
     *   Liste standard. La photo reçoit un nom secret et reste dans un dossier privé.
     */
    public function storePrescription(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'prescriptions.manage');
        if (
            $request->filled('client_reference')
            && ($existing = Prescription::where('client_reference', $request->input('client_reference'))->first())
        ) {
            abort_unless(
                $existing->organization_id === $organization->id
                    && $this->siteIds($request, $organization)->contains($existing->site_id),
                404,
            );
            return response()->json(['prescription' => $existing->load(['patient', 'site', 'items.product'])]);
        }
        $data = $request->validate([
            'client_reference' => ['nullable', 'uuid', 'unique:prescriptions,client_reference'],
            'patient_id' => ['required', 'uuid'],
            'site_id' => ['required', 'uuid'],
            'reference' => [
                ...FormFields::label(80),
                Rule::unique('prescriptions')->where('organization_id', $organization->id),
            ],
            'prescribed_on' => FormFields::pastDate(),
            'prescriber_name' => FormFields::name(190),
            'service_origin' => ['nullable', 'string', 'max:190'],
            'attachment' => FormFields::attachment(),
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.quantity_prescribed' => FormFields::number(),
            'items.*.dosage' => ['required', 'string', 'max:190'],
            'items.*.frequency' => ['required', 'string', 'max:120'],
            'items.*.duration' => ['required', 'string', 'max:120'],
            'items.*.instructions' => ['nullable', 'string', 'max:1000'],
            'items.*.substitution_authorized' => ['nullable', 'boolean'],
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        $patient = $this->patientQuery($request, $organization)
            ->where('is_active', true)
            ->findOrFail($data['patient_id']);
        abort_unless(
            $patient->site_id === null || $patient->site_id === $site->id,
            422,
            'Le patient appartient à une autre formation sanitaire.',
        );
        $productIds = collect($data['items'])->pluck('product_id')->unique();
        abort_unless(
            $this->allowedProducts($request, $organization)
                ->whereIn('id', $productIds)
                ->count() === $productIds
                ->count(),
            422,
            'Un produit ne fait pas partie de la liste standard autorisée pour ce projet.',
        );
        $attachmentFile = $request->file('attachment');
        $attachment = $this->photos->keep($attachmentFile, 'prescriptions');
        // On range l’ordonnance, ses lignes et sa photo : tout, ou rien.
        $prescription = $this->saveWithPhoto($attachment, function () use ($data, $organization, $patient, $site, $request, $attachment, $attachmentFile) {
            if ($patient->site_id === null) {
                $patient->update(['site_id' => $site->id, 'health_facility_id' => $site->health_facility_id]);
            }
            $model = Prescription::create([
                ...collect($data)->except(['items', 'attachment'])->all(),
                'attachment_path' => $attachment,
                'attachment_original_name' => null,
                'attachment_mime_type' => $attachmentFile?->getMimeType(),
                'attachment_size' => $attachmentFile?->getSize(),
                'attachment_captured_at' => $attachmentFile ? now() : null,
                'organization_id' => $organization->id,
                'patient_id' => $patient->id,
                'site_id' => $site->id,
                'created_by' => $request->user()->id,
                // Validation clinique masquée en V1 (C-07) : statut distinct, jamais « validée ».
                'status' => config('pharmacare_v1.features.clinical_validation')
                    ? 'draft'
                    : Prescription::STATUS_VALIDATION_NOT_REQUIRED,
            ]);
            foreach ($data['items'] as $row) {
                $model->items()->create([
                    ...$row,
                    'substitution_authorized' => (bool) ($row['substitution_authorized'] ?? false),
                ]);
            }
            return $model;
        });
        $this->audit->record($request, 'prescription.created', $prescription);
        return response()->json(['prescription' => $prescription->fresh(['patient', 'site', 'items.product'])], 201);
    }

    /**
     * Dit oui ou non à une ordonnance.
     *
     * Adresse : POST /organizations/{organization}/prescriptions/{prescription}/validate.
     * Qui : aucun rôle aujourd’hui (droit « prescriptions.validate »).
     * Téléphone : page « Ordonnances », « Validation clinique » (cachée aujourd’hui).
     * Site : page « Dispensation », bouton « Valider » (caché aujourd’hui).
     * Change : l’ordonnance est acceptée ou refusée. C’est noté au journal.
     * Protection : étape fermée dans cette version, pour tout le monde. Les trois contrôles doivent être cochés.
     */
    public function validatePrescription(
        Request $request,
        Organization $organization,
        Prescription $prescription,
    ): JsonResponse {
        $this->access($request, $organization, 'prescriptions.validate');
        abort_unless(
            $prescription->organization_id === $organization->id
                && $this->siteIds($request, $organization)->contains($prescription->site_id),
            404,
        );
        abort_unless($prescription->status === 'draft', 422, 'Cette ordonnance ne peut plus être validée.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'clinical_validation_notes' => ['nullable', 'string', 'max:3000'],
            'rejection_reason' => [
                Rule::requiredIf($request->input('decision') === 'reject'),
                ...FormFields::reason('nullable', 3000),
            ],
            'protocol_confirmed' => [Rule::requiredIf($request->input('decision') === 'approve'), 'boolean'],
            'dosage_confirmed' => [Rule::requiredIf($request->input('decision') === 'approve'), 'boolean'],
            'contraindications_checked' => [Rule::requiredIf($request->input('decision') === 'approve'), 'boolean'],
        ]);
        $approved = $data['decision'] === 'approve';
        if (
            $approved
            && (! $data['protocol_confirmed'] || ! $data['dosage_confirmed'] || ! $data['contraindications_checked'])
        ) {
            throw ValidationException::withMessages(['decision' => 'Tous les contrôles cliniques doivent être confirmés.']);
        }
        $prescription->update([
            'status' => $approved ? 'validated' : 'rejected',
            'clinical_validation_notes' => $data['clinical_validation_notes'] ?? null,
            'rejection_reason' => $data['rejection_reason'] ?? null,
            'protocol_confirmed' => $approved,
            'dosage_confirmed' => $approved,
            'contraindications_checked' => $approved,
            'validated_by' => $request->user()->id,
            'validated_at' => now(),
        ]);
        $this->audit->record(
            $request,
            $approved ? 'prescription.validated' : 'prescription.rejected',
            $prescription,
            [],
            $data,
        );
        return response()->json(['prescription' => $prescription->fresh(['patient', 'site', 'items.product'])]);
    }

    /**
     * Montre les remises de médicaments.
     *
     * Adresse : GET /organizations/{organization}/dispensations.
     * Qui : Admin FOSA et Agent FOSA (droit « dispensations.view »).
     * Téléphone : page « Dispensation ».
     * Site : page « Dispensation ».
     * Change : rien, on lit seulement.
     * Protection : droit et organisation vérifiés. On ne voit que les sites de la personne.
     */
    public function dispensations(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'dispensations.view');
        return response()->json(Dispensation::with(['patient', 'prescription', 'site', 'items.product', 'items.batch'])
            ->where('organization_id', $organization->id)->whereIn('site_id', $this->siteIds($request, $organization))
            ->when(
                $request->input('status'),
                fn ($q, $v) => $q->where('status', $v),
            )->latest('dispensed_at')->paginate(30));
    }

    /**
     * Montre la photo gardée avec une remise.
     *
     * Adresse : GET /organizations/{organization}/dispensations/{id}/photo.
     * Qui : Admin FOSA et Agent FOSA (droit « dispensations.view »).
     * Téléphone : page « Dispensation », bouton « Voir l’ordonnance ».
     * Site : page « Dispensation », bouton « Voir l’ordonnance ».
     * Change : rien, mais l’ouverture est notée dans le journal.
     * Protection : droit et organisation vérifiés. Seulement les sites de la personne. Jamais gardée par le navigateur.
     */
    public function dispensationPhoto(Request $request, Organization $organization, string $dispensation): Response
    {
        $this->access($request, $organization, 'dispensations.view');
        $paper = Dispensation::where('organization_id', $organization->id)
            ->whereIn('site_id', $this->siteIds($request, $organization))->findOrFail($dispensation);

        return $this->photo($request, $paper, $paper->prescription_attachment_path, $paper->prescription_attachment_mime_type, 'dispensation.photo_viewed');
    }

    /** Ouvre la photo, note qui la regarde, puis la montre. */
    private function photo(Request $request, Prescription|Dispensation $paper, ?string $path, ?string $type, string $event): Response
    {
        abort_unless($this->photos->visibleTo($request->user()), 403);
        abort_unless($path && Storage::exists($path), 404);
        $content = $this->photos->open($path);
        $this->audit->record($request, $event, $paper);

        return response($content, 200, [
            'Content-Type' => in_array($type, ['image/jpeg', 'image/png', 'application/pdf'], true) ? $type : 'application/octet-stream',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Prépare les choix à proposer dans le formulaire.
     *
     * Adresse : GET /organizations/{organization}/dispensations/options.
     * Qui : Admin FOSA et Agent FOSA (droit « dispensations.manage »).
     * Téléphone : formulaire de dispensation.
     * Site : même formulaire.
     * Change : rien, on lit seulement.
     * Protection : droit et organisation vérifiés. On ne voit que les sites de la personne.
     */
    public function options(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'dispensations.manage');
        $sites = Site::with('healthFacility:id,name')
            ->whereIn('id', $this->siteIds($request, $organization))
            ->orderBy('name')
            ->get();
        return response()->json([
            'sites' => $sites,
            'patients' => $this->patientQuery($request, $organization)
                ->where('is_active', true)
                ->orderBy('last_name')
                ->get(),
            'prescriptions' => Prescription::with(['patient', 'items.product'])
                ->where('organization_id', $organization->id)
                ->whereIn('site_id', $sites->pluck('id'))
                ->whereIn('status', Prescription::DISPENSABLE_STATUSES)
                ->latest('prescribed_on')
                ->get(),
            'products' => $this->allowedProducts($request, $organization)
                ->with('codes:id,product_id,code_type,value,is_primary')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Propose les lots qui périment en premier.
     *
     * Adresse : GET /organizations/{organization}/dispensations/fefo.
     * Qui : Admin FOSA et Agent FOSA (droit « dispensations.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : aucun bouton aujourd’hui.
     * Change : rien, on lit seulement.
     * Protection : droit et organisation vérifiés. On ne voit que les sites de la personne.
     */
    public function fefoSuggestion(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'dispensations.manage');
        $data = $request->validate([
            'site_id' => ['required', 'uuid'],
            'product_id' => ['required', 'uuid'],
            'quantity' => FormFields::number(),
        ]);
        $site = $this->site($request, $organization, $data['site_id']);
        $product = $this->allowedProducts($request, $organization)->findOrFail($data['product_id']);
        $allocations = $this->ledger->fefo($organization, $site, $product->id, (float) $data['quantity']);
        return response()->json([
            'requested_quantity' => (float) $data['quantity'],
            'available_quantity' => $allocations->sum('suggested_quantity'),
            'allocations' => $allocations,
        ]);
    }

    /**
     * Crée une remise de médicaments, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/dispensations.
     * Qui : Admin FOSA et Agent FOSA (droit « dispensations.manage »).
     * Téléphone : bouton « Valider la dispensation ».
     * Site : page « Dispensation », bouton « Dispenser ».
     * Change : les boîtes sortent du stock, celles qui périment d’abord. C’est noté au journal.
     * Protection : droit et organisation vérifiés. On ne voit que les sites de la personne. Jamais plus que
     *   l’ordonnance. Le même envoi reçu deux fois ne sort les boîtes qu’une fois. Tout est enregistré, ou rien.
     *   Refusé (code 423) pendant un inventaire.
     */
    public function storeDispensation(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization, 'dispensations.manage');
        if (
            $request->filled('offline_uuid')
            && ($existing = Dispensation::where('offline_uuid', $request->input('offline_uuid'))->first())
        ) {
            abort_unless(
                $existing->organization_id === $organization->id
                    && $this->siteIds($request, $organization)->contains($existing->site_id),
                404,
            );
            return response()->json(['dispensation' => $existing->load([
                'patient',
                'prescription',
                'site',
                'items.product',
                'items.batch',
            ])]);
        }
        $data = $request->validate([
            'offline_uuid' => ['nullable', 'uuid'],
            'reference' => [
                ...FormFields::label(80),
                Rule::unique('dispensations')->where('organization_id', $organization->id),
            ],
            'patient_id' => ['required', 'uuid'],
            'prescription_id' => ['nullable', 'uuid'],
            'site_id' => ['required', 'uuid'],
            'attachment' => FormFields::attachment(),
            'destination_type' => [
                'nullable',
                Rule::in(array_values(array_filter([
                    'patient',
                    'hospital_service',
                    config('pharmacare_v1.features.community_dispensation') ? 'community' : null,
                    'other',
                ]))),
            ],
            'destination_name' => ['nullable', 'string', 'max:190'],
            'allow_partial' => ['nullable', 'boolean'],
            'dispensed_at' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.prescription_item_id' => ['nullable', 'uuid'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.quantity' => FormFields::number(),
        ]);
        $patient = $this->patientQuery($request, $organization)
            ->where('is_active', true)
            ->findOrFail($data['patient_id']);
        $site = $this->site($request, $organization, $data['site_id']);
        abort_unless(
            $patient->site_id === null || $patient->site_id === $site->id,
            422,
            'Le patient appartient à une autre formation sanitaire.',
        );
        $prescription = empty($data['prescription_id'])
            ? null
            : Prescription::where('organization_id', $organization->id)
                ->where('patient_id', $patient->id)
                ->whereIn('status', Prescription::DISPENSABLE_STATUSES)
                ->findOrFail($data['prescription_id']);
        $allowPartial = (bool) ($data['allow_partial'] ?? false);
        $attachmentFile = $request->file('attachment');
        $attachmentPath = $this->photos->keep($attachmentFile, 'dispensations');
        // On fait sortir les boîtes et on écrit la remise : tout, ou rien.
        $dispensation = $this->saveWithPhoto($attachmentPath, function () use ($data, $organization, $patient, $site, $prescription, $request, $allowPartial, $attachmentFile, $attachmentPath) {
            $model = Dispensation::create([
                ...collect($data)->except(['items', 'allow_partial', 'attachment'])->all(),
                'destination_type' => $data['destination_type'] ?? 'patient',
                'prescription_attachment_path' => $attachmentPath,
                'prescription_attachment_original_name' => null,
                'prescription_attachment_mime_type' => $attachmentFile?->getMimeType(),
                'prescription_attachment_size' => $attachmentFile?->getSize(),
                'prescription_attachment_captured_at' => $attachmentFile ? now() : null,
                'organization_id' => $organization->id,
                'patient_id' => $patient->id,
                'site_id' => $site->id,
                'prescription_id' => $prescription?->id,
                'status' => 'validated',
                'dispensed_by' => $request->user()->id,
            ]);
            $totalRequested = 0.0;
            $totalDispensed = 0.0;
            foreach ($data['items'] as $row) {
                $product = $this->allowedProducts($request, $organization)->findOrFail($row['product_id']);
                $requested = (float) $row['quantity'];
                $totalRequested += $requested;
                $prescriptionItem = empty($row['prescription_item_id'])
                    ? null
                    : PrescriptionItem::where('prescription_id', $prescription?->id)
                        ->where('product_id', $product->id)
                        ->findOrFail($row['prescription_item_id']);
                if (
                    $prescriptionItem
                    && (float) $prescriptionItem->quantity_dispensed + $requested > (float) $prescriptionItem->quantity_prescribed
                ) {
                    throw ValidationException::withMessages(['items' => 'La quantité dépasse le reliquat prescrit.']);
                }
                // Les lots qui périment en premier sortent en premier.
                $allocations = $this->ledger->fefo($organization, $site, $product->id, $requested);
                $available = (float) $allocations->sum('suggested_quantity');
                if (! $allowPartial && $available + .0001 < $requested) {
                    throw ValidationException::withMessages(['items' => "Stock insuffisant pour {$product->name}."]);
                }
                // La demande et le manque sont écrits une seule fois, sur la première ligne.
                $first = true;
                foreach ($allocations as $allocation) {
                    $movement = $this->ledger->record(
                        $organization,
                        $site,
                        $allocation['batch'],
                        'issue',
                        $allocation['suggested_quantity'],
                        $request->user()->id,
                        [
                            'reference_type' => 'dispensation',
                            'reference_id' => $model->id,
                            'reason' => 'Dispensation '.$model->reference,
                        ],
                    );
                    $model->items()->create([
                        'prescription_item_id' => $prescriptionItem?->id,
                        'product_id' => $product->id,
                        'batch_id' => $movement->batch_id,
                        'quantity_requested' => $first ? $requested : 0,
                        'quantity' => $allocation['suggested_quantity'],
                        'quantity_shortage' => $first ? max(0, $requested - $available) : 0,
                    ]);
                    $first = false;
                }
                $totalDispensed += $available;
                if ($prescriptionItem && $available > 0) {
                    $prescriptionItem->increment('quantity_dispensed', $available);
                }
            }
            // Rien donné : rupture. Une partie : partiel. Tout : validé.
            $status = $totalDispensed <= 0
                ? 'stockout'
                : ($totalDispensed + .0001 < $totalRequested ? 'partial' : 'validated');
            $model->update(['status' => $status]);
            if ($prescription) {
                $complete = $prescription->items()
                    ->get()
                    ->every(fn ($item) => (float) $item->quantity_dispensed >= (float) $item->quantity_prescribed);
                $prescription->update(['status' => $complete ? 'dispensed' : ($status === 'stockout' ? 'waiting_stock' : 'partially_dispensed')]);
            }
            return $model;
        });
        $this->audit->record($request, 'dispensation.recorded', $dispensation, [], ['status' => $dispensation->status]);
        return response()->json(
            ['dispensation' => $dispensation->fresh([
                'patient',
                'prescription',
                'site',
                'items.product',
                'items.batch',
            ])],
            201,
        );
    }

    /**
     * Enregistre tout, ou rien : si l'enregistrement est refusé ou tombe en
     * panne, la photo déjà rangée est effacée aussi.
     */
    private function saveWithPhoto(?string $photo, Closure $save): mixed
    {
        try {
            return DB::transaction($save);
        } catch (Throwable $error) {
            if ($photo) {
                Storage::delete($photo);
            }
            throw $error;
        }
    }

    /**
     * Reprend des médicaments déjà remis.
     *
     * Adresse : POST /organizations/{organization}/dispensations/{dispensation}/return.
     * Qui : Admin FOSA et Agent FOSA (droit « dispensations.manage »).
     * Téléphone : page « Dispensation », bouton « Retour de boîtes ».
     * Site : page « Dispensation », retour de médicaments.
     * Change : les boîtes en bon état reviennent dans le stock ; les autres vont en quarantaine, et le
     *   Responsable est prévenu. C’est noté au journal.
     * Protection : droit et organisation vérifiés. On ne voit que les sites de la personne. On ne reprend pas plus
     *   que ce qui a été remis. Le motif est obligatoire. Refusé (code 423) pendant un inventaire.
     */
    public function returnDispensation(
        Request $request,
        Organization $organization,
        Dispensation $dispensation,
    ): JsonResponse {
        $this->access($request, $organization, 'dispensations.manage');
        abort_unless(
            $dispensation->organization_id === $organization->id
                && $this->siteIds($request, $organization)->contains($dispensation->site_id),
            404,
        );
        $data = $request->validate([
            'reason' => FormFields::reason(),
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.dispensation_item_id' => ['required', 'uuid'],
            'items.*.quantity' => FormFields::number(),
            // « good » : bon état. « doubtful » : abîmé ou douteux. Rien : une ancienne version, comme avant.
            'items.*.condition' => ['nullable', Rule::in(['good', 'doubtful'])],
        ]);
        $isolated = false;
        DB::transaction(function () use ($data, $dispensation, $organization, $request, &$isolated) {
            foreach ($data['items'] as $row) {
                $item = DispensationItem::where('dispensation_id', $dispensation->id)->lockForUpdate()->findOrFail($row['dispensation_item_id']);
                $quantity = (float) $row['quantity'];
                if ((float) $item->quantity_returned + $quantity > (float) $item->quantity) {
                    throw ValidationException::withMessages(['items' => 'La quantité retournée dépasse la quantité dispensée.']);
                }
                $this->ledger->record(
                    $organization,
                    $dispensation->site,
                    $item->batch,
                    'return_in',
                    $quantity,
                    $request->user()->id,
                    [
                        'reference_type' => 'dispensation_return',
                        'reference_id' => $dispensation->id,
                        'reason' => $data['reason'],
                    ],
                );
                $item->increment('quantity_returned', $quantity);
                // Une boîte douteuse ne se redonne pas : elle est isolée tout de suite.
                if (($row['condition'] ?? 'good') === 'doubtful') {
                    $this->ledger->hold($organization, $dispensation->site, $item->batch, 'quarantine', $quantity, $request->user()->id, 'Retour de dispensation : '.$data['reason']);
                    $isolated = true;
                }
            }
            // Tout est revenu ? La remise devient « retournée ». Sinon, « en partie ».
            $dispensation->refresh()->load('items');
            $allReturned = $dispensation->items->every(fn ($item) => (float) $item->quantity_returned >= (float) $item->quantity);
            $dispensation->update(['status' => $allReturned ? 'returned' : 'partially_returned']);
        });
        $this->audit->record(
            $request,
            'dispensation.returned',
            $dispensation,
            [],
            ['reason' => $data['reason'], 'items' => $data['items']],
        );
        if ($isolated) {
            app(OperationalNotifier::class)->returnIsolated($dispensation, $request->user());
        }
        return response()->json(['dispensation' => $dispensation->fresh(['items.product', 'items.batch'])]);
    }

    /** Vérifie les informations d’un patient. */
    private function patientData(Request $request, Organization $organization, ?Patient $patient = null): array
    {
        // « 699 11 22 33 » devient « +237 699112233 », avec le pays du site du patient.
        $country = app(AccountCountryService::class);
        $request->merge(['phone' => FormFields::tidyPhone(
            $request->input('phone'),
            $country->forScope(
                'site',
                $request->input('site_id') ?? $patient?->site_id,
            ) ?? $country->forUser($request->user()),
            $patient?->phone,
        )]);

        PatientIdentity::prepare($request);

        return PatientIdentity::clean($request->validate([
            'id' => ['nullable', 'uuid', Rule::unique('patients')->ignore($patient?->id)],
            'client_reference' => ['nullable', 'uuid', Rule::unique('patients')->ignore($patient?->id)],
            'site_id' => ['nullable', 'uuid'],
            'code' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('patients')->where('organization_id', $organization->id)->ignore($patient?->id),
            ],
            'first_name' => FormFields::name(120),
            'last_name' => FormFields::name(120),
            ...PatientIdentity::rules($request, $patient),
            'phone' => FormFields::phone($patient?->phone),
            'external_identifier' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:1000'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'clinical_notes' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['date_of_birth.required' => PatientIdentity::AGE_MESSAGE]));
    }

    /** Les patients que la personne a le droit de voir. */
    private function patientQuery(Request $request, Organization $organization): Builder
    {
        // La règle est écrite une seule fois, dans UserScopeService.
        return $this->scopes->patients($request->user(), $organization);
    }

    /** Retrouve le site du patient. */
    private function patientSite(Request $request, Organization $organization, ?string $siteId): Site
    {
        if ($siteId) {
            return $this->site($request, $organization, $siteId);
        }
        $ids = $this->siteIds($request, $organization);
        if ($ids->count() !== 1) {
            throw ValidationException::withMessages(['site_id' => 'Veuillez sélectionner la formation sanitaire du patient.']);
        }
        return Site::findOrFail($ids->first());
    }

    /** Les produits qu'on peut donner dans les sites de la personne (Liste standard). */
    private function allowedProducts(Request $request, Organization $organization): Builder
    {
        return app(SiteProductScope::class)->forDispensing($organization, $this->siteIds($request, $organization));
    }
}
