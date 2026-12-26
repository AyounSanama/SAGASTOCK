<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Project;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Lot V5 (24/12/2026) : du stock arrive, les bonnes personnes sont prévenues
 * et leurs pages savent qu'elles doivent se recharger.
 */
class StockNewsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
    }

    /** Une coordination, un projet et le site d'une FOSA validée. */
    private function place(string $code): array
    {
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => $code, 'name' => "Coordination $code", 'is_active' => true]);
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => "P-$code", 'name' => "Projet $code", 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1]);
        $this->giveDonor($project);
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

    /** Les messages d'une personne : « titre | texte | page ». */
    private function bell(User $user): array
    {
        return $user->notifications()->reorder()->orderBy('created_at')->get()
            ->map(fn ($item) => "{$item->data['title']} | {$item->data['message']} | {$item->data['action_path']}")->all();
    }

    /** Un lot de médicament, sans stock. */
    private function batch(): Batch
    {
        $product = Product::firstOrCreate(['organization_id' => $this->organization->id, 'code' => 'PARA'], ['name' => 'Paracétamol', 'product_type' => 'medicine']);

        return Batch::firstOrCreate(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'batch_number' => 'L-1'], ['expires_on' => now()->addYear(), 'unit_cost' => 100, 'status' => 'available']);
    }

    /** Une réception en brouillon. */
    private function receipt(Site $site, User $author, float $accepted, string $reference): Receipt
    {
        $batch = $this->batch();
        $receipt = Receipt::create(['organization_id' => $this->organization->id, 'site_id' => $site->id, 'reference' => $reference, 'received_on' => today(), 'status' => 'draft', 'created_by' => $author->id]);
        $receipt->items()->create(['product_id' => $batch->product_id, 'batch_id' => $batch->id, 'quantity_ordered' => 10, 'quantity_received' => 10, 'quantity_accepted' => $accepted, 'quantity_rejected' => 10 - $accepted]);

        return $receipt;
    }

    public function test_a_validated_receipt_tells_the_facility_and_its_project_admin(): void
    {
        [$mission, $project, $site] = $this->place('A');
        [, $otherProject, $otherSite] = $this->place('B');
        $author = $this->user('site_admin', 'site', $site->id);
        $chief = $this->user('site_admin', 'site', $site->id);
        $agent = $this->user('site_user', 'site', $site->id);
        $admin = $this->user('project_admin', 'project', $project->id);
        $silent = [
            $this->user('site_user', 'site', $otherSite->id),
            $this->user('project_admin', 'project', $otherProject->id),
            $this->user('coordination_admin', 'mission', $mission->id),
            $this->user('site_user', 'site', $site->id, ['is_active' => false]),
        ];
        $url = "/api/v1/organizations/{$this->organization->id}/receipts";

        Sanctum::actingAs($author);
        $this->postJson("$url/{$this->receipt($site, $author, 10, 'REC-1')->id}/validate")->assertOk();
        // Celui qui a tout fait ne reçoit qu'un seul message.
        $this->assertSame(['Réception validée | La réception REC-1 a crédité le stock. | /receipts'], $this->bell($author));
        $text = 'Nouveau produit disponible | CSI A : la réception REC-1 ajoute un produit au stock.';
        $this->assertSame(["$text | /stocks"], $this->bell($chief));
        // L'Agent sait que la réception est validée : un seul message, pas deux.
        $this->assertSame(['Réception validée | La réception REC-1 a crédité le stock. | /receipts'], $this->bell($agent));
        // L'Admin Projet n'a pas la page Stock : son message ouvre ses rapports.
        $this->assertSame(["$text | /reports"], $this->bell($admin));
        foreach ($silent as $person) {
            $this->assertSame([], $this->bell($person));
        }
        $this->actingAs($agent, 'web')->get('/stocks')->assertRedirect();
        $this->actingAs($admin, 'web')->get('/reports')->assertOk();

        // Tout a été refusé : rien de nouveau dans le stock.
        Sanctum::actingAs($author);
        $this->postJson("$url/{$this->receipt($site, $author, 0, 'REC-2')->id}/validate")->assertOk();
        $this->assertCount(2, $this->bell($agent));
        $this->assertCount(1, $this->bell($chief));
    }

    public function test_the_site_receipt_tells_them_too(): void
    {
        [, , $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $agent = $this->user('site_user', 'site', $site->id);
        $receipt = $this->receipt($site, $author, 10, 'REC-3');
        $this->actingAs($author, 'web')->post("/organizations/{$this->organization->id}/receipts/{$receipt->id}/validate")->assertRedirect();
        $this->assertCount(1, $this->bell($agent));
    }

    public function test_stock_added_by_hand_is_one_message_that_counts(): void
    {
        [, $project, $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $agent = $this->user('site_user', 'site', $site->id);
        $admin = $this->user('project_admin', 'project', $project->id);
        $url = "/api/v1/organizations/{$this->organization->id}/stocks/movements";
        $form = fn (string $type, array $more = []) => ['site_id' => $site->id, 'batch_id' => $this->batch()->id, 'movement_type' => $type, 'quantity' => 5, ...$more];

        Sanctum::actingAs($author);
        $key = (string) \Illuminate\Support\Str::uuid();
        $this->postJson($url, $form('entry', ['client_reference' => $key]))->assertCreated();
        // Le téléphone renvoie deux fois la même entrée : un seul message.
        $this->postJson($url, $form('entry', ['client_reference' => $key]))->assertOk();
        $this->assertSame(['Nouveau produit disponible | CSI A : un produit a été ajouté au stock. | /stocks'], $this->bell($agent));

        // Du site : le même message, avec le nouveau nombre.
        $this->actingAs($author, 'web')->post("/organizations/{$this->organization->id}/stocks/movements", $form('opening'))->assertRedirect();
        $this->assertSame(['Nouveau produit disponible | CSI A : 2 ajouts au stock aujourd’hui. | /stocks'], $this->bell($agent));
        $this->assertCount(1, $this->bell($admin));
        $this->assertSame([], $this->bell($author));

        // Une sortie n'apporte rien de nouveau.
        Sanctum::actingAs($author);
        $this->postJson($url, $form('issue'))->assertCreated();
        $this->assertCount(1, $this->bell($agent));

        // Message lu : le prochain ajout en fait un autre.
        $agent->unreadNotifications()->update(['read_at' => now()]);
        $this->postJson($url, $form('entry'))->assertCreated();
        $this->assertCount(2, $this->bell($agent));
        $this->assertSame(1, $agent->unreadNotifications()->count());
    }

    public function test_the_stock_number_changes_only_for_those_who_see_this_stock(): void
    {
        [$mission, $project, $site] = $this->place('A');
        [, , $otherSite] = $this->place('B');
        $author = $this->user('site_admin', 'site', $site->id);
        $see = [$this->user('site_user', 'site', $site->id), $this->user('project_admin', 'project', $project->id), $this->user('coordination_admin', 'mission', $mission->id)];
        $stranger = $this->user('site_user', 'site', $otherSite->id);
        $version = function (User $user): string {
            Sanctum::actingAs($user);

            return $this->getJson('/api/v1/notifications/news')->assertOk()->json('stock_version');
        };
        $before = array_map($version, [...$see, $stranger]);

        Sanctum::actingAs($author);
        $this->postJson("/api/v1/organizations/{$this->organization->id}/stocks/movements", ['site_id' => $site->id, 'batch_id' => $this->batch()->id, 'movement_type' => 'entry', 'quantity' => 5])->assertCreated();
        $after = array_map($version, [...$see, $stranger]);
        foreach ([0, 1, 2] as $i) {
            $this->assertNotSame($before[$i], $after[$i]);
        }
        $this->assertSame($before[3], $after[3]);

        // Le site donne la même réponse, et la page du stock garde ce numéro.
        $this->actingAs($see[0], 'web')->getJson('/profile/notifications/news')->assertOk()->assertExactJson(['unread_count' => 1, 'stock_version' => '1']);
        $this->get("/organizations/{$this->organization->id}/stocks")->assertOk()->assertSee('data-stock-version="1"', false);
        // Une page sans stock ne se recharge jamais seule.
        $this->get('/synchronization')->assertOk()->assertDontSee('data-stock-version', false);
        // Sago ne voit pas le stock : pas de numéro.
        $sago = User::factory()->create(['organization_id' => null, 'is_active' => true, 'must_change_password' => false]);
        $sago->roles()->attach(Role::where('code', 'sago_admin')->firstOrFail(), ['scope_type' => 'platform', 'scope_id' => 'platform']);
        $this->assertSame('', app(\App\Services\StockWatchService::class)->version($sago));
    }
}
