<?php

namespace Tests\Feature;

use App\Models\CatalogReference;
use App\Models\Country;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** AM-111 — Niveaux de soins hiérarchiques : Niveau → Catégorie → Programme. */
class CareLevelHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $this->mission = Mission::create([
            'organization_id' => $this->organization->id,
            'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id,
            'code' => 'MAROUA', 'name' => 'Coordination Maroua',
        ]);
    }

    private function actor(string $role, string $scopeType, string $scopeId): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    private function global(string $code): CatalogReference
    {
        return CatalogReference::whereNull('organization_id')->where('reference_type', 'care_level')->where('code', $code)->firstOrFail();
    }

    public function test_the_seven_levels_are_all_at_the_same_rank_and_in_order(): void
    {
        Sanctum::actingAs($this->actor('coordination_admin', 'mission', $this->mission->id));
        $tree = collect($this->getJson("/api/v1/organizations/{$this->organization->id}/catalog/references/care-level-tree")->assertOk()->json('tree'));

        $this->assertSame([
            'Soins de santé primaire', 'Soins de santé secondaire', 'Programme PEC VIH', 'Programme PEC Paludisme',
            'Programme PEC Malnutrition', 'Programme PEC Tuberculose', 'Programme Laboratoire',
        ], $tree->pluck('name')->all());
        $this->assertSame([1], $tree->pluck('depth')->unique()->all());
        // Les anciens doublons existent encore dans la base, mais ils sont éteints.
        $this->assertFalse($this->global('SSP-PEC-VIH')->is_active);
    }

    public function test_coordination_adds_and_archives_its_own_service(): void
    {
        $this->actingAs($this->actor('coordination_admin', 'mission', $this->mission->id));
        $this->get(route('projects.medical-references'))->assertOk()
            ->assertSee('Programme Laboratoire')->assertSee('Ajouter un service')->assertDontSee('Programmes de prise en charge');

        $this->post(route('projects.medical-references.care-levels.store'), ['code' => 'STERT', 'name' => 'Soins de santé tertiaire'])->assertSessionHasNoErrors();
        $own = CatalogReference::where('organization_id', $this->organization->id)->where('code', 'STERT')->firstOrFail();
        $this->assertSame(1, $own->depth);

        // Un parent est refusé : tout est au même rang.
        $this->post(route('projects.medical-references.care-levels.store'), ['code' => 'NUT', 'name' => 'Nutrition', 'parent_id' => $own->id])->assertSessionHasErrors('parent_id');
        // Un niveau commun ne peut pas être archivé par une organisation.
        $this->delete(route('projects.medical-references.care-levels.archive', $this->global('PROG-LABO')))->assertNotFound();
        $this->delete(route('projects.medical-references.care-levels.archive', $own))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($own);
    }

    public function test_foreign_parent_and_project_admin_writes_are_refused(): void
    {
        $other = Organization::create(['code' => 'MSF', 'name' => 'MSF']);
        $foreign = CatalogReference::create(['organization_id' => $other->id, 'reference_type' => 'care_level', 'code' => 'X', 'name' => 'Niveau étranger']);
        $coordination = $this->actor('coordination_admin', 'mission', $this->mission->id);
        $this->actingAs($coordination)
            ->post(route('projects.medical-references.care-levels.store'), ['code' => 'Y', 'name' => 'Intrus', 'parent_id' => $foreign->id])
            ->assertSessionHasErrors('parent_id');

        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'P', 'name' => 'Projet']);
        $projectAdmin = $this->actor('project_admin', 'project', $project->id);
        $this->actingAs($projectAdmin)
            ->post(route('projects.medical-references.care-levels.store'), ['code' => 'Z', 'name' => 'Refusé'])
            ->assertForbidden();
        $this->assertDatabaseMissing('catalog_references', ['code' => 'Z']);
    }
}
