<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Inventory;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Décision du porteur (24/12/2026) : l'Admin FOSA gère les lots et compense
 * un mouvement (document 04). Il reste chez lui : jamais le lot d'une autre FOSA.
 */
class SiteAdminManagesBatchesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Product $product;

    private Site $site;

    private Site $other;

    private User $admin;

    private string $api;

    /** Prépare deux FOSA de la même organisation, et l'Admin de la première. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'MAROUA', 'name' => 'Maroua', 'is_active' => true]);
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'P-A', 'name' => 'Projet A']);
        $this->giveDonor($project);
        [$this->site, $this->other] = array_map(function (string $code) use ($mission, $project): Site {
            $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => $code, 'name' => "FOSA {$code}", 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
            $facility->projects()->sync([$project->id]);

            return app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
        }, ['A', 'B']);
        $this->product = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine']);
        $this->admin = $this->user('site_admin');
        $this->api = "/api/v1/organizations/{$this->organization->id}";
    }

    /** Un compte sur la première FOSA. */
    private function user(string $role): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => 'site', 'scope_id' => $this->site->id]);

        return $user;
    }

    private function batch(string $number = 'LOT-1'): Batch
    {
        return Batch::create(['organization_id' => $this->organization->id, 'product_id' => $this->product->id, 'batch_number' => $number, 'expires_on' => now()->addYear(), 'status' => 'available']);
    }

    /** Lot V2 : sans le droit du catalogue, un produit se lit mais ne montre aucun bouton pour le changer. */
    public function test_products_are_read_only_without_the_catalog_right(): void
    {
        $page = "/organizations/{$this->organization->id}/catalog?section=products";
        $update = route('organizations.catalog.products.update', [$this->organization, $this->product]);

        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee('Paracétamol')->assertDontSee($update);
        $this->actingAs($this->admin)->put($update, ['code' => 'X', 'name' => 'X'])->assertForbidden();
    }

    /** Fait entrer ou sortir des boîtes. */
    private function move(Site $site, Batch $batch, string $type, int $quantity, array $context = []): StockMovement
    {
        return app(StockLedgerService::class)->record($this->organization, $site, $batch, $type, $quantity, $this->admin->id, $context);
    }

    private function payload(string $number, array $more = []): array
    {
        return ['product_id' => $this->product->id, 'batch_number' => $number, 'expires_on' => now()->addYear()->toDateString(), 'status' => 'available', ...$more];
    }

    private function left(Batch $batch): float
    {
        return (float) StockBalance::where('site_id', $this->site->id)->where('batch_id', $batch->id)->value('theoretical_quantity');
    }

    public function test_only_the_site_admin_receives_the_two_rights(): void
    {
        foreach (['batches.manage', 'stocks.adjust'] as $code) {
            $this->assertSame(['site_admin'], Role::whereHas('permissions', fn ($q) => $q->where('code', $code))->pluck('code')->all());
        }
    }

    /** La mise à jour de la vraie base donne les droits, sans doublon, et sait revenir en arrière. */
    public function test_the_migration_gives_the_rights_once_and_can_go_back(): void
    {
        $migration = require database_path('migrations/2026_12_24_100000_site_admin_manages_batches.php');
        $rights = fn () => Role::where('code', 'site_admin')->first()->permissions()->whereIn('code', ['batches.manage', 'stocks.adjust'])->count();
        $all = fn () => \DB::table('permission_role')->count();
        $before = $all();
        $migration->down();
        $this->assertSame([0, $before - 2], [$rights(), $all()]);
        $migration->up();
        $migration->up();
        $this->assertSame([2, $before], [$rights(), $all()]);
    }

    public function test_site_admin_manages_a_batch_on_the_phone(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson("{$this->api}/catalog/batches", $this->payload('NEUF'))->assertCreated()->json('batch.id');
        $this->putJson("{$this->api}/catalog/batches/{$id}", $this->payload('NEUF-2'))->assertOk()->assertJsonPath('batch.batch_number', 'NEUF-2');
        $this->deleteJson("{$this->api}/catalog/batches/{$id}")->assertNoContent();
        $this->assertSoftDeleted('batches', ['id' => $id]);
        $this->postJson("{$this->api}/catalog/batches/archived/{$id}/restore")->assertOk();
        $this->assertNotSoftDeleted('batches', ['id' => $id]);
    }

    public function test_site_admin_manages_a_batch_on_the_website(): void
    {
        $page = route('organizations.catalog.index', [$this->organization, 'section' => 'batches']);
        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee('Créer le lot');
        $this->post(route('organizations.catalog.batches.store', $this->organization), $this->payload('WEB'))->assertSessionHasNoErrors();
        $batch = Batch::where('batch_number', 'WEB')->firstOrFail();
        $this->delete(route('organizations.catalog.batches.destroy', [$this->organization, $batch]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSoftDeleted($batch);
        $this->post(route('organizations.catalog.batches.restore', [$this->organization, $batch->id]))->assertRedirect();
        $this->assertNotSoftDeleted($batch);
    }

    /** L'Agent ne voit aucun de ces boutons, et le serveur lui dit non. */
    public function test_the_agent_stays_without_these_rights(): void
    {
        $batch = $this->batch();
        $movement = $this->move($this->site, $batch, 'opening', 10);
        $agent = $this->user('site_user');
        $this->actingAs($agent)->get(route('organizations.catalog.index', [$this->organization, 'section' => 'batches']))
            ->assertOk()->assertDontSee('Créer le lot')->assertDontSee('Archiver ce lot');
        $this->get(route('organizations.stocks.index', $this->organization))->assertOk()->assertDontSee('Motif de correction');
        Sanctum::actingAs($agent);
        $this->postJson("{$this->api}/catalog/batches", $this->payload('X'))->assertForbidden();
        $this->deleteJson("{$this->api}/catalog/batches/{$batch->id}")->assertForbidden();
        $this->postJson("{$this->api}/stocks/movements/{$movement->id}/compensate", ['reason' => 'Erreur de saisie'])->assertForbidden();
    }

    public function test_a_batch_used_by_another_facility_is_protected(): void
    {
        $batch = $this->batch();
        $foreign = $this->move($this->other, $batch, 'opening', 5);
        Sanctum::actingAs($this->admin);
        $this->putJson("{$this->api}/catalog/batches/{$batch->id}", $this->payload('PIRATE'))->assertUnprocessable()->assertJsonValidationErrors('batch');
        $this->deleteJson("{$this->api}/catalog/batches/{$batch->id}")->assertUnprocessable();
        $this->postJson("{$this->api}/stocks/movements/{$foreign->id}/compensate", ['reason' => 'Erreur de saisie'])->assertNotFound();
        $this->postJson("{$this->api}/stocks/holds", ['site_id' => $this->other->id, 'batch_id' => $batch->id, 'hold_type' => 'quarantine', 'quantity' => 1, 'reason' => 'Boîtes abîmées'])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('organizations.catalog.batches.destroy', [$this->organization, $batch]))->assertSessionHasErrors('batch');
        $this->assertSame('LOT-1', $batch->fresh()->batch_number);
        $this->assertNotSoftDeleted($batch);
    }

    public function test_a_batch_with_stock_or_quarantine_cannot_be_archived(): void
    {
        $batch = $this->batch();
        $this->move($this->site, $batch, 'opening', 5);
        Sanctum::actingAs($this->admin);
        $url = "{$this->api}/catalog/batches/{$batch->id}";
        $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('batch');
        $this->postJson("{$this->api}/stocks/holds", ['site_id' => $this->site->id, 'batch_id' => $batch->id, 'hold_type' => 'quarantine', 'quantity' => 5, 'reason' => 'Boîtes abîmées'])->assertCreated();
        $this->assertSame(0.0, $this->left($batch));
        $this->deleteJson($url)->assertUnprocessable();
        $this->postJson("{$this->api}/stocks/holds/".StockHold::firstOrFail()->id.'/release', ['reason' => 'Boîtes vérifiées'])->assertOk();
        $this->assertSame(5.0, $this->left($batch));
    }

    /** Un lot archivé garde son histoire : les pages du stock s'ouvrent toujours. */
    public function test_history_stays_readable_after_archiving(): void
    {
        $batch = $this->batch();
        $this->move($this->site, $batch, 'opening', 5);
        $this->move($this->site, $batch, 'issue', 5);
        Sanctum::actingAs($this->admin);
        $this->deleteJson("{$this->api}/catalog/batches/{$batch->id}")->assertNoContent();
        $this->getJson("{$this->api}/stocks/movements")->assertOk()->assertJsonPath('data.0.batch.batch_number', 'LOT-1');
        // Le même numéro ne se recrée pas : on demande de le restaurer.
        $this->postJson("{$this->api}/stocks/movements", ['site_id' => $this->site->id, 'product_id' => $this->product->id, 'batch_id' => 'new', 'new_batch_number' => 'LOT-1', 'new_batch_expires_on' => now()->addYear()->toDateString(), 'movement_type' => 'opening', 'quantity' => 1])->assertUnprocessable();
        $this->actingAs($this->admin)->get(route('organizations.stocks.index', $this->organization))->assertOk()->assertSee('LOT-1');
    }

    public function test_a_used_batch_keeps_its_product(): void
    {
        $batch = $this->batch();
        $this->move($this->site, $batch, 'opening', 5);
        $second = Product::create(['organization_id' => $this->organization->id, 'code' => 'AMOX', 'name' => 'Amoxicilline', 'product_type' => 'medicine']);
        Sanctum::actingAs($this->admin);
        $this->putJson("{$this->api}/catalog/batches/{$batch->id}", $this->payload('LOT-1', ['product_id' => $second->id]))->assertUnprocessable()->assertJsonValidationErrors('product_id');
    }

    public function test_a_movement_is_compensated_once_with_a_reason(): void
    {
        $batch = $this->batch();
        $this->move($this->site, $batch, 'opening', 10);
        $wrong = $this->move($this->site, $batch, 'issue', 4);
        Sanctum::actingAs($this->admin);
        $url = "{$this->api}/stocks/movements/{$wrong->id}/compensate";
        $this->postJson($url)->assertUnprocessable();
        $this->postJson($url, ['reason' => 'Erreur de saisie'])->assertCreated();
        $this->assertSame(10.0, $this->left($batch));
        $this->postJson($url, ['reason' => 'Erreur de saisie'])->assertUnprocessable();
        $this->assertSame(10.0, $this->left($batch));
        $this->assertDatabaseHas('audit_logs', ['event' => 'stock.movement.compensated', 'user_id' => $this->admin->id]);
    }

    /** Sur le site : un refus s'affiche en phrase simple, et le bouton disparaît ensuite. */
    public function test_the_website_explains_a_refusal(): void
    {
        $batch = $this->batch();
        $movement = $this->move($this->site, $batch, 'opening', 10);
        $url = route('organizations.stocks.movements.compensate', [$this->organization, $movement]);
        $page = route('organizations.stocks.index', $this->organization);
        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee($url)->assertDontSee('Compensé');
        $this->post($url, ['reason' => 'Erreur de saisie'])->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertDontSee($url)->assertSee('Compensé');
        $this->post($url, ['reason' => 'Erreur de saisie'])->assertRedirect()->assertSessionHasErrors(['movement' => 'Ce mouvement a déjà été compensé.']);
        // Inventaire en cours : le stock est gelé, et la page le dit.
        Inventory::create(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'reference' => 'INV-1', 'inventory_type' => 'monthly', 'period_date' => today(), 'status' => 'counting', 'created_by' => $this->admin->id]);
        $this->post(route('organizations.stocks.holds.store', $this->organization), ['site_id' => $this->site->id, 'batch_id' => $batch->id, 'hold_type' => 'quarantine', 'quantity' => 1, 'reason' => 'Boîtes abîmées'])->assertRedirect()->assertSessionHasErrors('movement');
    }

    /** Une dispensation s'annule par son retour, jamais deux fois. */
    public function test_a_dispensation_movement_is_not_compensated(): void
    {
        $batch = $this->batch();
        $this->move($this->site, $batch, 'opening', 10);
        $given = $this->move($this->site, $batch, 'issue', 4, ['reference_type' => 'dispensation', 'reference_id' => (string) Str::uuid()]);
        Sanctum::actingAs($this->admin);
        $this->postJson("{$this->api}/stocks/movements/{$given->id}/compensate", ['reason' => 'Erreur de saisie'])->assertUnprocessable()->assertJsonValidationErrors('movement');
        $this->assertSame(6.0, $this->left($batch));
    }

    /** « Modifier » sur le site : la fenêtre, l'enregistrement, le journal, et un refus qui garde la saisie. */
    public function test_a_batch_is_modified_on_the_website(): void
    {
        $page = route('organizations.catalog.index', [$this->organization, 'section' => 'batches']);
        $batch = $this->batch();
        $url = route('organizations.catalog.batches.update', [$this->organization, $batch]);
        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee('Modifier le lot')->assertSee($url, false);
        $this->from($page)->put($url, ['_batch' => $batch->id] + $this->payload('CORRIGE'))->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertSame('CORRIGE', $batch->fresh()->batch_number);
        $log = AuditLog::where('event', 'batch.updated')->latest('created_at')->firstOrFail();
        $this->assertSame(['LOT-1', 'CORRIGE'], [$log->old_values['batch_number'], $log->new_values['batch_number']]);

        $this->from($page)->followingRedirects()->put($url, ['_batch' => $batch->id, 'expires_on' => ''] + $this->payload('SAISIE-GARDEE'))
            ->assertOk()->assertSee('data-batch-error', false)->assertSee('SAISIE-GARDEE');
        $this->assertSame('CORRIGE', $batch->fresh()->batch_number);

        // Le lot d'une autre FOSA reste protégé, et l'Agent n'a pas le bouton.
        $this->move($this->other, $batch, 'opening', 5);
        $this->put($url, $this->payload('PIRATE'))->assertSessionHasErrors('batch');
        $this->actingAs($this->user('site_user'))->get($page)->assertOk()->assertDontSee('batch-edit-sheet');
        $this->put($url, $this->payload('PIRATE'))->assertForbidden();
        $this->assertSame('CORRIGE', $batch->fresh()->batch_number);
    }

    /** Un fournisseur archivé depuis n'empêche pas de corriger le lot, et ne disparaît pas. */
    public function test_an_archived_supplier_stays_on_the_batch(): void
    {
        $supplier = Supplier::create(['organization_id' => $this->organization->id, 'code' => 'F1', 'name' => 'Fournisseur', 'supplier_type' => 'supplier']);
        $batch = $this->batch();
        $batch->update(['supplier_id' => $supplier->id]);
        $supplier->delete();
        $this->actingAs($this->admin)->put(route('organizations.catalog.batches.update', [$this->organization, $batch]), ['supplier_id' => $supplier->id] + $this->payload('LOT-1B'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([$supplier->id, 'LOT-1B'], [$batch->fresh()->supplier_id, $batch->fresh()->batch_number]);
    }

    /** Une quarantaine se termine par « Libérer », jamais par « Compenser » : les boîtes reviendraient deux fois. */
    public function test_a_quarantine_never_gives_the_boxes_back_twice(): void
    {
        $batch = $this->batch();
        $this->move($this->site, $batch, 'opening', 10);
        Sanctum::actingAs($this->admin);
        $made = $this->postJson("{$this->api}/stocks/holds", ['site_id' => $this->site->id, 'batch_id' => $batch->id, 'hold_type' => 'quarantine', 'quantity' => 4, 'reason' => 'Boîtes abîmées'])->assertCreated();
        $movement = StockMovement::findOrFail($made->json('movement.id'));
        $compensate = "{$this->api}/stocks/movements/{$movement->id}/compensate";
        $this->postJson($compensate, ['reason' => 'Erreur de saisie'])->assertUnprocessable()->assertJsonValidationErrors('movement');
        // Une quarantaine faite avant cette règle n'a pas de marque : elle est protégée aussi.
        \DB::table('stock_movements')->where('id', $movement->id)->update(['reference_type' => null]);
        $this->postJson($compensate, ['reason' => 'Erreur de saisie'])->assertUnprocessable();
        $release = $this->postJson("{$this->api}/stocks/holds/{$made->json('hold.id')}/release", ['reason' => 'Contrôle conforme'])->assertOk();
        $this->postJson("{$this->api}/stocks/movements/{$release->json('movement.id')}/compensate", ['reason' => 'Erreur de saisie'])->assertUnprocessable();
        $this->assertEquals(10, StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));
    }

    /** « Nouveau mouvement » → « Mise en quarantaine » entre aussi dans la liste, et se libère une seule fois. */
    public function test_a_quarantine_from_the_movement_form_is_listed(): void
    {
        $batch = $this->batch();
        $this->move($this->site, $batch, 'opening', 10);
        $row = ['site_id' => $this->site->id, 'product_id' => $this->product->id, 'batch_id' => $batch->id, 'movement_type' => 'quarantine', 'quantity' => 4, 'reason' => 'Boîtes abîmées'];
        $stock = fn () => (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity');
        Sanctum::actingAs($this->admin);
        $sent = $row + ['client_reference' => (string) Str::uuid()];
        $this->postJson("{$this->api}/stocks/movements", $sent)->assertCreated();
        // Le téléphone renvoie la même demande : une seule ligne.
        $this->postJson("{$this->api}/stocks/movements", $sent)->assertOk()->assertJsonPath('duplicate', true);
        $hold = StockHold::sole();
        $this->assertSame(['quarantine', 'active', 4.0, 6.0], [$hold->hold_type, $hold->status, (float) $hold->quantity, $stock()]);
        $this->postJson("{$this->api}/stocks/movements", ['movement_type' => 'quarantine_release'] + $row)->assertUnprocessable()->assertJsonValidationErrors('movement_type');
        $this->postJson("{$this->api}/stocks/holds/{$hold->id}/release", ['reason' => 'Contrôle conforme'])->assertOk();
        $this->assertSame(10.0, $stock());

        // Pas assez de stock : ni mouvement, ni ligne.
        $this->postJson("{$this->api}/stocks/movements", ['quantity' => 99] + $row)->assertUnprocessable();
        $this->assertSame(1, StockHold::count());

        // Le site fait pareil.
        $this->actingAs($this->admin)->post(route('organizations.stocks.movements.store', $this->organization), $row)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([2, 6.0], [StockHold::count(), $stock()]);
        $this->post(route('organizations.stocks.movements.store', $this->organization), ['movement_type' => 'quarantine_release'] + $row)->assertSessionHasErrors('movement_type');
        $this->get(route('organizations.stocks.index', $this->organization))->assertOk()->assertSee('Motif de libération');
    }
}
