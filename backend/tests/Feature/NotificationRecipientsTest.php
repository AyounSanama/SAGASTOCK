<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\CatalogReference;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Notifications, lot 1 (23/12/2026) : chaque message va à la bonne personne,
 * jamais à celle d'un autre périmètre.
 */
class NotificationRecipientsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
    }

    /** Une coordination, un projet, une FOSA validée et son site. */
    private function place(string $code): array
    {
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => $code, 'name' => "Coordination $code", 'is_active' => true]);
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => "P-$code", 'name' => "Projet $code", 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1]);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => "CSI-$code", 'name' => "CSI $code", 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$project->id]);

        return [$mission, $project, app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility)];
    }

    /** Un compte avec un rôle sur un endroit. */
    private function user(string $role, string $scopeType, string $scopeId, array $attributes = []): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false, ...$attributes]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    /** Les titres des messages d'une personne, avec « (lu) » s'ils sont lus. */
    private function bell(User $user): array
    {
        return $user->notifications()->reorder()->orderBy('created_at')->get()
            ->map(fn ($item) => $item->data['title'].($item->read_at ? ' (lu)' : ''))->all();
    }

    /** L'auteur crée, démarre et compte un inventaire, puis une personne le soumet. */
    private function submitInventory(User $author, User $sender, Site $site, string $reference): string
    {
        $product = Product::firstOrCreate(['organization_id' => $this->organization->id, 'code' => 'PARA'], ['name' => 'Paracétamol', 'product_type' => 'medicine']);
        $batch = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'batch_number' => "L-$reference", 'expires_on' => now()->addYear(), 'unit_cost' => 100, 'status' => 'available']);
        StockBalance::create(['organization_id' => $this->organization->id, 'site_id' => $site->id, 'product_id' => $product->id, 'batch_id' => $batch->id, 'theoretical_quantity' => 10, 'reserved_quantity' => 0]);
        $url = "/api/v1/organizations/{$this->organization->id}/inventories";
        Sanctum::actingAs($author);
        $id = $this->postJson($url, ['site_id' => $site->id, 'reference' => $reference, 'inventory_type' => 'monthly', 'period_date' => today()->toDateString()])->assertCreated()->json('inventory.id');
        $lines = $this->postJson("$url/$id/start")->assertOk()->json('inventory.lines');
        $this->putJson("$url/$id/count", ['lines' => array_map(fn ($line) => ['id' => $line['id'], 'physical_quantity' => $line['theoretical_quantity']], $lines)])->assertOk();
        Sanctum::actingAs($sender);
        $this->postJson("$url/$id/submit")->assertOk();

        return $id;
    }

    public function test_an_inventory_goes_to_the_project_admins_then_back_to_its_authors(): void
    {
        [$mission, $project, $site] = $this->place('A');
        [, $otherProject, $otherSite] = $this->place('B');
        $author = $this->user('site_admin', 'site', $site->id);
        $sender = $this->user('site_admin', 'site', $site->id);
        $admins = [$this->user('project_admin', 'project', $project->id), $this->user('project_admin', 'project', $project->id)];
        $nobody = [
            $this->user('project_admin', 'project', $otherProject->id),
            $this->user('project_admin', 'project', $project->id, ['is_active' => false]),
            $this->user('coordination_admin', 'mission', $mission->id),
            $this->user('site_user', 'site', $site->id),
            $this->user('site_admin', 'site', $otherSite->id),
        ];

        $id = $this->submitInventory($author, $sender, $site, 'INV-1');
        foreach ($admins as $admin) {
            $this->assertSame(['Inventaire à valider'], $this->bell($admin));
        }
        $this->assertSame([], $this->bell($author));
        $this->assertSame([], $this->bell($sender));

        // Le message nomme la FOSA, mais aucun médicament.
        $data = $admins[0]->notifications()->first()->data;
        $this->assertStringContainsString('CSI A', $data['message']);
        $this->assertStringNotContainsString('Paracétamol', $data['message']);

        Sanctum::actingAs($admins[0]);
        $this->postJson("/api/v1/organizations/{$this->organization->id}/inventories/$id/validate", ['decision' => 'approve'])->assertOk();
        $this->assertSame(['Inventaire validé'], $this->bell($author));
        $this->assertSame(['Inventaire validé'], $this->bell($sender));
        // Déjà traité : ce n'est plus « à lire » chez l'autre Admin Projet.
        $this->assertSame(['Inventaire à valider (lu)'], $this->bell($admins[1]));
        foreach ($nobody as $person) {
            $this->assertSame([], $this->bell($person));
        }
    }

    /** Aucun Admin Projet ne peut valider : c'est la Coordination qui est prévenue (24/12/2026). */
    public function test_an_inventory_goes_to_the_coordination_when_no_project_admin_can_validate(): void
    {
        [$mission, $project, $site] = $this->place('A');
        [$otherMission] = $this->place('B');
        $author = $this->user('site_admin', 'site', $site->id);
        $admin = $this->user('project_admin', 'project', $project->id);
        $coordination = $this->user('coordination_admin', 'mission', $mission->id);
        $silent = [$admin, $this->user('coordination_admin', 'mission', $mission->id, ['read_only' => true]), $this->user('coordination_admin', 'mission', $otherMission->id)];
        \App\Models\DelegatedRight::create(['scope_type' => 'project', 'scope_id' => $project->id, 'right_key' => 'inventories', 'enabled' => false, 'changed_by' => $coordination->id, 'changed_at' => now()]);

        $this->submitInventory($author, $author, $site, 'INV-3');
        $this->assertSame(['Inventaire à valider'], $this->bell($coordination));
        foreach ($silent as $person) {
            $this->assertSame([], $this->bell($person));
        }
    }

    public function test_a_refused_inventory_tells_its_author_from_the_web_too(): void
    {
        [, $project, $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $admin = $this->user('project_admin', 'project', $project->id);
        $id = $this->submitInventory($author, $author, $site, 'INV-2');

        $this->actingAs($admin, 'web')->post("/organizations/{$this->organization->id}/inventories/$id/validate", ['decision' => 'reject', 'rejection_reason' => 'Recompter le lot'])->assertRedirect();
        $this->assertSame(['Inventaire refusé'], $this->bell($author));
        // Le lien du message s'ouvre vraiment pour chacun.
        $this->actingAs($author, 'web')->get('/inventories')->assertOk();
        $this->actingAs($admin, 'web')->get('/inventories')->assertOk();
    }

    public function test_a_facility_goes_to_its_coordination_then_back_to_the_project_admin(): void
    {
        [$mission, $project] = $this->place('A');
        [$otherMission] = $this->place('B');
        $coordination = $this->user('coordination_admin', 'mission', $mission->id);
        $readOnly = $this->user('coordination_admin', 'mission', $mission->id, ['read_only' => true]);
        $foreign = $this->user('coordination_admin', 'mission', $otherMission->id);
        $admin = $this->user('project_admin', 'project', $project->id);
        $colleague = $this->user('project_admin', 'project', $project->id);
        $level = CatalogReference::whereNull('organization_id')->where('code', 'SSP')->value('id');
        $adults = CatalogReference::whereNull('organization_id')->where('code', 'POP-ADULT')->value('id');
        $malaria = CatalogReference::create(['organization_id' => $this->organization->id, 'reference_type' => 'pathology', 'code' => 'PALU', 'name' => 'Paludisme simple']);
        Sanctum::actingAs($coordination);
        $this->putJson("/api/v1/projects/{$project->id}/medical-configuration", ['care_level_ids' => [$level], 'target_population_ids' => [$adults], 'pathologies' => [['pathology_id' => $malaria->id, 'target_population_ids' => [$adults]]]])->assertOk();
        $fields = ['code' => 'CSI-N', 'name' => 'CSI Nouveau', 'care_level_id' => $level, 'facility_category_id' => CatalogReference::whereNull('organization_id')->where('code', 'CAT-CSI')->value('id'), 'target_population_ids' => [$adults], 'pathology_ids' => [$malaria->id]];

        Sanctum::actingAs($admin);
        $url = "/api/v1/organizations/{$this->organization->id}/facilities";
        $id = $this->postJson($url, $fields)->assertCreated()->json('facility.id');
        $this->assertSame(['FOSA à valider'], $this->bell($coordination));

        Sanctum::actingAs($coordination);
        $this->postJson("/api/v1/coordination/facilities/$id/refuse", ['reason' => 'Adresse à préciser'])->assertOk();
        $this->assertSame(['FOSA refusée'], $this->bell($admin));
        $this->assertStringContainsString('Adresse à préciser', $admin->notifications()->first()->data['message']);

        // Corrigée : la Coordination est prévenue une nouvelle fois.
        $this->travel(1)->minutes();
        Sanctum::actingAs($admin);
        $this->putJson("$url/$id", $fields)->assertOk();
        $this->assertSame(['FOSA à valider (lu)', 'FOSA à valider'], $this->bell($coordination));
        // Une simple correction pendant l'attente ne renvoie pas de message.
        $this->putJson("$url/$id", $fields)->assertOk();
        $this->assertCount(2, $this->bell($coordination));

        Sanctum::actingAs($coordination);
        $this->postJson("/api/v1/coordination/facilities/$id/validate")->assertOk();
        $this->assertSame(['FOSA refusée', 'FOSA validée'], $this->bell($admin));
        foreach ([$readOnly, $foreign, $colleague] as $person) {
            $this->assertSame([], $this->bell($person));
        }

        // Le lien « À valider » garde son onglet, celui de l'Admin Projet s'ouvre.
        $this->actingAs($coordination, 'web')->get('/missions?tab=pending')
            ->assertRedirect("/organizations/{$this->organization->id}/missions/{$mission->id}?tab=pending");
        $this->actingAs($admin, 'web')->get('/health-facilities')->assertOk();
    }
}
