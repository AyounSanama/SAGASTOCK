<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\FacilityProductExclusion;
use App\Models\HealthFacility;
use App\Models\Product;
use App\Models\Project;
use App\Models\Site;
use App\Models\User;
use App\Services\SiteProductScope;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** La Coordination retire un article pour une seule FOSA. */
class FacilityStandardListTest extends TestCase
{
    use RefreshDatabase;

    private const REFUSAL = 'La Coordination a retiré ce médicament pour cette FOSA : elle ne peut plus en recevoir.';

    private Project $project;

    private HealthFacility $facility;

    private HealthFacility $other;

    private Site $site;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SAGASTOCK_TEST_PASSWORD=Essai-Secret#2026');
        $_ENV['SAGASTOCK_TEST_PASSWORD'] = $_SERVER['SAGASTOCK_TEST_PASSWORD'] = 'Essai-Secret#2026';
        $this->seed(DatabaseSeeder::class);
        $this->seed(TestAccountsSeeder::class);
        User::query()->update(['must_change_password' => false]);
        $this->site = Site::with('healthFacility')->findOrFail($this->person('fosa')->roles->first()->pivot->scope_id);
        $this->facility = $this->site->healthFacility;
        $this->project = $this->facility->projects()->firstOrFail();
        $this->giveDonor($this->project);
        // Une deuxième FOSA du même projet : elle ne doit jamais changer.
        $this->other = HealthFacility::create(['organization_id' => $this->project->organization_id, 'mission_id' => $this->facility->mission_id, 'code' => 'F2', 'name' => 'Autre FOSA', 'facility_type' => 'health_center', 'validation_status' => 'validated']);
        $this->other->projects()->attach($this->project);
        Site::create(['organization_id' => $this->project->organization_id, 'health_facility_id' => $this->other->id, 'code' => 'S2', 'name' => 'Autre pharmacie', 'site_type' => 'stock_and_dispensing']);
        $this->product = $this->scope()->allowed($this->project->organization, [$this->site->id])->orderBy('code')->firstOrFail();
    }

    private function person(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function scope(): SiteProductScope
    {
        return app(SiteProductScope::class);
    }

    /** Demande par le téléphone, avec ce compte. */
    private function phone(string $username, string $method, string $path, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->person($username)->createToken('essai')->plainTextToken)->json($method, "/api/v1/$path", $data);
    }

    /** Change la liste de la FOSA. */
    private function adjust(string $username, array $data, ?HealthFacility $facility = null): TestResponse
    {
        return $this->phone($username, 'PUT', "projects/{$this->project->id}/standard-list/facilities/".($facility ?? $this->facility)->id, $data);
    }

    /** Met des boîtes en stock dans la FOSA. */
    private function stock(float $quantity): Batch
    {
        $batch = Batch::create(['organization_id' => $this->project->organization_id, 'product_id' => $this->product->id, 'batch_number' => 'RESTE', 'expires_on' => now()->addYear(), 'unit_cost' => 5, 'currency' => 'XAF', 'status' => 'available']);
        app(StockLedgerService::class)->record($this->project->organization, $this->site, $batch, 'opening', $quantity, $this->person('fosa')->id);

        return $batch;
    }

    public function test_only_this_facility_loses_the_product(): void
    {
        $before = $this->scope()->allowed($this->project->organization, [$this->site->id])->count();
        $this->adjust('coord', ['remove' => [$this->product->id], 'reason' => 'Pas de médecin pour ce traitement'])->assertOk()
            ->assertJsonPath('facility.removed.0.product_id', $this->product->id)
            ->assertJsonPath('facility.removed.0.reason', 'Pas de médecin pour ce traitement');

        $this->assertSame($before - 1, $this->scope()->allowed($this->project->organization, [$this->site->id])->count());
        $otherSite = $this->other->sites()->value('id');
        $this->assertSame($before, $this->scope()->allowed($this->project->organization, [$otherSite])->count());
        $this->assertNull($this->scope()->entryRefusal($this->project->organization, $otherSite, $this->product->id));
        $this->assertSame(self::REFUSAL, $this->scope()->entryRefusal($this->project->organization, $this->site->id, $this->product->id));

        // Le Responsable FOSA et l'Admin Projet sont prévenus, une fois ; l'Agent non.
        foreach (['fosa' => 1, 'projet' => 1, 'agent' => 0, 'coord' => 0] as $username => $count) {
            $this->assertSame($count, $this->person($username)->notifications()->where('data->title', 'Liste standard d’une FOSA modifiée')->count(), $username);
        }
        $this->assertTrue(AuditLog::where('event', 'project_standard_list.facility_adjusted')->exists());

        // On le remet : tout redevient comme avant.
        $this->adjust('coord', ['restore' => [$this->product->id], 'reason' => 'Un médecin est arrivé'])->assertOk()->assertJsonCount(0, 'facility.removed');
        $this->assertSame($before, $this->scope()->allowed($this->project->organization, [$this->site->id])->count());
    }

    public function test_no_new_boxes_but_the_last_ones_can_be_given(): void
    {
        $batch = $this->stock(10);
        $this->adjust('coord', ['remove' => [$this->product->id], 'reason' => 'Pas de médecin'])->assertOk()
            ->assertJsonPath("facility.stock.{$this->product->id}", fn ($quantity) => (float) $quantity >= 10.0);
        $base = "organizations/{$this->project->organization_id}";

        // Réception et entrée de stock : refusées, avec la raison.
        $this->phone('fosa', 'POST', "$base/receipts", ['site_id' => $this->site->id, 'reference' => 'REC-1', 'received_on' => now()->toDateString(), 'items' => [[
            'product_id' => $this->product->id, 'batch_number' => 'NEUF', 'expires_on' => now()->addYear()->toDateString(), 'quantity_ordered' => 1, 'quantity_received' => 1, 'quantity_accepted' => 1,
        ]]])->assertUnprocessable()->assertJsonPath('errors', ['items' => [self::REFUSAL]]);
        $this->phone('fosa', 'POST', "$base/stocks/movements", ['site_id' => $this->site->id, 'product_id' => $this->product->id, 'batch_id' => $batch->id, 'movement_type' => 'other_in', 'quantity' => 1, 'reason' => 'Boîtes trouvées'])
            ->assertUnprocessable();
        $this->assertNotContains($this->product->id, array_column($this->phone('fosa', 'GET', "$base/receipts/options")->assertOk()->json('products'), 'id'));

        // Donner reste possible tant qu'il y a des boîtes…
        $offered = fn () => array_column($this->phone('agent', 'GET', "$base/dispensations/options")->assertOk()->json('products'), 'id');
        $this->assertContains($this->product->id, $offered());
        // …et plus après la dernière.
        \App\Models\StockBalance::where('site_id', $this->site->id)->where('product_id', $this->product->id)->update(['theoretical_quantity' => 0]);
        $this->assertNotContains($this->product->id, $offered());
    }

    public function test_only_the_coordination_changes_and_every_role_reads_its_part(): void
    {
        $change = ['remove' => [$this->product->id], 'reason' => 'Pas de médecin'];
        foreach (['projet', 'fosa', 'agent', 'coord.lecture', 'coord.tchad'] as $username) {
            $this->assertContains($this->adjust($username, $change)->status(), [403, 404], $username);
        }
        $this->assertSame(0, FacilityProductExclusion::count());
        $this->adjust('coord', $change)->assertOk();

        $list = "projects/{$this->project->id}/standard-list";
        $this->assertCount(1, $this->phone('fosa', 'GET', $list)->assertOk()->json('facilities'));
        $this->phone('agent', 'GET', $list)->assertOk()->assertJsonPath('facilities.0.removed.0.reason', 'Pas de médecin');
        $this->assertGreaterThanOrEqual(2, count($this->phone('projet', 'GET', $list)->assertOk()->json('facilities')));
    }

    public function test_wrong_requests_change_nothing(): void
    {
        $id = $this->product->id;
        $this->adjust('coord', ['remove' => [$id]])->assertUnprocessable();
        $this->adjust('coord', ['remove' => [$id], 'reason' => '12345'])->assertUnprocessable();
        $this->adjust('coord', ['reason' => 'Rien du tout'])->assertUnprocessable();
        $outside = Product::create(['organization_id' => $this->project->organization_id, 'code' => 'HORS', 'name' => 'Hors liste', 'product_type' => 'medicine']);
        $this->adjust('coord', ['remove' => [$outside->id], 'reason' => 'Pas de médecin'])->assertUnprocessable();
        // Une FOSA d'un autre projet est introuvable.
        $far = Site::with('healthFacility')->findOrFail(Site::whereHas('healthFacility', fn ($query) => $query->whereDoesntHave('projects', fn ($projects) => $projects->whereKey($this->project->id)))->value('id'))->healthFacility;
        $this->adjust('coord', ['remove' => [$id], 'reason' => 'Pas de médecin'], $far)->assertNotFound();
        $this->assertSame(0, FacilityProductExclusion::count());

        // La même demande deux fois : une seule ligne, un seul message.
        $this->adjust('coord', ['remove' => [$id], 'reason' => 'Pas de médecin'])->assertOk();
        $this->adjust('coord', ['remove' => [$id], 'reason' => 'Pas de médecin'])->assertOk();
        $this->assertSame(1, FacilityProductExclusion::count());
        $this->assertSame(1, $this->person('fosa')->notifications()->where('data->title', 'Liste standard d’une FOSA modifiée')->count());
    }

    /** Une nouvelle version de la liste du projet garde le choix fait pour la FOSA. */
    public function test_the_choice_survives_a_new_project_list(): void
    {
        $this->adjust('coord', ['remove' => [$this->product->id], 'reason' => 'Pas de médecin'])->assertOk();
        $list = \App\Models\StandardList::where('scope_type', 'project')->where('scope_id', $this->project->id)->firstOrFail();
        $old = $list->versions()->where('status', 'published')->firstOrFail();
        $new = $list->versions()->create(['version_number' => $old->version_number + 1, 'status' => 'published']);
        $new->products()->sync($old->products()->pluck('products.id'));
        $old->update(['status' => 'superseded']);
        $this->assertFalse($this->scope()->allowed($this->project->organization, [$this->site->id])->whereKey($this->product->id)->exists());
    }

    public function test_the_site_shows_and_saves_the_choice(): void
    {
        $list = route('projects.standard-list.show', $this->project);
        $page = route('projects.standard-list.facility', [$this->project, $this->facility->id]);
        $this->actingAs($this->person('coord'))->get($list)->assertOk()->assertSee('Par FOSA')->assertSee('Autre FOSA');
        $this->get($page)->assertOk()->assertSee($this->product->name)->assertSee('Articles à retirer');
        $this->put($page, ['remove' => [$this->product->id], 'reason' => 'Pas de médecin ici'])->assertRedirect($page)->assertSessionHas('status');
        $this->get($page)->assertSee('Pas de médecin ici');

        // L'Admin Projet regarde, sans bouton.
        $this->flushSession()->actingAs($this->person('projet'))->get($page)->assertOk()->assertSee('Pas de médecin ici')->assertDontSee('name="reason"', false);
        $this->put($page, ['restore' => [$this->product->id], 'reason' => 'Je le remets'])->assertForbidden();
        // La FOSA lit son article retiré dans sa liste ; la page de réglage n'est pas pour elle.
        $this->flushSession()->actingAs($this->person('fosa'))->get($list)->assertOk()->assertSee('Articles retirés pour cette FOSA')->assertSee('Pas de médecin ici')->assertDontSee('Autre FOSA');
        $this->assertContains($this->get($page)->status(), [403, 404]);
    }
}
