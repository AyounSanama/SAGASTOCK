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
 * Décision du porteur (22/12/2026) : une réception (entrée en stock) n'accepte
 * que les médicaments de la Liste standard de la FOSA. Pour recevoir un autre
 * médicament, il faut d'abord l'ajouter à la Liste standard.
 * Vérifié sur le site et sur le téléphone.
 */
class ReceiptStandardListTest extends TestCase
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

    /** Une Liste standard publiée qui ne contient que le Paracétamol. */
    private function listWithParacetamolOnly(): Product
    {
        $list = StandardList::create(['organization_id' => $this->organization->id, 'code' => 'LS', 'name' => 'Liste', 'scope_type' => 'project', 'scope_id' => $this->project->id, 'allow_outside_list' => false, 'is_active' => true]);
        $version = StandardListVersion::create(['standard_list_id' => $list->id, 'version_number' => 1, 'status' => 'published']);
        \DB::table('standard_list_items')->insert(['standard_list_version_id' => $version->id, 'product_id' => $this->product->id, 'created_at' => now(), 'updated_at' => now()]);

        return Product::create(['organization_id' => $this->organization->id, 'code' => 'AMOX', 'name' => 'Amoxicilline', 'product_type' => 'medicine']);
    }

    /** Une réception d'un médicament. */
    private function receipt(string $reference, Product $product): array
    {
        return [
            'site_id' => $this->site->id, 'reference' => $reference, 'received_on' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id, 'batch_number' => 'LOT-'.$reference, 'expires_on' => now()->addYear()->toDateString(),
                'quantity_ordered' => 10, 'quantity_received' => 10, 'quantity_accepted' => 10,
            ]],
        ];
    }

    public function test_the_site_offers_and_accepts_only_the_standard_list(): void
    {
        $outside = $this->listWithParacetamolOnly();
        $this->actingAs($this->siteAdmin)->get(route('organizations.receipts.index', $this->organization))
            ->assertOk()->assertSee('Paracétamol')->assertDontSee('Amoxicilline');

        $this->actingAs($this->siteAdmin)->from(route('organizations.receipts.index', $this->organization))
            ->post(route('organizations.receipts.store', $this->organization), $this->receipt('REC-HORS', $outside))
            ->assertSessionHasErrors('items.0.product_id');
        $this->assertFalse(Batch::where('product_id', $outside->id)->exists());

        $this->actingAs($this->siteAdmin)->from(route('organizations.receipts.index', $this->organization))
            ->post(route('organizations.receipts.store', $this->organization), $this->receipt('REC-OK', $this->product))
            ->assertSessionHasNoErrors();
    }

    public function test_the_phone_offers_and_accepts_only_the_standard_list(): void
    {
        $outside = $this->listWithParacetamolOnly();
        Sanctum::actingAs($this->siteAdmin);
        $url = "/api/v1/organizations/{$this->organization->id}/receipts";
        $this->assertSame(['PARA'], array_column($this->getJson("$url/options")->assertOk()->json('products'), 'code'));

        $this->postJson($url, $this->receipt('REC-HORS', $outside))
            ->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'Ce médicament n’est pas dans la Liste standard de cette FOSA : ajoutez-le d’abord à la Liste standard.');
        $this->assertFalse(Batch::where('product_id', $outside->id)->exists());

        $this->postJson($url, $this->receipt('REC-OK', $this->product))->assertCreated();
    }
}
