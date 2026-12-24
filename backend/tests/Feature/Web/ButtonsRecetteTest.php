<?php

namespace Tests\Feature\Web;

use App\Models\CatalogReference;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\SetupProgress;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Recette des boutons du site (Suivant, Annuler, Enregistrer, Valider…).
 * Chaque test reprend un défaut relevé (W-x) et vérifie qu'il est corrigé.
 */
class ButtonsRecetteTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    private Project $project;

    private User $coordination;

    private User $projectAdmin;

    private HealthFacility $facility;

    private string $level;

    private CatalogReference $adults;

    private CatalogReference $malaria;

    /** Prépare une organisation, une mission, un projet configuré, une FOSA validée et les comptes. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'MAROUA', 'name' => 'Coordination Maroua', 'is_active' => true]);
        $this->project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'GFF05', 'name' => 'Projet SSP']);
        $this->coordination = $this->user('coordination_admin', 'mission', $this->mission->id);
        $this->projectAdmin = $this->user('project_admin', 'project', $this->project->id);

        // La Coordination termine la configuration médicale du projet.
        $this->adults = CatalogReference::whereNull('organization_id')->where('code', 'POP-ADULT')->firstOrFail();
        $this->malaria = CatalogReference::create(['organization_id' => $this->organization->id, 'reference_type' => 'pathology', 'code' => 'PALU', 'name' => 'Paludisme simple']);
        $this->level = CatalogReference::whereNull('organization_id')->where('code', 'SSP')->value('id');
        Sanctum::actingAs($this->coordination);
        $this->putJson("/api/v1/projects/{$this->project->id}/medical-configuration", [
            'care_level_ids' => [$this->level],
            'target_population_ids' => [$this->adults->id],
            'pathologies' => [['pathology_id' => $this->malaria->id, 'target_population_ids' => [$this->adults->id]]],
        ])->assertOk();

        $this->facility = HealthFacility::create([
            'organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'CSI-1', 'name' => 'CSI Dogba',
            'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'validated_at' => now(),
        ]);
        $this->facility->projects()->attach($this->project);
        // Pour une nouvelle requête Web, on oublie la connexion par jeton.
        $this->app['auth']->forgetGuards();
    }

    /** Crée un compte actif avec son rôle et son périmètre. */
    private function user(string $role, string $scopeType, string $scopeId): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    /** W-2 : le script garde le nom et la valeur du bouton cliqué avant de désactiver les boutons. */
    public function test_loading_script_keeps_the_clicked_button_value(): void
    {
        $script = file_get_contents(public_path('js/pharmacare-portal.js'));
        $copy = strpos($script, 'copy.name = submitter.name');
        $disable = strpos($script, 'button.disabled = true');

        $this->assertNotFalse($copy, 'Le nom du bouton cliqué doit être recopié dans un champ caché.');
        $this->assertStringContainsString('copy.value = submitter.value', $script);
        $this->assertLessThan($disable, $copy, 'La copie doit se faire AVANT de désactiver les boutons.');
    }

    /** W-2 : côté serveur, « Enregistrer et continuer » (action=continue) mène à l'étape Projets. */
    public function test_mission_continue_button_goes_to_the_projects_step(): void
    {
        // Un rôle de recette qui gère les missions dans l'assistant.
        $role = Role::create(['code' => 'recette_missions', 'name' => 'Recette missions']);
        $role->permissions()->sync(Permission::whereIn('code', ['configuration.view', 'missions.manage', 'missions.view'])->pluck('id'));
        $owner = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $owner->roles()->attach($role, ['scope_type' => 'organization', 'scope_id' => $this->organization->id]);
        SetupProgress::current()->update(['completed_steps' => [1], 'created_by' => $owner->id]);

        $payload = ['name' => 'Mission Nord', 'code' => 'NORD', 'country_id' => $this->mission->country_id, 'status' => 'active', 'mission_id' => $this->mission->id];
        $this->actingAs($owner)->post(route('configuration.mission.save'), $payload + ['action' => 'continue'])
            ->assertSessionHasNoErrors()
            ->assertRedirectContains('/configuration/projects');
        $this->actingAs($owner)->post(route('configuration.mission.save'), $payload + ['action' => 'save'])
            ->assertSessionHasNoErrors()
            ->assertRedirectContains('/configuration/mission');
    }

    /** W-3 : un Admin Projet crée un « site_user » en choisissant la FOSA (site facultatif). */
    public function test_project_admin_creates_a_site_user_with_its_facility(): void
    {
        $page = $this->actingAs($this->projectAdmin)->get(route('users.index', ['create' => 1]))->assertOk();
        // Le script sait que la personne est Admin Projet : la FOSA s'affiche pour « site_user ».
        $page->assertSee('const creatorIsProjectAdmin = true', false)
            ->assertSee("roleCode === 'site_user' && creatorIsProjectAdmin", false);

        $this->actingAs($this->projectAdmin)->post(route('users.store'), [
            'first_name' => 'Awa', 'last_name' => 'Ngono', 'username' => 'awa_ngono', 'email' => 'awa@example.test',
            'role_id' => Role::where('code', 'site_user')->value('id'),
            'organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'project_id' => $this->project->id,
            'health_facility_id' => $this->facility->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $user = User::where('email', 'awa@example.test')->firstOrFail();
        $primary = $this->facility->sites()->where('is_primary', true)->value('id');
        $this->assertNotNull($primary, 'Sans site choisi, le site principal de la FOSA est utilisé.');
        $this->assertDatabaseHas('role_user', ['user_id' => $user->id, 'scope_type' => 'site', 'scope_id' => $primary]);
    }

    /** W-11 : l'ancienne page « Créer un compte » renvoie vers la liste, fenêtre ouverte. */
    public function test_old_user_creation_page_redirects_to_the_user_list(): void
    {
        $this->actingAs($this->projectAdmin)->get('/users/create')
            ->assertRedirect(route('users.index', ['create' => 1]));
    }

    /** W-12 : l'ancienne page « Nouvelle formation sanitaire » renvoie vers la page des FOSA. */
    public function test_old_facility_creation_page_redirects_to_the_facility_page(): void
    {
        $this->actingAs($this->projectAdmin)->get("/organizations/{$this->organization->id}/facilities/create")
            ->assertRedirect(route('modules.health-facilities', ['organization_id' => $this->organization->id]));
    }

    /** W-4 : après un refus, l'erreur s'affiche DANS la fenêtre « Ajouter », qui se rouvre avec la saisie. */
    public function test_facility_errors_are_shown_inside_the_create_window(): void
    {
        $page = route('modules.health-facilities');
        $this->actingAs($this->projectAdmin)->from($page)
            ->post(route('organizations.facilities.store', $this->organization), [
                'form_context' => 'facility-create-sheet', 'code' => 'CSI-NEW', 'name' => 'CSI Nouveau',
                'care_level_ids' => [$this->level],
            ])->assertRedirect($page)->assertSessionHasErrors(['target_population_ids', 'pathology_ids']);

        $html = $this->actingAs($this->projectAdmin)->get($page)->assertOk()
            ->assertSee('data-form-errors', false)
            ->assertSee('Le champ « population cible » est obligatoire.')
            ->assertSee('value="CSI Nouveau"', false)
            ->assertSee('data-required-choice="Cochez au moins une population cible."', false)
            ->getContent();
        // La fenêtre rouverte est bien « Ajouter », et l'erreur est à l'intérieur de son formulaire.
        $this->assertStringContainsString('getElementById("facility-create-sheet")', $html);
        $sheet = substr($html, strpos($html, 'id="facility-create-sheet"'));
        $this->assertLessThan(strpos($sheet, '</dialog>'), strpos($sheet, 'data-form-errors'));
    }

    /** W-4 : une erreur venue de « Modifier » rouvre « Modifier », pas « Ajouter ». */
    public function test_facility_edit_errors_reopen_the_edit_window(): void
    {
        $page = route('modules.health-facilities');
        $this->actingAs($this->projectAdmin)->from($page)
            ->put(route('organizations.facilities.update', [$this->organization, $this->facility]), [
                'form_context' => 'facility-edit-'.$this->facility->id, 'code' => '', 'name' => 'CSI Dogba modifié',
            ])->assertRedirect($page)->assertSessionHasErrors('code');

        $html = $this->actingAs($this->projectAdmin)->get($page)->assertOk()
            ->assertSee('value="CSI Dogba modifié"', false)
            ->getContent();
        $this->assertStringContainsString('getElementById("facility-edit-'.$this->facility->id.'")', $html);
        $this->assertStringNotContainsString('getElementById("facility-create-sheet")', $html);
    }

    /** W-4 : sans configuration médicale du projet, la fenêtre le dit clairement. */
    public function test_facility_window_warns_when_medical_configuration_is_missing(): void
    {
        $bare = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'VIDE', 'name' => 'Projet sans configuration']);
        $admin = $this->user('project_admin', 'project', $bare->id);

        $this->actingAs($admin)->get(route('modules.health-facilities'))->assertOk()
            ->assertSee("La Coordination n'a pas fini la configuration médicale de ce projet.", false);
    }

    /** Crée un Admin Site sur le site principal de la FOSA validée. */
    private function siteAdmin(): User
    {
        $site = app(\App\Services\HealthFacilityConfigurationService::class)->ensurePrimarySite($this->facility);

        return $this->user('site_admin', 'site', $site->id);
    }

    /** W-10 : après un refus, les lignes produit saisies sont renvoyées au script pour être recréées. */
    public function test_receipt_lines_come_back_after_an_error(): void
    {
        $admin = $this->siteAdmin();
        $page = route('organizations.receipts.index', $this->organization);
        $this->actingAs($admin)->from($page)->post(route('organizations.receipts.store', $this->organization), [
            'reference' => 'REC-1', 'received_on' => now()->toDateString(),
            'items' => [['product_id' => '', 'batch_number' => 'LOT-RECETTE-42', 'quantity_received' => 5]],
        ])->assertRedirect($page)->assertSessionHasErrors();

        $this->actingAs($admin)->get($page)->assertOk()
            ->assertSee('id="receipt-old-items"', false)
            ->assertSee('LOT-RECETTE-42', false);
    }

    /** W-13 : une erreur de « Nouveau patient » rouvre cette fenêtre, avec la saisie. */
    public function test_dispensing_page_reopens_the_window_that_failed(): void
    {
        $admin = $this->siteAdmin();
        $page = route('modules.dispensing');
        $this->actingAs($admin)->from($page)->post(route('organizations.patients.store', $this->organization), [
            'form_context' => 'patient-create', 'code' => 'PAT-RECETTE', 'first_name' => 'Awa', 'last_name' => '',
        ])->assertRedirect($page)->assertSessionHasErrors('last_name');

        $html = $this->actingAs($admin)->get($page)->assertOk()
            ->assertSee('value="PAT-RECETTE"', false)
            ->assertSee('data-dispensation-product', false)
            ->getContent();
        $this->assertStringContainsString('getElementById("patient-create")', $html);
    }

    /** W-17 : le compteur de l'assistant compte sur 12 étapes, comme le ruban. */
    public function test_configuration_counter_matches_the_twelve_steps(): void
    {
        $source = file_get_contents(resource_path('views/configuration/index.blade.php'));
        $this->assertStringContainsString('$totalSteps = 12;', $source);
        $this->assertStringNotContainsString('sur 11', $source);
    }
}
