<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Kit;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\StandardList;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Modifier un kit ou une liste ne doit jamais faire perdre un produit ni une quantité. */
class KitsAndListsKeepProductsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Project $project;

    private Site $site;

    private User $manager;

    /** @var array<int, Product> */
    private array $products;

    private string $url;

    /** Prépare 25 produits (plus qu'une page de 20) et une personne qui gère le catalogue. */
    protected function setUp(): void
    {
        parent::setUp();
        // Les kits sont masqués en vrai : on les rallume ici pour garder leur code testé.
        config(['pharmacare_v1.features.kits' => true]);
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ORG', 'name' => 'Organisation']);
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'MIS', 'name' => 'Mission', 'is_active' => true]);
        $this->project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'PRJ', 'name' => 'Projet']);
        $this->products = array_map(fn (int $i) => Product::create(['organization_id' => $this->organization->id, 'code' => sprintf('P%02d', $i), 'name' => sprintf('Produit %02d', $i), 'product_type' => 'medicine']), range(1, 25));
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'F', 'name' => 'FOSA', 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$this->project->id]);
        $this->site = app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
        // En version 1, les kits sont fermés à la Coordination et au Projet, et aucun rôle n'a « catalog.manage » :
        // on donne donc ce droit à la main, juste pour l'essai.
        $this->manager = $this->user('site_admin', 'site', $this->site->id, true);
        $this->url = "/organizations/{$this->organization->id}/catalog";
    }

    /** Un compte dans son périmètre, avec ou sans le droit de gérer le catalogue. */
    private function user(string $role, string $scope, string $id, bool $manages = false): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scope, 'scope_id' => $id]);
        if ($manages) {
            $user->directPermissions()->attach(Permission::where('code', 'catalog.manage')->firstOrFail());
        }

        return $user;
    }

    /** Un kit avec le premier et le dernier produit. */
    private function kit(): Kit
    {
        $kit = Kit::create(['organization_id' => $this->organization->id, 'code' => 'KIT', 'name' => 'Kit', 'is_active' => true]);
        $kit->products()->sync([$this->products[0]->id => ['quantity' => 5], $this->products[24]->id => ['quantity' => 12]]);

        return $kit;
    }

    /** Les quantités enregistrées, produit archivé compris. */
    private function quantities(Kit $kit): array
    {
        return $kit->products()->withTrashed()->get()->mapWithKeys(fn ($p) => [$p->code => (float) $p->pivot->quantity])->sortKeys()->all();
    }

    /** Tous les produits sont proposés, même le 25e. */
    public function test_every_product_is_offered(): void
    {
        $this->actingAs($this->manager)->get("{$this->url}?section=kits")->assertOk()
            ->assertSee('name="quantities['.$this->products[24]->id.']"', false);
    }

    /** Chaque produit garde sa propre quantité, dans n'importe quel ordre. */
    public function test_each_product_keeps_its_own_quantity(): void
    {
        $kit = $this->kit();
        [$a, $b, $z] = [$this->products[0]->id, $this->products[1]->id, $this->products[24]->id];
        $this->actingAs($this->manager)->put("{$this->url}/kits/{$kit->id}", ['code' => 'KIT', 'name' => 'Kit 2', 'is_active' => 1, 'product_ids' => [$z, $a, $b], 'quantities' => [$a => 5, $b => 3, $z => 12]])->assertSessionHasNoErrors();
        $this->assertSame(['P01' => 5.0, 'P02' => 3.0, 'P25' => 12.0], $this->quantities($kit));
    }

    /** Une quantité oubliée est refusée : elle ne devient pas 1 en silence. */
    public function test_a_missing_quantity_is_refused(): void
    {
        $kit = $this->kit();
        [$a, $z] = [$this->products[0]->id, $this->products[24]->id];
        $this->actingAs($this->manager)->put("{$this->url}/kits/{$kit->id}", ['code' => 'KIT', 'name' => 'Kit', 'product_ids' => [$a, $z], 'quantities' => [$a => 9]])->assertSessionHasErrors("quantities.$z");
        $this->assertSame(['P01' => 5.0, 'P25' => 12.0], $this->quantities($kit));
    }

    /** Un produit archivé reste dans le kit. */
    public function test_an_archived_product_stays_in_the_kit(): void
    {
        $kit = $this->kit();
        $this->products[24]->delete();
        $a = $this->products[0]->id;
        $this->actingAs($this->manager)->put("{$this->url}/kits/{$kit->id}", ['code' => 'KIT', 'name' => 'Kit', 'product_ids' => [$a], 'quantities' => [$a => 7]])->assertSessionHasNoErrors();
        $this->assertSame(['P01' => 7.0, 'P25' => 12.0], $this->quantities($kit));
    }

    /** Une nouvelle version garde les réglages et le contexte de la précédente. */
    public function test_a_new_version_keeps_the_settings(): void
    {
        $list = StandardList::create(['organization_id' => $this->organization->id, 'scope_type' => 'project', 'scope_id' => $this->project->id, 'code' => 'LST', 'name' => 'Liste', 'is_active' => true]);
        $first = $list->versions()->create(['version_number' => 1, 'status' => 'published', 'configuration' => ['x' => 1]]);
        $first->products()->sync([$this->products[24]->id => ['minimum_quantity' => 4, 'maximum_quantity' => 40, 'notes' => 'Froid']]);
        $this->actingAs($this->user('coordination_admin', 'mission', $this->project->mission_id, true))->post("{$this->url}/lists/{$list->id}/versions", ['product_ids' => [$this->products[24]->id, $this->products[0]->id]])->assertSessionHasNoErrors();
        $second = $list->versions()->where('version_number', 2)->firstOrFail();
        $kept = $second->products->firstWhere('code', 'P25')->pivot;
        $this->assertSame([2, ['x' => 1], 4.0, 40.0, 'Froid'], [$second->products->count(), $second->configuration, (float) $kept->minimum_quantity, (float) $kept->maximum_quantity, $kept->notes]);
    }

    /** Kits masqués : plus aucun bouton, plus aucune adresse, et les kits enregistrés restent. */
    public function test_hidden_kits_are_nowhere_and_nothing_is_lost(): void
    {
        $kit = $this->kit();
        config(['pharmacare_v1.features.kits' => false]);
        $this->actingAs($this->manager);

        $this->get("{$this->url}?section=kits")->assertForbidden();
        $this->get('/kits')->assertForbidden();
        $this->post("{$this->url}/kits", ['code' => 'NEUF', 'name' => 'Neuf'])->assertForbidden();
        $this->delete("{$this->url}/kits/{$kit->id}")->assertForbidden();
        $this->postJson("/api/v1{$this->apiPath()}/kits", ['code' => 'NEUF', 'name' => 'Neuf'])->assertForbidden();
        foreach (['lists', 'batches', 'products'] as $section) {
            $this->get("{$this->url}?section={$section}")->assertOk()
                ->assertDontSee('section=kits', false)->assertDontSee('kit-sheet', false)->assertDontSee('Créer un kit');
        }
        $this->get('/standard-lists')->assertDontSee(route('modules.kits'), false);

        $this->assertDatabaseHas('kits', ['id' => $kit->id, 'deleted_at' => null]);
        $this->assertDatabaseMissing('kits', ['code' => 'NEUF']);
    }

    /** L'adresse du catalogue, sans le nom du site. */
    private function apiPath(): string
    {
        return parse_url($this->url, PHP_URL_PATH);
    }

    /** Sans le droit, on lit les kits mais aucun bouton n'est montré, et le serveur refuse. */
    public function test_a_reader_sees_no_button(): void
    {
        $kit = $this->kit();
        $this->actingAs($this->user('site_admin', 'site', $this->site->id));
        $this->get("{$this->url}?section=kits")->assertOk()->assertSee('Produit 25')->assertDontSee('kit-sheet', false)->assertDontSee("/kits/{$kit->id}", false);
        $this->delete("{$this->url}/kits/{$kit->id}")->assertForbidden();
    }
}
