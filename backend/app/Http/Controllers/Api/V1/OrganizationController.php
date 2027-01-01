<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksOrganizationAccess;
use App\Http\Controllers\Concerns\RequiresPlatformAdmin;
use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountCountryService;
use App\Services\AccountCredentials;
use App\Services\AuditService;
use App\Services\CoordinationProvisioningService;
use App\Services\GovernanceService;
use App\Services\UserScopeService;
use App\Support\AccountFields;
use App\Support\PasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/** Les organisations (les ONG). */
class OrganizationController extends Controller
{
    use RequiresPlatformAdmin;
    use ChecksOrganizationAccess;

    public function __construct(
        private AuditService $audit,
        private UserScopeService $scopes,
        private CoordinationProvisioningService $coordinations,
    ) {
    }

    /**
     * Montre les organisations.
     *
     * Adresse : GET /organizations.
     * Qui : Admin Sago (droit « organizations.view »).
     * Téléphone : page « Organisations ».
     * Site : page « Organisations ».
     * Change : rien, on lit seulement.
     * Protection : réservé à l’Admin Sago.
     */
    public function index(Request $request): JsonResponse
    {
        $organizations = $this->scopes->organizations($request->user())
            ->withCount('missions')
            ->when($request->string('search')->toString(), fn ($query, $search) => $query
                ->whereContains(['name', 'code'], $search))
            ->when($request->has('active'), fn ($query) => $query->where('is_active', $request->boolean('active')))
            ->orderBy('name')->paginate(20);

        return response()->json($organizations);
    }

    /**
     * Montre une organisation.
     *
     * Adresse : GET /organizations/{organization}.
     * Qui : Admin Sago (droit « organizations.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Organisations », la fiche.
     * Change : rien, on lit seulement.
     * Protection : réservé à l’Admin Sago. Une organisation inconnue répond « introuvable ».
     */
    public function show(Request $request, Organization $organization): JsonResponse
    {
        $this->accessible($request, $organization);

        return response()->json(['organization' => $organization->load('countries:id,iso2,name')]);
    }

    /**
     * Montre les organisations rangées aux archives.
     *
     * Adresse : GET /organizations/archived.
     * Qui : Admin Sago (droit « organizations.view »).
     * Téléphone : page « Organisations », les archives.
     * Site : page « Organisations », les archives.
     * Change : rien, on lit seulement.
     * Protection : réservé à l’Admin Sago.
     */
    public function archived(Request $request): JsonResponse
    {
        return response()->json(
            $this->scopes->archivedOrganizations($request->user())
                ->latest('deleted_at')
                ->paginate(20),
        );
    }

    /**
     * Ressort une organisation des archives.
     *
     * Adresse : POST /organizations/archived/{organization}/restore.
     * Qui : Admin Sago (droit « organizations.manage »).
     * Téléphone : page « Organisations », bouton « Restaurer ».
     * Site : page « Organisations », bouton « Restaurer ».
     * Change : l’organisation revient et redevient active. C’est noté au journal.
     * Protection : réservé à l’Admin Sago.
     */
    public function restore(Request $request, string $organization): JsonResponse
    {
        $this->platformAdmin($request);
        $model = $this->scopes->archivedOrganizations($request->user())->findOrFail($organization);
        $model->restore();
        $model->update(['is_active' => true]);
        $this->audit->record($request, 'organization.restored', $model);

        return response()->json(['organization' => $model]);
    }

    /**
     * Crée une organisation, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations.
     * Qui : Admin Sago (droit « organizations.manage »).
     * Téléphone : page « Nouvelle organisation ».
     * Site : page « Organisations », nouvelle organisation.
     * Change : l’organisation, ses pays, ses coordinations et son premier Admin Coordination. C’est noté au
     *   journal.
     * Protection : tout est créé, ou rien (transaction). Le logo est effacé si la création échoue. Le serveur
     *   fabrique le mot de passe et l’envoie par e-mail ; il change à la première connexion. Réservé à l’admin sago.
     */
    public function store(Request $request): JsonResponse
    {
        $this->platformAdmin($request);
        [$organizationData, $countryIds, $adminData] = $this->creationData($request);
        $logoPath = $request->file('logo')?->store('organizations', 'public');
        if ($logoPath) {
            $organizationData['logo_path'] = $logoPath;
        }
        try {
            [$organization, $user, $temporaryPassword] = DB::transaction(function () use ($request, $organizationData, $countryIds, $adminData): array {
                $organization = Organization::create($organizationData);
                $organization->countries()->sync($countryIds);
                // Une coordination naît pour chaque pays.
                $missions = $this->coordinations->provision($organization, $countryIds);
                $primaryCountryId = $organization->geographic_access_type === 'single_country'
                    ? $countryIds[0]
                    : $adminData['admin_country_id'];
                // Une ancienne application peut encore envoyer un mot de passe tapé.
                $temporaryPassword = $adminData['admin_password'] ?? AccountCredentials::password();
                $user = User::create([
                    'organization_id' => $organization->id,
                    'name' => trim($adminData['admin_first_name'].' '.$adminData['admin_last_name']),
                    'first_name' => $adminData['admin_first_name'],
                    'last_name' => $adminData['admin_last_name'],
                    'email' => $adminData['admin_email'],
                    'phone' => $adminData['admin_phone'] ?? null,
                    'username' => strtolower($adminData['admin_username']),
                    'password' => $temporaryPassword,
                    'is_active' => ($adminData['admin_status'] ?? 'active') === 'active',
                    'must_change_password' => true,
                ]);
                $role = Role::where('code', GovernanceService::COORDINATION_ADMIN)
                    ->where('is_active', true)
                    ->firstOrFail();
                $user->roles()->attach($role, [
                    'scope_type' => 'mission',
                    'scope_id' => $missions->get($primaryCountryId)->id,
                ]);
                $this->audit->record(
                    $request,
                    'organization.created',
                    $organization,
                    [],
                    $organization->only(['code', 'name', 'is_active']),
                );

                return [$organization, $user, $temporaryPassword];
            });
        } catch (Throwable $exception) {
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            throw $exception;
        }
        $sent = empty($adminData['admin_password'])
            ? app(AccountCredentials::class)->send($user, $temporaryPassword)
            : 'L’utilisateur devra modifier son mot de passe lors de sa première connexion.';

        return response()->json(
            [
                'organization' => $organization->load('countries'),
                'coordination_admin' => $user,
                'message' => "Compte créé avec succès. {$sent}",
            ],
            201,
        );
    }

    /** Vérifie les informations pour créer l’organisation et son administrateur. */
    private function creationData(Request $request): array
    {
        // Le pays choisi pour l'administrateur sert à compléter son numéro de téléphone.
        AccountFields::prepare(
            $request,
            app(AccountCountryService::class)->forCountryId($request->input('admin_country_id') ?: $request->input('country_ids.0')),
            'admin_',
        );
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', 'unique:organizations,code'],
            'name' => ['required', 'string', 'max:160'],
            'organization_type' => [
                'nullable',
                Rule::in(['ngo', 'ministry', 'national_program', 'united_nations', 'international_agency', 'other']),
            ],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'geographic_access_type' => ['required', Rule::in(['single_country', 'multi_country'])],
            'country_ids' => ['required', 'array', 'min:1'],
            'country_ids.*' => ['uuid', 'distinct', 'exists:countries,id'],
            'admin_first_name' => AccountFields::name(),
            'admin_last_name' => AccountFields::name(),
            'admin_email' => AccountFields::email(),
            'admin_phone' => AccountFields::phone(),
            'admin_username' => AccountFields::username(),
            'activation_mode' => ['nullable', Rule::in(['temporary_password', 'invitation'])],
            'admin_password' => [
                Rule::requiredIf($request->input('activation_mode') === 'temporary_password'),
                'nullable',
                'string',
                PasswordPolicy::rule(),
            ],
            'admin_status' => ['nullable', Rule::in(['active', 'inactive'])],
            'admin_country_id' => [
                Rule::requiredIf($request->input('geographic_access_type') === 'multi_country'),
                'nullable', 'uuid', 'exists:countries,id',
            ],
        ]);
        if ($data['geographic_access_type'] === 'single_country' && count($data['country_ids']) !== 1) {
            abort(422, 'Une organisation unipays doit avoir exactement un pays.');
        }
        if ($data['geographic_access_type'] === 'multi_country'
            && ! in_array($data['admin_country_id'] ?? null, $data['country_ids'], true)) {
            abort(422, 'La coordination principale doit correspondre à un pays autorisé.');
        }
        $country = Country::findOrFail($data['country_ids'][0]);
        $organizationData = collect($data)->only(['code', 'name', 'email', 'phone', 'geographic_access_type'])->all();
        $organizationData['organization_type'] = $data['organization_type'] ?? 'other';
        $organizationData['default_language'] = $data['default_language'] ?? 'fr';
        $organizationData['country_code'] = $data['geographic_access_type'] === 'single_country'
            ? $country->iso2
            : null;
        $organizationData['is_active'] = ($data['status'] ?? 'active') === 'active';

        return [$organizationData, $data['country_ids'], $data];
    }

    /**
     * Modifie une organisation.
     *
     * Adresse : PUT /organizations/{organization}.
     * Qui : Admin Sago (droit « organizations.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Organisations », bouton « Modifier ».
     * Change : la fiche de l’organisation. C’est noté au journal, avant et après.
     * Protection : réservé à l’Admin Sago.
     */
    public function update(Request $request, Organization $organization): JsonResponse
    {
        $this->platformAdmin($request);
        $this->accessible($request, $organization);
        $old = $organization->only([
            'code',
            'name',
            'legal_name',
            'email',
            'phone',
            'country_code',
            'address',
            'is_active',
        ]);
        $organization->update($this->validated($request, $organization));
        $this->audit->record(
            $request,
            'organization.updated',
            $organization,
            $old,
            $organization->only(array_keys($old)),
        );

        return response()->json(['organization' => $organization]);
    }

    /**
     * Range une organisation aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}.
     * Qui : Admin Sago (droit « organizations.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Organisations », bouton « Archiver ».
     * Change : l’organisation est rangée aux archives. C’est noté au journal.
     * Protection : réservé à l’Admin Sago. Rien n’est effacé.
     */
    public function destroy(Request $request, Organization $organization): JsonResponse
    {
        $this->platformAdmin($request);
        $this->accessible($request, $organization);
        $organization->update(['is_active' => false]);
        $organization->delete();
        $this->audit->record($request, 'organization.archived', $organization);

        return response()->json(status: 204);
    }

    /** Vérifie les informations écrites dans le formulaire. */
    private function validated(Request $request, ?Organization $organization = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('organizations')->ignore($organization?->id)],
            'name' => ['required', 'string', 'max:160'],
            'organization_type' => ['nullable', Rule::in([
                'ngo', 'ministry', 'national_program', 'united_nations',
                'international_agency', 'other',
            ])],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'address' => ['nullable', 'string', 'max:1000'],
            'manager_name' => ['nullable', 'string', 'max:160'],
            'manager_title' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['country_code'])) {
            $data['country_code'] = strtoupper($data['country_code']);
        }

        return $data;
    }
}
