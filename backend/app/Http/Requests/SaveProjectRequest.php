<?php

namespace App\Http\Requests;

use App\Services\AccountCountryService;
use App\Support\EnglishTexts;
use App\Support\AccountFields;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Services\AccountCredentials;
use App\Services\GovernanceService;
use App\Services\UserScopeService;
use App\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;

/**
 * Validation unique de création et de modification d'un projet.
 *
 * Utilisée par le portail Web et par l'API (mobile/tablette) : mêmes champs,
 * mêmes règles, mêmes messages, quel que soit le client.
 */
class SaveProjectRequest extends FormRequest
{
    /** Le mot de passe fabriqué ici pour le premier Admin Projet : il part ensuite par e-mail. */
    public ?string $generatedPassword = null;

    /** Dit si la personne a le droit d’envoyer ce formulaire. */
    public function authorize(): bool
    {
        abort_unless(
            app(UserScopeService::class)->organizations($this->user())->whereKey($this->organization()->id)->exists(),
            404,
        );
        $project = $this->route('project');
        if ($project instanceof Project) {
            abort_unless($project->organization_id === $this->organization()->id, 404);
            Gate::forUser($this->user())->authorize('update', $project);
        }

        // Créer un Admin Projet en même temps que le projet, c'est aussi créer un compte (lot D2).
        abort_if(
            ! $project && $this->filled('admin') && ! $this->user()?->hasPermission('users.manage'),
            403, 'Vous ne pouvez pas créer de compte : ce droit est désactivé pour votre Coordination.',
        );

        return (bool) $this->user()?->hasPermission('projects.manage');
    }

    /** Range les informations avant de les vérifier. */
    protected function prepareForValidation(): void
    {
        // Compatibilité : les anciens clients n'envoient que is_active.
        if (! $this->filled('status')) {
            $this->merge(['status' => $this->has('is_active') && ! $this->boolean('is_active') ? 'suspended' : 'active']);
        }
        if ($this->has('admin') && in_array($this->input('admin'), ['', null], true)) {
            $this->request->remove('admin');
        }
        // Une liste montrée mais sans case cochée veut dire « aucun » : on la garde, vide.
        foreach (['donor_ids', 'program_ids'] as $key) {
            if ($this->has($key) && in_array($this->input($key), ['', null], true)) {
                $this->merge([$key => []]);
            }
        }
        // Section « Admin Projet » facultative : un bloc entièrement vide est ignoré.
        $admin = $this->input('admin');
        if (is_array($admin) && collect($admin)->filter(fn ($value) => filled($value))->isEmpty()) {
            $this->request->remove('admin');
        } elseif (is_array($admin)) {
            // Mêmes règles que tous les autres comptes, avec le pays de la coordination choisie.
            $country = app(AccountCountryService::class)->forScope('mission', $this->input('mission_id'));
            $admin = [...$admin, ...AccountFields::clean($admin, $country)];
            // Le serveur fabrique le mot de passe (décision du 29/12/2026). Exceptions : un compte créé sans
            // Internet arrive avec son empreinte, et une ancienne application envoie un mot de passe tapé.
            if (! $this->is('api/*') || (blank($admin['password'] ?? null) && blank($admin['password_hash'] ?? null))) {
                $admin['password'] = $admin['password_confirmation'] = $this->generatedPassword = AccountCredentials::password();
                unset($admin['password_hash']);
            }
            $this->merge(['admin' => $admin]);
        }
    }

    /** Les règles : ce qui est obligatoire, et ce qui est permis. */
    public function rules(): array
    {
        $organization = $this->organization();
        $project = $this->route('project') instanceof Project ? $this->route('project') : null;

        return [
            'mission_id' => ['required', 'uuid', 'exists:missions,id'],
            'code' => ['required', 'alpha_dash', 'max:50', Rule::unique('projects')->where('organization_id', $organization->id)->ignore($project?->id)],
            'name' => ['required', 'string', 'max:180'],
            'implementing_partner' => ['nullable', 'string', 'max:190'],
            'donor_reference_code' => ['nullable', 'string', 'max:120'],
            'moh_program_code' => ['nullable', 'string', 'max:120'],
            'responsible_name' => ['nullable', 'string', 'max:160'],
            'responsible_contact' => ['nullable', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            // AM-114 / DEC-06 : un projet actif doit porter ses trois paramètres d'approvisionnement.
            'order_period_months' => ['nullable', 'required_if:status,active', 'integer', 'min:1', 'max:24'],
            'delivery_lead_time_months' => ['nullable', 'required_if:status,active', 'integer', 'min:1', 'max:24'],
            // Décision D-06 : les mêmes valeurs que pour une FOSA.
            'safety_stock_months' => ['nullable', 'required_if:status,active', 'numeric', Rule::in(\App\Models\HealthFacility::SAFETY_STOCK_OPTIONS)],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            // Décision E1 : projet bailleur ou programme national (un bailleur au plus).
            'type' => ['nullable', Rule::in(array_keys(Project::TYPES))],
            'donor_ids' => ['nullable', 'array', 'max:1'],
            'donor_ids.*' => ['uuid', Rule::exists('donors', 'id')->where('organization_id', $organization->id)],
            'program_ids' => ['nullable', 'array'],
            'program_ids.*' => ['uuid', Rule::exists('programs', 'id')->where('organization_id', $organization->id)],
            ...($project ? [] : $this->adminRules()),
        ];
    }

    /** Les phrases montrées quand une règle n’est pas suivie. */
    public function messages(): array
    {
        return [
            'donor_ids.max' => 'Un projet est rattaché à un seul bailleur : créez un projet par code bailleur.',
            'required_if' => 'Le champ :attribute est obligatoire pour un projet actif.',
            'status.in' => 'Le statut doit être Brouillon, Actif, Suspendu ou Clôturé.',
            'safety_stock_months.in' => 'Le stock de sécurité doit être de 0,25 ; 0,5 ; 0,75 ; 1 ; 1,5 ou 2 mois.',
        ];
    }

    /** Le nom français de chaque champ. */
    public function attributes(): array
    {
        return EnglishTexts::translated([
            'implementing_partner' => 'organisation / programme de mise en œuvre',
            'donor_reference_code' => 'code bailleur',
            'moh_program_code' => 'code programme MoH',
            'responsible_name' => 'responsable du projet',
            'responsible_contact' => 'contact du responsable',
            'status' => 'statut',
            'type' => 'type de projet',
            'order_period_months' => 'périodicité de commande',
            'delivery_lead_time_months' => 'délai de livraison',
            'safety_stock_months' => 'stock de sécurité',
        ]);
    }

    /** Dernières vérifications, une fois que tout est bien écrit. */
    protected function passedValidation(): void
    {
        $organization = $this->organization();
        $mission = Mission::findOrFail($this->input('mission_id'));
        abort_unless($mission->organization_id === $organization->id, 422, 'La mission ne dépend pas de cette organisation.');
        if (app(GovernanceService::class)->roleCode($this->user()) === GovernanceService::COORDINATION_ADMIN) {
            abort_unless(app(UserScopeService::class)->coordinationMissionIds($this->user())->contains($mission->id), 403);
        }
    }

    /** Données prêtes pour ProjectProvisioningService. */
    public function projectData(): array
    {
        $data = $this->validated();
        $data['is_active'] = $data['status'] === 'active';

        return $data;
    }

    /** Les règles pour le compte de l’administrateur du projet. */
    private function adminRules(): array
    {
        return [
            'admin' => ['nullable', 'array'],
            'admin.first_name' => AccountFields::name(required: 'required_with:admin'),
            'admin.last_name' => AccountFields::name(required: 'required_with:admin'),
            'admin.email' => AccountFields::email(required: 'required_with:admin'),
            'admin.phone' => AccountFields::phone(),
            'admin.username' => AccountFields::username(required: false),
            // Mot de passe obligatoire pour le premier admin, sauf s'il arrive en empreinte (H-2).
            'admin.password' => [\Illuminate\Validation\Rule::requiredIf(fn () => is_array($this->input('admin')) && blank($this->input('admin.password_hash'))), 'nullable', 'confirmed', PasswordPolicy::rule()],
            // H-2 : projet créé sans internet, seulement l'empreinte du mot de passe.
            'admin.password_hash' => [...\App\Support\OfflinePasswordHash::rule(), 'prohibits:admin.password'],
        ];
    }

    /** Retrouve l’organisation du projet. */
    private function organization(): Organization
    {
        $organization = $this->route('organization');

        return $organization instanceof Organization ? $organization : Organization::findOrFail($organization);
    }
}
