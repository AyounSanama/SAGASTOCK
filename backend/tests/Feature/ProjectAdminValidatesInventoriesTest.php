<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Country;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Décision du porteur (22/12/2026) : l'Admin Projet valide ou refuse les
 * inventaires soumis par les FOSA de son projet (document 04 : « Validation
 * projet »). Avant, personne ne le pouvait et le stock restait gelé.
 * Il ne crée pas d'inventaire et ne touche pas à ceux d'un autre projet.
 */
class ProjectAdminValidatesInventoriesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id,
            'code' => 'MAROUA', 'name' => 'Coordination Maroua', 'is_active' => true]);
    }

    /** Crée un projet avec une FOSA validée et son site principal. */
    private function projectWithSite(string $code): array
    {
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => "P-{$code}", 'name' => "Projet {$code}",
            'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1]);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => "CSI-{$code}", 'name' => "CSI {$code}",
            'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$project->id]);

        return [$project, app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility)];
    }

    /** Crée un compte actif avec un rôle sur un endroit. */
    private function user(string $role, string $scopeType, string $scopeId): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    /** Une FOSA avec du stock, et un inventaire soumis par son Admin Site (8 comptés sur 10). */
    private function submittedInventory(Site $site, string $reference): array
    {
        $product = Product::firstOrCreate(['organization_id' => $this->organization->id, 'code' => 'PARA'], ['name' => 'Paracétamol', 'product_type' => 'medicine']);
        $batch = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'batch_number' => 'LOT-'.$reference, 'expires_on' => now()->addYear(), 'unit_cost' => 100, 'status' => 'available']);
        StockBalance::create(['organization_id' => $this->organization->id, 'site_id' => $site->id, 'product_id' => $product->id, 'batch_id' => $batch->id, 'theoretical_quantity' => 10, 'reserved_quantity' => 0]);
        Sanctum::actingAs($this->user('site_admin', 'site', $site->id));
        $url = "/api/v1/organizations/{$this->organization->id}/inventories";
        $inventory = $this->postJson($url, ['site_id' => $site->id, 'reference' => $reference, 'inventory_type' => 'monthly', 'period_date' => today()->toDateString()])->assertCreated()->json('inventory');
        $line = $this->postJson("$url/{$inventory['id']}/start")->assertOk()->json('inventory.lines.0');
        $this->putJson("$url/{$inventory['id']}/count", ['lines' => [['id' => $line['id'], 'physical_quantity' => 8, 'justification' => 'Deux unités abîmées']]])->assertOk();
        $this->postJson("$url/{$inventory['id']}/submit")->assertOk()->assertJsonPath('inventory.status', 'submitted');

        return [$inventory['id'], $batch];
    }

    public function test_the_phone_lets_the_project_admin_approve_and_unfreeze_the_stock(): void
    {
        [$project, $site] = $this->projectWithSite('VIH');
        [$inventoryId, $batch] = $this->submittedInventory($site, 'INV-A');
        $admin = $this->user('project_admin', 'project', $project->id);
        Sanctum::actingAs($admin);
        $url = "/api/v1/organizations/{$this->organization->id}/inventories";

        // Il voit l'inventaire à valider, mais ne peut pas en créer.
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $inventoryId)->assertJsonPath('data.0.status', 'submitted');
        $this->postJson($url, ['site_id' => $site->id, 'reference' => 'INV-X', 'inventory_type' => 'monthly', 'period_date' => today()->toDateString()])->assertForbidden();

        // Son accueil le dit en premier dans « À traiter ».
        $todo = app(\App\Services\ProjectDashboardService::class)->dashboard($project)['todo'][0];
        $this->assertSame(['inventories', '1 inventaire à valider'], [$todo['action'], $todo['title']]);

        $this->postJson("$url/$inventoryId/validate", ['decision' => 'approve'])->assertOk()->assertJsonPath('inventory.status', 'validated');
        $this->assertEmpty(collect(app(\App\Services\ProjectDashboardService::class)->dashboard($project)['todo'])->where('action', 'inventories'));
        $this->assertEquals(8, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));
        // Le menu du téléphone propose « Inventaires ».
        $this->assertContains('inventories', array_column(app(\App\Services\ApplicationNavigationService::class)->mobileItems($admin), 'key'));
        $this->assertContains('inventories', array_column(app(\App\Services\ApplicationNavigationService::class)->items($admin), 'key'));
    }

    public function test_the_site_lets_the_project_admin_refuse_with_a_reason(): void
    {
        [$project, $site] = $this->projectWithSite('VIH');
        [$inventoryId, $batch] = $this->submittedInventory($site, 'INV-R');
        $admin = $this->user('project_admin', 'project', $project->id);

        $this->actingAs($admin)->get('/inventories')->assertOk()->assertSee('INV-R')->assertSee('Valider et rapprocher')->assertDontSee('+ Nouvel inventaire')
            // Un seul bouton « Refuser » ; le motif se tape dans la fenêtre du milieu.
            ->assertSee('data-sheet-open="inventory-refuse"', false)->assertSee('id="inventory-refuse"', false)
            ->assertSee('Motif du refus')->assertDontSee('placeholder="Motif du rejet"', false);
        // Sans motif, le serveur refuse.
        $this->actingAs($admin)->from('/inventories')
            ->post("/organizations/{$this->organization->id}/inventories/$inventoryId/validate", ['decision' => 'reject'])
            ->assertSessionHasErrors('rejection_reason');
        $this->actingAs($admin)->from('/inventories')
            ->post("/organizations/{$this->organization->id}/inventories/$inventoryId/validate", ['decision' => 'reject', 'rejection_reason' => 'Recompter le lot, écart trop grand'])
            ->assertRedirect('/inventories');
        $this->assertDatabaseHas('inventories', ['id' => $inventoryId, 'status' => 'rejected']);
        // Refusé : le stock ne bouge pas.
        $this->assertEquals(10, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));
    }

    /** Lot V2 : on ne montre pas les cases de comptage à qui ne peut pas compter. */
    public function test_the_counting_form_is_hidden_without_the_right(): void
    {
        [$project, $site] = $this->projectWithSite('VIH');
        [$inventoryId] = $this->submittedInventory($site, 'INV-V');
        \App\Models\Inventory::whereKey($inventoryId)->update(['status' => 'counting']);

        $this->actingAs($this->user('project_admin', 'project', $project->id))->get('/inventories')
            ->assertOk()->assertSee('INV-V')->assertDontSee('Soumettre le comptage')->assertDontSee('lines[0][physical_quantity]', false);
    }

    /** Porteur (24/12/2026) : la FOSA n'annule pas un écart que l'Admin Projet a validé. */
    public function test_the_facility_cannot_cancel_a_validated_variance(): void
    {
        [$project, $site] = $this->projectWithSite('VIH');
        [$inventoryId, $batch] = $this->submittedInventory($site, 'INV-C');
        $api = "/api/v1/organizations/{$this->organization->id}";
        Sanctum::actingAs($this->user('project_admin', 'project', $project->id));
        $this->postJson("$api/inventories/$inventoryId/validate", ['decision' => 'approve'])->assertOk();
        $movement = \App\Models\StockMovement::where('batch_id', $batch->id)->firstOrFail();

        $siteAdmin = $this->user('site_admin', 'site', $site->id);
        Sanctum::actingAs($siteAdmin);
        $this->postJson("$api/stocks/movements/{$movement->id}/compensate", ['reason' => 'Erreur de saisie'])->assertUnprocessable()->assertJsonValidationErrors('movement');
        $url = route('organizations.stocks.movements.compensate', [$this->organization, $movement]);
        $this->actingAs($siteAdmin)->get(route('organizations.stocks.index', $this->organization))->assertOk()->assertSee('Deux unités abîmées')->assertDontSee($url);
        $this->post($url, ['reason' => 'Erreur de saisie'])->assertSessionHasErrors('movement');
        $this->assertEquals(8, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));
    }

    /** Porteur (24/12/2026) : la Coordination peut aussi valider, même si l'Admin Projet n'a plus le droit. */
    public function test_the_coordination_validates_but_does_not_count(): void
    {
        [, $site] = $this->projectWithSite('VIH');
        [$first, $batch] = $this->submittedInventory($site, 'INV-1');
        $coordination = $this->user('coordination_admin', 'mission', $this->mission->id);
        $web = "/organizations/{$this->organization->id}/inventories";
        $api = "/api/v1$web";
        $new = ['site_id' => $site->id, 'reference' => 'INV-X', 'inventory_type' => 'monthly', 'period_date' => today()->toDateString()];

        // Le téléphone : elle voit et valide. Elle ne crée pas, ne démarre pas, ne compte pas, ne soumet pas.
        Sanctum::actingAs($coordination);
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.id', $first);
        $this->postJson($api, $new)->assertForbidden();
        $this->postJson("$api/$first/start")->assertForbidden();
        $this->putJson("$api/$first/count", [])->assertForbidden();
        $this->postJson("$api/$first/submit")->assertForbidden();
        $this->postJson("$api/$first/validate", ['decision' => 'approve'])->assertOk()->assertJsonPath('inventory.status', 'validated');
        $this->assertEquals(8, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));

        // Le site : elle refuse avec un motif, et ne crée rien.
        [, $otherSite] = $this->projectWithSite('PALU');
        [$second] = $this->submittedInventory($otherSite, 'INV-2');
        $this->actingAs($coordination, 'web')->get('/inventories')->assertOk()->assertSee('INV-2')->assertSee('Valider et rapprocher')->assertDontSee('+ Nouvel inventaire');
        $this->post($web, $new)->assertForbidden();
        $this->post("$web/$second/validate", ['decision' => 'reject', 'rejection_reason' => 'Recompter le lot'])->assertRedirect();
        $this->assertDatabaseHas('inventories', ['id' => $second, 'status' => 'rejected', 'validated_by' => $coordination->id]);
        $this->get("$web/$first/export")->assertOk();
    }

    /** Une Coordination en lecture seule regarde ; une autre Coordination ne voit rien. */
    public function test_a_read_only_or_foreign_coordination_cannot_validate(): void
    {
        [, $site] = $this->projectWithSite('VIH');
        [$id] = $this->submittedInventory($site, 'INV-L');
        $other = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'TD')->firstOrFail()->id, 'code' => 'NDJ', 'name' => 'Coordination Tchad', 'is_active' => true]);
        $url = "/organizations/{$this->organization->id}/inventories/$id/validate";

        $reader = $this->user('coordination_admin', 'mission', $this->mission->id);
        $reader->update(['read_only' => true]);
        $this->actingAs($reader->fresh(), 'web')->get('/inventories')->assertOk()->assertSee('INV-L')->assertDontSee('Valider et rapprocher');
        $this->post($url, ['decision' => 'approve'])->assertForbidden();

        $foreign = $this->user('coordination_admin', 'mission', $other->id);
        $this->actingAs($foreign, 'web')->get('/inventories')->assertDontSee('INV-L');
        $this->post($url, ['decision' => 'approve'])->assertNotFound();
        $this->assertDatabaseHas('inventories', ['id' => $id, 'status' => 'submitted']);
    }

    public function test_the_project_admin_cannot_validate_another_project(): void
    {
        [$project] = $this->projectWithSite('VIH');
        [, $otherSite] = $this->projectWithSite('PALU');
        [$inventoryId] = $this->submittedInventory($otherSite, 'INV-P');
        Sanctum::actingAs($this->user('project_admin', 'project', $project->id));

        $this->postJson("/api/v1/organizations/{$this->organization->id}/inventories/$inventoryId/validate", ['decision' => 'approve'])->assertNotFound();
        $this->assertDatabaseHas('inventories', ['id' => $inventoryId, 'status' => 'submitted']);
    }
}
