<?php

namespace Tests\Feature\Web;

use App\Models\CatalogReference;
use App\Models\Country;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductStandardMapping;
use App\Models\Project;
use App\Models\Role;
use App\Models\StandardList;
use App\Models\User;
use App\Services\StandardListGenerationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Les pages de la Liste Standard : l'état de chaque projet, et la comparaison avant de valider. */
class StandardListPagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'M', 'name' => 'Coordination']);
    }

    /** Une personne avec ce rôle. */
    private function user(string $role, string $type, string $id): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $type, 'scope_id' => $id]);

        return $user;
    }

    /** Un projet, configuré ou non. */
    private function project(string $name, bool $configured = true): Project
    {
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => strtoupper($name), 'name' => "Projet $name"]);
        if ($configured) {
            $this->level($project, 'SSP');
        }

        return $project;
    }

    /** Ajoute un niveau de soins à la configuration du projet, avec une population. */
    private function level(Project $project, string $code): void
    {
        $level = CatalogReference::whereNull('organization_id')->where('code', $code)->value('id');
        $adults = CatalogReference::firstOrCreate(['organization_id' => $this->organization->id, 'reference_type' => 'target_population', 'code' => 'ADULT'], ['name' => 'Adultes'])->id;
        DB::table('project_care_levels')->insert(['project_id' => $project->id, 'care_level_id' => $level]);
        DB::table('project_care_level_populations')->insert(['project_id' => $project->id, 'care_level_id' => $level, 'target_population_id' => $adults]);
    }

    private function product(string $name): Product
    {
        $product = Product::firstOrCreate(['organization_id' => $this->organization->id, 'code' => "C-$name"], ['name' => $name, 'product_type' => 'medicine']);
        ProductStandardMapping::firstOrCreate(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'care_level_id' => CatalogReference::whereNull('organization_id')->where('code', 'SSP')->value('id')]);

        return $product;
    }

    /** Une version de la liste, avec la photo de la configuration du moment. */
    private function version(Project $project, int $number, string $status, array $names): StandardList
    {
        $list = StandardList::firstOrCreate(['organization_id' => $this->organization->id, 'scope_type' => 'project', 'scope_id' => $project->id], ['code' => "L-$project->code", 'name' => 'Liste', 'is_active' => true]);
        $list->versions()->create(['version_number' => $number, 'status' => $status, 'published_at' => $status === 'draft' ? null : now(), 'configuration' => app(StandardListGenerationService::class)->snapshot($project)])
            ->products()->sync(array_map(fn ($name) => $this->product($name)->id, $names));

        return $list;
    }

    public function test_each_project_says_its_state_and_the_action_to_do(): void
    {
        $current = $this->project('Ajour');
        $this->version($current, 1, 'published', ['Zinc']);
        $draft = $this->project('Brouillon');
        $this->version($draft, 1, 'published', ['Zinc']);
        $this->version($draft, 2, 'draft', ['Zinc', 'Fer']);
        $outdated = $this->project('Change');
        $this->version($outdated, 1, 'published', ['Zinc']);
        $this->level($outdated, 'PEC-VIH');
        $none = $this->project('Rien');
        $new = $this->project('Neuf', false);
        // Un vieux brouillon, plus ancien que la version en vigueur, n'attend plus.
        $old = $this->project('Vieux');
        $this->version($old, 1, 'draft', ['Fer']);
        $this->version($old, 2, 'published', ['Zinc']);

        $page = $this->actingAs($this->user('coordination_admin', 'mission', $this->mission->id))->get('/standard-lists')->assertOk()
            ->assertSee('Brouillon à valider')->assertSee('À mettre à jour')->assertSee('Projet pas encore configuré')
            // Ce qui demande une action passe en premier, et la raison est écrite une fois par carte.
            ->assertSeeInOrder(['4 projets sur 6 ont une liste en vigueur.', 'La Coordination doit valider', 'Projet Brouillon', 'Projet Change', 'Leurs FOSA n’ont encore aucun produit', 'Projet Neuf', 'Projet Rien', 'Leurs FOSA utilisent cette liste', 'Projet Ajour'])
            ->assertSee(e(route('projects.standard-list.show', [$draft, 'comparer' => 1])).'#brouillon', false)
            ->assertSee(e(route('projects.standard-list.show', [$outdated, 'preparer' => 1])), false)
            ->assertSee(e(route('projects.standard-list.show', [$none, 'preparer' => 1])), false)
            ->assertSee(route('projects.medical-configuration', $new), false);
        // Un bouton de tri sans ce nom deviendrait marron et illisible.
        $this->assertSame(4, substr_count($page->getContent(), 'class="app-button--filter"'));
        $rows = $page->viewData('rows');
        $this->assertSame(['Projet Brouillon' => 'draft', 'Projet Change' => 'outdated', 'Projet Neuf' => 'unconfigured', 'Projet Rien' => 'none', 'Projet Ajour' => 'current', 'Projet Vieux' => 'current'],
            $rows->mapWithKeys(fn ($row) => [$row['project']->name => $row['state']])->all());
    }

    public function test_a_project_admin_reads_the_states_without_any_action(): void
    {
        [$one, $two] = [$this->project('Un'), $this->project('Deux')];
        $this->version($one, 1, 'draft', ['Zinc']);
        $user = $this->user('project_admin', 'project', $one->id);
        $user->roles()->attach(Role::where('code', 'project_admin')->firstOrFail(), ['scope_type' => 'project', 'scope_id' => $two->id]);

        $this->actingAs($user)->get('/standard-lists')->assertOk()->assertSee('Brouillon à valider')->assertSee('Ouvrir')
            ->assertDontSee('comparer=1')->assertDontSee('preparer=1');
        $this->get(route('projects.standard-list.show', [$one, 'preparer' => 1, 'comparer' => 1]))->assertOk()
            ->assertSee('Voir les changements')->assertDontSee('Valider la liste')->assertDontSee('Préparer une version');
    }

    public function test_the_draft_is_compared_with_the_list_in_force_then_approved(): void
    {
        $project = $this->project('Un');
        $this->version($project, 1, 'published', ['Zinc', 'Quinine']);
        $list = $this->version($project, 2, 'draft', ['Zinc', 'Fer', 'Sirop']);
        $url = route('projects.standard-list.show', $project);

        $this->actingAs($this->user('coordination_admin', 'mission', $this->mission->id))->get("$url?comparer=1")->assertOk()
            ->assertSeeInOrder(['Version 2 en brouillon', 'Produits ajoutés : 2.', 'Produits retirés : 1.', 'Les FOSA gardent la version 1', 'Fer', 'Sirop', 'Quinine', 'Produits gardés : 1.', 'Valider la liste', 'Produits en vigueur'])
            ->assertDontSee('Proposer les produits');
        $this->post(route('projects.standard-list.publish', [$project, $list]))->assertRedirect();
        $this->get($url)->assertOk()->assertDontSee('en brouillon')->assertSee('Remplacée')->assertSee('Version 2, publiée le');
    }

    public function test_the_whole_way_from_no_list_to_a_draft(): void
    {
        $project = $this->project('Un');
        $product = $this->product('Zinc');
        $url = route('projects.standard-list.show', $project);
        $this->actingAs($this->user('coordination_admin', 'mission', $this->mission->id));

        // Aucune version : le volet est déjà ouvert.
        $this->get($url)->assertOk()->assertSee('Proposer les produits')->assertSee('Sans liste');
        $this->post(route('projects.standard-list.generate', $project))->assertOk()->assertSee('Produits recommandés')->assertSee('Zinc');
        // Rien de coché : on revient sur la page, avec le message, et pas sur une erreur.
        $this->from(route('projects.standard-list.generate', $project))->post(route('projects.standard-list.save', $project), ['code' => 'L', 'name' => 'Liste'])
            ->assertRedirect("$url?preparer=1")->assertSessionHasErrors('product_ids');
        $this->post(route('projects.standard-list.save', $project), ['code' => 'L', 'name' => 'Liste', 'product_ids' => [$product->id]])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Version 1 en brouillon')->assertSee('Les FOSA n’ont encore aucune liste.')->assertSee('Préparer une version')->assertDontSee('Proposer les produits');
        $this->get("$url?preparer=1")->assertOk()->assertSee('Proposer les produits');
    }

    /** Une FOSA de deux projets choisit d'abord son projet : ni tri, ni action de la Coordination. */
    public function test_a_facility_of_two_projects_only_opens_its_lists(): void
    {
        [$one, $two] = [$this->project('Un'), $this->project('Deux')];
        $this->version($one, 1, 'published', ['Zinc']);
        $facility = \App\Models\HealthFacility::create(['organization_id' => $this->organization->id, 'code' => 'F', 'name' => 'FOSA', 'facility_type' => 'health_center', 'validation_status' => 'validated']);
        $facility->projects()->attach([$one->id, $two->id]);
        $site = \App\Models\Site::create(['organization_id' => $this->organization->id, 'health_facility_id' => $facility->id, 'code' => 'S', 'name' => 'Pharmacie', 'site_type' => 'stock_and_dispensing']);

        $this->actingAs($this->user('site_admin', 'site', $site->id))->get('/standard-lists')->assertOk()
            ->assertSeeInOrder(['Sans liste', 'Projet Deux', 'Publiée', 'Projet Un', 'Ouvrir'])
            ->assertDontSee('data-list-group=', false)->assertDontSee('Préparer');
    }

    /** Le téléphone reçoit les mêmes états que le site, et seulement pour ses projets. */
    public function test_the_phone_receives_the_same_states_as_the_site(): void
    {
        $draft = $this->project('Brouillon');
        $list = $this->version($draft, 1, 'published', ['Zinc']);
        $this->version($draft, 2, 'draft', ['Zinc', 'Fer']);
        $new = $this->project('Neuf', false);
        $other = Mission::create(['organization_id' => $this->organization->id, 'country_id' => $this->mission->country_id, 'code' => 'M2', 'name' => 'Autre']);
        Project::create(['organization_id' => $this->organization->id, 'mission_id' => $other->id, 'code' => 'AUTRE', 'name' => 'Projet ailleurs']);

        \Laravel\Sanctum\Sanctum::actingAs($this->user('coordination_admin', 'mission', $this->mission->id));
        $this->getJson('/api/v1/standard-lists')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $draft->id)->assertJsonPath('data.0.state', 'draft')->assertJsonPath('data.0.group', 'todo')
            ->assertJsonPath('data.0.version_number', 1)->assertJsonPath('data.0.products_count', 1)->assertJsonPath('data.0.list.id', $list->id)
            ->assertJsonPath('data.0.can_manage', true)
            ->assertJsonPath('data.1.id', $new->id)->assertJsonPath('data.1.state', 'unconfigured')->assertJsonPath('data.1.list', null);

        // L'Admin Projet lit son projet, sans action.
        \Laravel\Sanctum\Sanctum::actingAs($this->user('project_admin', 'project', $new->id));
        $this->getJson('/api/v1/standard-lists')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_manage', false);

        // Une FOSA ne doit pas savoir qu'un brouillon existe.
        $facility = \App\Models\HealthFacility::create(['organization_id' => $this->organization->id, 'code' => 'F', 'name' => 'FOSA', 'facility_type' => 'health_center', 'validation_status' => 'validated']);
        $facility->projects()->attach($draft->id);
        $site = \App\Models\Site::create(['organization_id' => $this->organization->id, 'health_facility_id' => $facility->id, 'code' => 'S', 'name' => 'Pharmacie', 'site_type' => 'stock_and_dispensing']);
        \Laravel\Sanctum\Sanctum::actingAs($this->user('site_admin', 'site', $site->id));
        $this->getJson('/api/v1/standard-lists')->assertForbidden();
    }
}
