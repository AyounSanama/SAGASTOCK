<?php

namespace Tests\Feature\Web;

use App\Models\Batch;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\StandardList;
use App\Models\StandardListVersion;
use App\Models\StockBalance;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Signalé par le porteur le 22/12/2026 : dans « Nouveau mouvement de stock »,
 * impossible de choisir le médicament et le lot (aucun lot n'existait encore).
 * Désormais : le médicament, puis un de ses lots, ou un nouveau lot pour une entrée.
 */
class StockMovementFormTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Site $site;

    private Product $product;

    private User $siteAdmin;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->value('id'), 'code' => 'M', 'name' => 'Mission']);
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'P', 'name' => 'Projet']);
        $this->giveDonor($project);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'F', 'name' => 'CSI Dogba', 'facility_type' => 'health_center', 'validation_status' => 'validated']);
        $facility->projects()->attach($project);
        $this->project = $project;
        $this->site = Site::create(['organization_id' => $this->organization->id, 'health_facility_id' => $facility->id, 'code' => 'S', 'name' => 'Pharmacie', 'site_type' => 'stock_and_dispensing']);
        $this->product = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine']);
        $this->siteAdmin = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $this->siteAdmin->roles()->attach(Role::where('code', 'site_admin')->firstOrFail(), ['scope_type' => 'site', 'scope_id' => $this->site->id]);
    }

    private function move(array $data)
    {
        return $this->actingAs($this->siteAdmin)
            ->from(route('organizations.stocks.index', $this->organization))
            ->post(route('organizations.stocks.movements.store', $this->organization), $data + ['site_id' => $this->site->id, 'product_id' => $this->product->id, 'quantity' => 10]);
    }

    public function test_the_form_offers_the_medicine_then_its_lots_or_a_new_one(): void
    {
        $this->actingAs($this->siteAdmin)->get(route('organizations.stocks.index', $this->organization))
            ->assertOk()
            ->assertSee('Médicament / produit médical *')
            ->assertSee('Paracétamol · PARA')
            ->assertSee('Nouveau lot')
            ->assertDontSee('PharmaCare · Stocks');
        $this->actingAs($this->siteAdmin)->get(route('organizations.stocks.movements.create', $this->organization))
            ->assertOk()->assertSee('Nouveau lot');
    }

    public function test_a_first_stock_creates_its_lot(): void
    {
        $this->move(['movement_type' => 'opening', 'batch_id' => 'new', 'new_batch_number' => 'LOT-1', 'new_batch_expires_on' => now()->addYear()->toDateString()])
            ->assertRedirect()->assertSessionHasNoErrors();

        $batch = Batch::where('batch_number', 'LOT-1')->firstOrFail();
        $this->assertSame($this->product->id, $batch->product_id);
        $this->assertEquals(10, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));

        // Ensuite, une sortie sur ce lot existant.
        $this->move(['movement_type' => 'issue', 'batch_id' => $batch->id, 'quantity' => 4])->assertSessionHasNoErrors();
        $this->assertEquals(6, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));
    }

    public function test_wrong_choices_are_refused_with_a_clear_message(): void
    {
        // Un nouveau lot ne peut pas sortir du stock.
        $this->move(['movement_type' => 'issue', 'batch_id' => 'new', 'new_batch_number' => 'LOT-X', 'new_batch_expires_on' => now()->addYear()->toDateString()])
            ->assertSessionHasErrors('batch_id');
        // Le lot d'un autre médicament est refusé.
        $other = Product::create(['organization_id' => $this->organization->id, 'code' => 'AMOX', 'name' => 'Amoxicilline', 'product_type' => 'medicine']);
        $batch = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $other->id, 'batch_number' => 'A-1', 'expires_on' => now()->addYear(), 'status' => 'available']);
        $this->move(['movement_type' => 'opening', 'batch_id' => $batch->id])->assertSessionHasErrors('batch_id');
        // Nouveau lot sans numéro ni date : refusé.
        $this->move(['movement_type' => 'opening', 'batch_id' => 'new'])->assertSessionHasErrors(['new_batch_number', 'new_batch_expires_on']);
        $this->assertSame(0, StockBalance::count());
    }

    public function test_the_phone_can_also_create_the_first_lot(): void
    {
        Sanctum::actingAs($this->siteAdmin);
        $url = "/api/v1/organizations/{$this->organization->id}/stocks";
        $this->getJson("$url/options")->assertOk()->assertJsonPath('products.0.code', 'PARA');
        $this->postJson("$url/movements", [
            'site_id' => $this->site->id, 'product_id' => $this->product->id, 'movement_type' => 'opening',
            'batch_id' => 'new', 'new_batch_number' => 'LOT-TEL', 'new_batch_expires_on' => now()->addYear()->toDateString(), 'quantity' => 30,
        ])->assertSuccessful();
        $batch = Batch::where('batch_number', 'LOT-TEL')->firstOrFail();
        $this->assertEquals(30, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));
        // L'ancienne façon (lot déjà connu, sans médicament) marche toujours.
        $this->postJson("$url/movements", ['site_id' => $this->site->id, 'batch_id' => $batch->id, 'movement_type' => 'issue', 'quantity' => 5])->assertSuccessful();
        $this->assertEquals(25, (float) StockBalance::where('batch_id', $batch->id)->value('theoretical_quantity'));
    }

    /** Décision du porteur (22/12/2026) : seulement les médicaments de la Liste standard de la FOSA. */
    public function test_only_medicines_of_the_standard_list_can_enter_stock(): void
    {
        $outside = Product::create(['organization_id' => $this->organization->id, 'code' => 'AMOX', 'name' => 'Amoxicilline', 'product_type' => 'medicine']);
        $list = StandardList::create(['organization_id' => $this->organization->id, 'code' => 'LS', 'name' => 'Liste', 'scope_type' => 'project', 'scope_id' => $this->project->id, 'allow_outside_list' => false, 'is_active' => true]);
        $version = StandardListVersion::create(['standard_list_id' => $list->id, 'version_number' => 1, 'status' => 'published']);
        \DB::table('standard_list_items')->insert(['standard_list_version_id' => $version->id, 'product_id' => $this->product->id, 'created_at' => now(), 'updated_at' => now()]);

        // Le formulaire ne propose que le Paracétamol.
        $this->actingAs($this->siteAdmin)->get(route('organizations.stocks.movements.create', $this->organization))
            ->assertOk()->assertSee('Paracétamol')->assertDontSee('Amoxicilline');
        Sanctum::actingAs($this->siteAdmin);
        $options = $this->getJson("/api/v1/organizations/{$this->organization->id}/stocks/options")->assertOk()->json('products');
        $this->assertSame(['PARA'], array_column($options, 'code'));

        // Et le serveur refuse l'entrée d'un médicament hors Liste, même envoyée à la main.
        $this->move(['product_id' => $outside->id, 'movement_type' => 'opening', 'batch_id' => 'new', 'new_batch_number' => 'X', 'new_batch_expires_on' => now()->addYear()->toDateString()])
            ->assertSessionHasErrors('product_id');
        $this->assertFalse(Batch::where('product_id', $outside->id)->exists());
        $this->move(['movement_type' => 'opening', 'batch_id' => 'new', 'new_batch_number' => 'OK-1', 'new_batch_expires_on' => now()->addYear()->toDateString()])
            ->assertSessionHasNoErrors();
    }
}
