<?php

namespace Tests\Feature;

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
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** AM-113 — Liste standard générée à partir de la configuration médicale du projet. */
class ProjectStandardListFromConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Project $project;

    private User $coordination;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $mission = Mission::create([
            'organization_id' => $this->organization->id,
            'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id,
            'code' => 'MAROUA', 'name' => 'Coordination Maroua',
        ]);
        $this->project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'VIH', 'name' => 'Projet VIH']);
        $this->coordination = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $this->coordination->roles()->attach(Role::where('code', 'coordination_admin')->firstOrFail(), ['scope_type' => 'mission', 'scope_id' => $mission->id]);
        Sanctum::actingAs($this->coordination);
    }

    private function ref(string $type, string $code, string $name): CatalogReference
    {
        return CatalogReference::create(['organization_id' => $this->organization->id, 'reference_type' => $type, 'code' => $code, 'name' => $name]);
    }

    private function node(string $code): string
    {
        return CatalogReference::whereNull('organization_id')->where('code', $code)->value('id');
    }

    private function product(string $code, string $careLevelId, ?string $pathologyId = null): Product
    {
        $product = Product::create(['organization_id' => $this->organization->id, 'code' => $code, 'name' => $code, 'product_type' => 'medicine']);
        ProductStandardMapping::create(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'care_level_id' => $careLevelId, 'pathology_id' => $pathologyId]);

        return $product;
    }

    public function test_generation_follows_level_then_population_then_pathology(): void
    {
        $adults = $this->ref('target_population', 'ADULT', 'Adultes');
        $children = $this->ref('target_population', 'U5', 'Enfants < 5 ans');
        $hiv = $this->ref('pathology', 'HIV', 'Infection à VIH');
        $link = function (string $code, string $level, ?CatalogReference $population = null, ?CatalogReference $pathology = null): void {
            $product = Product::create(['organization_id' => $this->organization->id, 'code' => $code, 'name' => $code, 'product_type' => 'medicine']);
            ProductStandardMapping::create(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'care_level_id' => $this->node($level),
                'target_population_id' => $population?->id, 'pathology_id' => $pathology?->id]);
        };
        $link('ARV_ADULTE', 'PEC-VIH', $adults, $hiv);
        $link('ARV_TOUS', 'PEC-VIH', null, $hiv);
        $link('ARV_ENFANT', 'PEC-VIH', $children, $hiv);     // les enfants ne sont cochés que pour le Primaire
        $link('SIROP', 'SSP', $children);
        $link('COMPRIME', 'SSP', $adults);                   // les adultes ne sont pas cochés pour le Primaire
        $link('VIH_PRIMAIRE', 'SSP', null, $hiv);            // le VIH n'est pas coché pour le Primaire
        $link('REACTIF', 'PROG-LABO');                       // niveau non coché

        $this->putJson("/api/v1/projects/{$this->project->id}/medical-configuration", ['levels' => [
            ['care_level_id' => $this->node('PEC-VIH'), 'target_population_ids' => [$adults->id], 'pathologies' => [['pathology_id' => $hiv->id, 'target_population_ids' => [$adults->id]]]],
            ['care_level_id' => $this->node('SSP'), 'target_population_ids' => [$children->id]],
        ]])->assertOk();

        // Rien à saisir : ni niveau, ni population, ni catégorie de FOSA.
        $codes = collect($this->postJson("/api/v1/projects/{$this->project->id}/standard-list/generate")->assertOk()->json('products'))->pluck('code')->all();
        $this->assertSame(['ARV_ADULTE', 'ARV_TOUS', 'SIROP'], $codes);

        // Le site propose la même chose.
        $this->actingAs($this->coordination)->post(route('projects.standard-list.generate', $this->project))->assertOk()
            ->assertSee('ARV_ADULTE')->assertSee('SIROP')->assertDontSee('COMPRIME')->assertDontSee('Catégorie de formation sanitaire');
    }

    public function test_an_unconfigured_project_gets_a_clear_message_and_foreign_choices_are_refused(): void
    {
        $url = "/api/v1/projects/{$this->project->id}/standard-list/generate";
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('care_level_id');

        $other = Organization::create(['code' => 'MSF', 'name' => 'MSF']);
        $foreign = CatalogReference::create(['organization_id' => $other->id, 'reference_type' => 'target_population', 'code' => 'X', 'name' => 'Étrangère']);
        $context = ['care_level_id' => $this->node('SSP'), 'target_population_ids' => [$foreign->id]];
        $this->postJson($url, $context)->assertUnprocessable();
        $this->actingAs($this->coordination)->post(route('projects.standard-list.generate', $this->project), $context)->assertStatus(422);
    }

    public function test_changing_only_a_care_level_also_asks_for_a_new_list(): void
    {
        $adults = $this->ref('target_population', 'ADULT', 'Adultes');
        $product = $this->product('ARV', $this->node('PEC-VIH'));
        $configure = fn (array $codes) => $this->putJson("/api/v1/projects/{$this->project->id}/medical-configuration", [
            'levels' => array_map(fn (string $code) => ['care_level_id' => $this->node($code), 'target_population_ids' => [$adults->id]], $codes),
        ])->assertOk();
        $url = "/api/v1/projects/{$this->project->id}/standard-list";

        $configure(['PEC-VIH', 'SSP']);
        $list = $this->postJson($url, ['code' => 'VIH_STD', 'name' => 'Liste VIH', 'product_ids' => [$product->id]])->assertCreated()->json('list.id');
        $this->postJson("$url/$list/publish")->assertOk();
        // Le même choix, dans un autre ordre, n'est pas un changement.
        $configure(['SSP', 'PEC-VIH']);
        $this->getJson($url)->assertJsonPath('needs_regeneration', false);
        $configure(['SSP', 'PEC-VIH', 'PROG-LABO']);
        $this->getJson($url)->assertJsonPath('needs_regeneration', true);
    }

    public function test_published_list_is_flagged_when_the_medical_configuration_changes(): void
    {
        $adults = $this->ref('target_population', 'ADULT', 'Adultes');
        $pregnant = $this->ref('target_population', 'PREG', 'Femmes enceintes');
        $hiv = $this->ref('pathology', 'HIV', 'Infection à VIH');
        $csi = $this->ref('facility_category', 'CSI', 'Centre de santé intégré');
        $arv = $this->product('ARV', $this->node('PEC-VIH'), $hiv->id);
        $config = fn (array $populations) => [
            'care_level_ids' => [$this->node('PEC-VIH')],
            'target_population_ids' => $populations,
            'pathologies' => [['pathology_id' => $hiv->id, 'target_population_ids' => [$adults->id]]],
        ];
        $url = "/api/v1/projects/{$this->project->id}/standard-list";

        $this->putJson("/api/v1/projects/{$this->project->id}/medical-configuration", $config([$adults->id]))->assertOk();
        $this->postJson($url, ['facility_category_id' => $csi->id, 'code' => 'VIH_STD', 'name' => 'Liste VIH', 'product_ids' => [$arv->id]])->assertCreated();
        $list = StandardList::where('scope_id', $this->project->id)->firstOrFail();
        $this->postJson("$url/{$list->id}/publish")->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('needs_regeneration', false);

        $this->putJson("/api/v1/projects/{$this->project->id}/medical-configuration", $config([$adults->id, $pregnant->id]))->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('needs_regeneration', true);
    }
}
