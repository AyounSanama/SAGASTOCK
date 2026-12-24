<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\StandardList;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Lot V6 (24/12/2026) : l'épuration. La FOSA voit sa liste standard,
 * l'accueil parle français, et chaque page montre seulement l'utile.
 */
class V6CleanupTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    private Project $project;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA', 'is_active' => true]);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'CM', 'name' => 'Coordination CM', 'is_active' => true]);
        $this->project = $this->project('P-UN', 'Projet Un');
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'CSI', 'name' => 'CSI Un', 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$this->project->id]);
        $this->site = app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
    }

    /** Un projet de la coordination. */
    private function project(string $code, string $name): Project
    {
        return Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => $code, 'name' => $name]);
    }

    /** Un compte avec un rôle sur un endroit. */
    private function user(string $role, string $scopeType, string $scopeId): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    /** Une liste du projet, avec une version publiée et un brouillon. */
    private function standardList(Project $project): void
    {
        $list = StandardList::create(['organization_id' => $this->organization->id, 'scope_type' => 'project', 'scope_id' => $project->id, 'code' => 'L-'.$project->code, 'name' => 'Liste', 'is_active' => true]);
        foreach ([1 => ['published', 'Paracétamol publié'], 2 => ['draft', 'Morphine en brouillon']] as $number => [$status, $name]) {
            $product = Product::create(['organization_id' => $this->organization->id, 'code' => "PR-{$project->code}-$number", 'name' => $name, 'product_type' => 'medicine']);
            $list->versions()->create(['version_number' => $number, 'status' => $status])->products()->sync([$product->id]);
        }
    }

    /** R1 : la FOSA et l'Agent lisent la liste publiée, jamais le brouillon ni un autre projet. */
    public function test_facility_reads_only_the_published_list_of_its_project(): void
    {
        $this->standardList($this->project);
        $other = $this->project('P-DEUX', 'Projet Deux');
        $this->standardList($other);

        foreach (['site_admin', 'site_user'] as $role) {
            $user = $this->user($role, 'site', $this->site->id);
            $this->actingAs($user)->get('/standard-lists')->assertRedirect("/projects/{$this->project->id}/standard-list");
            $this->actingAs($user)->get("/projects/{$this->project->id}/standard-list")->assertOk()
                ->assertSee('Paracétamol publié')->assertDontSee('Morphine en brouillon')
                ->assertDontSee('État de la liste')->assertDontSee('Proposer les produits');
            $this->actingAs($user)->get("/projects/{$other->id}/standard-list")->assertNotFound();
            $this->actingAs($user)->post("/projects/{$this->project->id}/standard-list/generate")->assertForbidden();
        }
    }

    /** R1 : une FOSA dans deux projets choisit d'abord, sans voir de brouillon. */
    public function test_facility_with_two_projects_chooses_first(): void
    {
        $second = $this->project('P-DEUX', 'Projet Deux');
        $this->site->healthFacility->projects()->sync([$this->project->id, $second->id]);
        $this->standardList($this->project);

        $this->actingAs($this->user('site_user', 'site', $this->site->id))->get('/standard-lists')->assertOk()
            ->assertSee('Projet Un')->assertSee('Projet Deux')->assertSee('Publiée')->assertDontSee('Brouillon');
    }

    /** R2 et A8 : des actions en français, sans les connexions, sur le site et le téléphone. */
    public function test_home_activities_are_in_french_without_logins(): void
    {
        $user = $this->user('site_admin', 'site', $this->site->id);
        foreach (['auth.login', 'auth.logout', 'stock.movement.validated'] as $event) {
            AuditLog::create(['user_id' => $user->id, 'event' => $event]);
        }

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee('Stocks · Mouvement enregistré')->assertDontSee('Auth login')->assertDontSee('Connexions · Connexion');
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonCount(1, 'activities')
            ->assertJsonPath('activities.0.label', 'Stocks · Mouvement enregistré');
        // Le journal, lui, garde tout.
        $this->assertSame(1, AuditLog::where('event', 'auth.login')->count());
    }

    /** A2 à A7 : la FOSA ne voit plus ce qui ne la concerne pas. */
    public function test_facility_pages_show_only_what_is_useful(): void
    {
        $this->actingAs($this->user('site_admin', 'site', $this->site->id));
        $id = $this->organization->id;

        $this->get("/organizations/$id/stocks")->assertOk()
            ->assertDontSee('Transferts entre sites')->assertDontSee('<th>Site</th>', false)->assertSee('Soldes par produit et lot');
        $this->get("/organizations/$id/catalog?section=batches")->assertOk()
            ->assertDontSee('Indicateurs du catalogue')->assertDontSee('4. Lots');
        $this->get('/dispensations')->assertOk()
            ->assertDontSee('Ordonnances à valider')->assertDontSee('contrôles cliniques')->assertDontSee('FEFO');
        $this->get('/inventories')->assertOk()->assertDontSee('Écart valorisé');
    }

    /** A12 : l'Admin Projet choisit seulement parmi les rôles qu'il peut voir. */
    public function test_project_admin_filters_only_visible_roles(): void
    {
        $this->actingAs($this->user('project_admin', 'project', $this->project->id))->get('/users')->assertOk()
            ->assertViewHas('roles', fn ($roles) => $roles->pluck('code')->sort()->values()->all() === ['project_admin', 'site_admin', 'site_user']);
    }

    /** A16 : chaque onglet montre ses chiffres et son association. */
    public function test_funding_tabs_no_longer_repeat_each_other(): void
    {
        $this->actingAs($this->user('coordination_admin', 'mission', $this->mission->id));

        $this->get("/funding?section=donors&project_id={$this->project->id}")->assertOk()
            ->assertSee('Bailleurs associés')->assertDontSee('Programmes associés')->assertDontSee('Programmes actifs')->assertDontSee('<label>Organisation', false);
        $this->get("/funding?section=programs&project_id={$this->project->id}")->assertOk()
            ->assertSee('Programmes associés')->assertDontSee('Bailleurs associés')->assertDontSee('Bailleurs actifs');
    }

    /** C7 et R3 : des noms de rôles et de droits simples et bien écrits. */
    public function test_role_and_right_names_are_simple(): void
    {
        $this->assertSame('Admin FOSA', Role::where('code', 'site_admin')->value('name'));
        $this->assertSame('Agent FOSA', Role::where('code', 'site_user')->value('name'));
        $this->assertSame('Créer un Admin FOSA', \App\Models\Permission::where('code', 'users.create_site_admin')->value('name'));
    }
}
