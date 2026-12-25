<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Country;
use App\Models\Dispensation;
use App\Models\HealthFacility;
use App\Models\Inventory;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Product;
use App\Models\Project;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Lot E1 (25/12/2026) : pendant un inventaire, le stock est bloqué.
 * Chaque action refusée doit dire pourquoi, avec une phrase, jamais une page d'erreur.
 */
class StockFrozenByInventoryTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Site $site;

    private Batch $batch;

    private User $admin;

    private Patient $patient;

    /** Prépare une FOSA avec 10 boîtes, son Admin et un patient. */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->value('id'), 'code' => 'M', 'name' => 'Maroua', 'is_active' => true]);
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'P', 'name' => 'Projet']);
        $this->giveDonor($project);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'F', 'name' => 'CSI', 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->attach($project);
        $this->site = app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
        $product = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine']);
        $this->batch = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'batch_number' => 'LOT-1', 'expires_on' => now()->addYear(), 'status' => 'available']);
        $this->admin = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $this->admin->roles()->attach(Role::where('code', 'site_admin')->firstOrFail(), ['scope_type' => 'site', 'scope_id' => $this->site->id]);
        $this->patient = Patient::create(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'code' => 'P001', 'first_name' => 'Essai', 'last_name' => 'Patient', 'is_active' => true]);
        app(StockLedgerService::class)->record($this->organization, $this->site, $this->batch, 'opening', 10, $this->admin->id);
    }

    /** Un inventaire ouvert : le stock est bloqué. */
    private function freeze(string $status): Inventory
    {
        return Inventory::create(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'reference' => 'INV-7', 'inventory_type' => 'monthly', 'period_date' => today(), 'status' => $status, 'created_by' => $this->admin->id]);
    }

    /** Une réception en brouillon de 5 boîtes. */
    private function draftReceipt(): Receipt
    {
        $receipt = Receipt::create(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'reference' => 'REC-1', 'received_on' => today(), 'status' => 'draft', 'created_by' => $this->admin->id]);
        $receipt->items()->create(['product_id' => $this->batch->product_id, 'batch_id' => $this->batch->id, 'quantity_ordered' => 5, 'quantity_received' => 5, 'quantity_accepted' => 5, 'quantity_rejected' => 0]);

        return $receipt;
    }

    private function dispensation(string $reference): array
    {
        return ['form_context' => 'dispensation-create', 'reference' => $reference, 'patient_id' => $this->patient->id, 'site_id' => $this->site->id,
            'dispensed_at' => now()->subHour()->format('Y-m-d\TH:i'), 'attachment' => UploadedFile::fake()->image('ordonnance.jpg'),
            'items' => [['product_id' => $this->batch->product_id, 'quantity' => 2]]];
    }

    private function left(): float
    {
        return (float) StockBalance::where('site_id', $this->site->id)->where('batch_id', $this->batch->id)->value('theoretical_quantity');
    }

    /** Sur le site : on revient sur la page, avec la phrase. */
    private function assertExplained(TestResponse $response, string $page, string $key = 'stock'): void
    {
        $response->assertRedirect($page)->assertSessionHasErrors($key);
        $this->get($page)->assertOk()->assertSee('INV-7')->assertSee('Stock bloqué')->assertSee('Rien n’a été enregistré.');
    }

    public function test_every_blocked_action_is_explained_on_the_website(): void
    {
        $ledger = app(StockLedgerService::class);
        $movement = $ledger->record($this->organization, $this->site, $this->batch, 'adjustment_in', 1, $this->admin->id, ['reason' => 'Erreur']);
        [, $hold] = $ledger->hold($this->organization, $this->site, $this->batch, 'quarantine', 1, $this->admin->id, 'Boîte abîmée');
        $receipt = $this->draftReceipt();
        $this->actingAs($this->admin);
        $page = route('modules.dispensing');
        $this->from($page)->post(route('organizations.dispensations.store', $this->organization), $this->dispensation('DISP-1'))->assertSessionHasNoErrors();
        $given = Dispensation::with('items')->firstOrFail();
        $this->freeze('submitted');
        $movements = StockMovement::count();
        $this->assertSame(8.0, $this->left());

        // Dispenser, puis reprendre des boîtes.
        $this->assertExplained($this->from($page)->post(route('organizations.dispensations.store', $this->organization), $this->dispensation('DISP-2')), $page);
        // La saisie est gardée : rien à réécrire.
        $this->from($page)->post(route('organizations.dispensations.store', $this->organization), $this->dispensation('DISP-2'));
        $this->assertSame('DISP-2', session()->getOldInput('reference'));
        $this->assertExplained($this->from($page)->post(route('organizations.dispensations.return', [$this->organization, $given]), ['reason' => 'Patient guéri', 'items' => [['dispensation_item_id' => $given->items[0]->id, 'quantity' => 1]]]), $page);

        // Valider une réception, depuis la liste puis depuis son rapport. La fenêtre « Nouvelle réception » ne s'ouvre pas.
        $list = route('organizations.receipts.index', $this->organization);
        $validate = route('organizations.receipts.validate', [$this->organization, $receipt]);
        $this->assertExplained($this->from($list)->post($validate), $list);
        $this->from($list)->post($validate);
        $this->get($list)->assertSee('La réception n’a pas été validée.')->assertDontSee('La réception n’a pas été enregistrée.');
        $this->assertExplained($this->from($report = route('organizations.receipts.show', [$this->organization, $receipt]))->post($validate), $report);

        // La page du stock : mouvement, correction, quarantaine, libération.
        $stock = route('organizations.stocks.index', $this->organization);
        $this->assertExplained($this->from($stock)->post(route('organizations.stocks.movements.store', $this->organization), ['site_id' => $this->site->id, 'product_id' => $this->batch->product_id, 'batch_id' => $this->batch->id, 'movement_type' => 'issue', 'quantity' => 1]), $stock, 'movement');
        $this->assertExplained($this->from($stock)->post(route('organizations.stocks.movements.compensate', [$this->organization, $movement]), ['reason' => 'Erreur de saisie']), $stock, 'movement');
        $this->assertExplained($this->from($stock)->post(route('organizations.stocks.holds.store', $this->organization), ['site_id' => $this->site->id, 'batch_id' => $this->batch->id, 'hold_type' => 'quarantine', 'quantity' => 1, 'reason' => 'Boîtes abîmées']), $stock, 'movement');
        $this->assertExplained($this->from($stock)->post(route('organizations.stocks.holds.release', [$this->organization, $hold]), ['reason' => 'Boîtes en bon état']), $stock, 'movement');

        // Rien n'a bougé.
        $this->assertSame([8.0, $movements, 1, 'draft', 'active'], [$this->left(), StockMovement::count(), Dispensation::count(), $receipt->fresh()->status, $hold->fresh()->status]);
        $this->assertCount(1, Storage::disk('local')->allFiles('private/dispensations'));
    }

    /** Le téléphone reçoit la phrase, avec le code 423. Dès que l'inventaire a sa réponse, tout repart. */
    public function test_the_phone_reads_who_can_unblock_then_works_again(): void
    {
        $receipt = $this->draftReceipt();
        $inventory = $this->freeze('counting');
        Sanctum::actingAs($this->admin);
        $url = "/api/v1/organizations/{$this->organization->id}/receipts/{$receipt->id}/validate";

        $counting = $this->postJson($url)->assertStatus(423)->json('message');
        $this->assertStringContainsString('INV-7', $counting);
        $this->assertStringContainsString('Terminez le comptage et envoyez-le.', $counting);
        $inventory->update(['status' => 'submitted']);
        $this->assertStringContainsString('L’Admin Projet ou la Coordination doit le valider ou le refuser.', $this->postJson($url)->assertStatus(423)->json('message'));
        // Même sans demander du JSON, une API répond toujours avec le code, jamais avec un retour de page.
        $this->post($url)->assertStatus(423);
        $this->assertSame(10.0, $this->left());

        $inventory->update(['status' => 'rejected']);
        $this->postJson($url)->assertOk();
        $this->assertSame(15.0, $this->left());
    }
}
