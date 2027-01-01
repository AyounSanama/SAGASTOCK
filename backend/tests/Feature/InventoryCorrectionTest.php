<?php

namespace Tests\Feature;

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
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Un inventaire refusé se corrige : on ne recompte que ce qui est faux. */
class InventoryCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Site $site;

    private User $chief;

    private User $admin;

    private Product $product;

    /** Une FOSA avec trois lots de 10 boîtes. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG']);
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'M', 'name' => 'Coordination']);
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'P', 'name' => 'Projet']);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'CSI', 'name' => 'CSI A', 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$project->id]);
        $this->site = app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
        $this->chief = $this->user('site_admin', 'site', $this->site->id);
        $this->admin = $this->user('project_admin', 'project', $project->id);
        $this->product = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine']);
        foreach (['A', 'B', 'C'] as $name) {
            $this->move($this->batch($name), 'opening', 10);
        }
    }

    private function user(string $role, string $type, string $id): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $type, 'scope_id' => $id]);

        return $user;
    }

    private function batch(string $name): Batch
    {
        return Batch::firstOrCreate(['organization_id' => $this->organization->id, 'product_id' => $this->product->id, 'batch_number' => $name], ['expires_on' => now()->addYear(), 'unit_cost' => 100, 'status' => 'available']);
    }

    /** Une entrée ou une sortie. */
    private function move(Batch $batch, string $type, float $quantity): void
    {
        app(StockLedgerService::class)->record($this->organization, $this->site, $batch, $type, $quantity, $this->chief->id, ['reason' => 'Essai du test']);
    }

    /** Parle à l'API au nom d'une personne. */
    private function api(User $user, string $method, string $path, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('essai')->plainTextToken)->json($method, "/api/v1/organizations/{$this->organization->id}/inventories$path", $data);
    }

    /** Un inventaire compté (A : 8, B : 10, C : 10), envoyé puis refusé. */
    private function refused(): Inventory
    {
        $id = $this->api($this->chief, 'POST', '', ['site_id' => $this->site->id, 'reference' => 'INV-1', 'inventory_type' => 'monthly', 'period_date' => today()->toDateString()])->assertCreated()->json('inventory.id');
        $lines = $this->api($this->chief, 'POST', "/$id/start")->assertOk()->json('inventory.lines');
        $this->enter(Inventory::find($id), ['A' => 8], $lines)->assertOk();
        $this->api($this->chief, 'POST', "/$id/submit")->assertOk();
        $this->api($this->admin, 'POST', "/$id/validate", ['decision' => 'reject', 'rejection_reason' => 'Recomptez le lot A'])->assertOk();

        return Inventory::findOrFail($id);
    }

    /** Envoie un comptage : 10 partout, sauf ce qui est donné. */
    private function enter(Inventory $inventory, array $counted, ?array $lines = null, array $more = [])
    {
        $lines ??= $inventory->lines()->with('batch')->get()->toArray();

        return $this->api($this->chief, 'PUT', "/{$inventory->id}/count", ['lines' => array_map(fn (array $line) => [
            'id' => $line['id'], 'physical_quantity' => $counted[$line['batch']['batch_number']] ?? 10, 'justification' => 'Deux boîtes abîmées', ...$more,
        ], $lines)]);
    }

    /** Les quantités comptées, lot par lot. */
    private function counted(Inventory $inventory): array
    {
        return $inventory->lines()->with('batch')->get()->mapWithKeys(fn ($line) => [$line->batch->batch_number => $line->physical_quantity === null ? null : (float) $line->physical_quantity])->sortKeys()->all();
    }

    public function test_the_count_comes_back_and_only_the_error_is_changed(): void
    {
        $inventory = $this->refused();
        $this->api($this->chief, 'POST', "/{$inventory->id}/reopen")->assertOk()->assertJsonPath('inventory.status', 'counting')
            ->assertJsonPath('inventory.refusals.0.reason', 'Recomptez le lot A')->assertJsonPath('inventory.refusals.0.refuser.name', $this->admin->name)
            ->assertJsonMissingPath('inventory.refusals.0.refuser.email');
        $this->assertSame(['A' => 8.0, 'B' => 10.0, 'C' => 10.0], $this->counted($inventory));
        $this->assertDatabaseHas('audit_logs', ['event' => 'inventory.reopened', 'user_id' => $this->chief->id]);
        // Le stock est de nouveau gelé.
        try {
            $this->move($this->batch('B'), 'issue', 1);
            $this->fail('Le stock devait être gelé.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $frozen) {
            $this->assertSame(423, $frozen->getStatusCode());
        }

        // Une seule ligne corrigée, puis renvoyée et validée.
        $line = $inventory->lines()->whereHas('batch', fn ($batch) => $batch->where('batch_number', 'A'))->first();
        $this->api($this->chief, 'PUT', "/{$inventory->id}/count", ['lines' => [['id' => $line->id, 'physical_quantity' => 9, 'justification' => 'Une boîte abîmée']]])->assertOk();
        $this->api($this->chief, 'POST', "/{$inventory->id}/submit")->assertOk()->assertJsonPath('inventory.rejection_reason', null);
        $this->assertStringContainsString('a corrigé l’inventaire INV-1', $this->admin->notifications()->latest()->pluck('data')->toJson(JSON_UNESCAPED_UNICODE));
        $this->api($this->admin, 'POST', "/{$inventory->id}/validate", ['decision' => 'approve'])->assertOk();
        $this->assertEquals(9, StockBalance::where('batch_id', $this->batch('A')->id)->value('theoretical_quantity'));
        // L'ancien comptage n'a pas changé.
        $this->assertEquals(8, collect($inventory->refusals()->sole()->lines)->firstWhere('batch', $this->batch('A')->fullName())['physical']);
    }

    public function test_only_the_lots_that_moved_are_counted_again(): void
    {
        $inventory = $this->refused();
        // Après le refus, on a servi du lot B, reçu un lot D, et fini puis archivé le lot C.
        $this->move($this->batch('B'), 'issue', 3);
        $this->move($this->batch('D'), 'opening', 5);
        $this->move($this->batch('C'), 'issue', 10);
        $this->batch('C')->delete();
        $this->api($this->chief, 'POST', "/{$inventory->id}/reopen")->assertOk();
        $this->assertSame(['A' => 8.0, 'B' => null, 'D' => null], $this->counted($inventory));
        $this->assertSame(['B', 'D'], $inventory->lines()->with('batch')->where('needs_recount', true)->get()->pluck('batch.batch_number')->sort()->values()->all());
        // Impossible d'envoyer sans les recompter.
        $this->api($this->chief, 'POST', "/{$inventory->id}/submit")->assertUnprocessable();
        $this->enter($inventory, ['A' => 8, 'B' => 7, 'D' => 5])->assertOk();
        $this->assertFalse($inventory->lines()->where('needs_recount', true)->exists());
        $this->api($this->chief, 'POST', "/{$inventory->id}/submit")->assertOk();
        $this->assertCount(3, $inventory->refusals()->sole()->lines);
    }

    /** Compté sans Internet sur un vieux chiffre : le lot reste à recompter, rien n'est faussé. */
    public function test_a_count_made_on_an_old_number_is_not_kept(): void
    {
        $inventory = $this->refused();
        $this->move($this->batch('B'), 'issue', 3);
        $this->api($this->chief, 'POST', "/{$inventory->id}/reopen")->assertOk();
        $this->enter($inventory, ['A' => 9], null, ['theoretical_seen' => '10.0000'])->assertOk();
        $this->assertSame(['A' => 9.0, 'B' => null, 'C' => 10.0], $this->counted($inventory));
    }

    public function test_it_can_be_refused_twice_and_both_stay_readable(): void
    {
        $inventory = $this->refused();
        $this->api($this->chief, 'POST', "/{$inventory->id}/reopen")->assertOk();
        $this->api($this->chief, 'POST', "/{$inventory->id}/submit")->assertOk();
        $this->travel(1)->minutes();
        $this->api($this->admin, 'POST', "/{$inventory->id}/validate", ['decision' => 'reject', 'rejection_reason' => 'Toujours faux'])->assertOk();
        $this->api($this->chief, 'POST', "/{$inventory->id}/reopen")->assertOk();
        $this->assertSame(['Toujours faux', 'Recomptez le lot A'], $inventory->refusals()->pluck('reason')->all());
    }

    public function test_who_can_reopen_and_when(): void
    {
        $inventory = $this->refused();
        foreach ([$this->user('site_user', 'site', $this->site->id), $this->admin] as $user) {
            $this->assertContains($this->api($user, 'POST', "/{$inventory->id}/reopen")->status(), [403, 404]);
        }
        $buttons = fn () => collect($this->api($this->chief, 'GET', '')->assertOk()->json('data'))->pluck('can_correct', 'reference')->all();
        $this->assertSame(['INV-1' => true], $buttons());
        $this->travel(1)->minutes();
        // Un autre inventaire est ouvert : on termine celui-là d'abord.
        $new = $this->api($this->chief, 'POST', '', ['site_id' => $this->site->id, 'reference' => 'INV-2', 'inventory_type' => 'monthly', 'period_date' => today()->toDateString()])->json('inventory.id');
        $this->api($this->chief, 'POST', "/{$inventory->id}/reopen")->assertUnprocessable();
        $this->assertSame(['INV-1' => false, 'INV-2' => false], collect($buttons())->sortKeys()->all());
        // Il a été validé : l'ancien est dépassé.
        $this->travel(1)->minutes();
        $this->api($this->chief, 'POST', "/$new/start")->assertOk();
        $this->enter(Inventory::find($new), [])->assertOk();
        $this->api($this->chief, 'POST', "/$new/submit")->assertOk();
        $this->api($this->admin, 'POST', "/$new/validate", ['decision' => 'approve'])->assertOk();
        $this->api($this->chief, 'POST', "/{$inventory->id}/reopen")->assertUnprocessable()->assertJsonPath('message', 'Il y a un inventaire plus récent sur ce site. Celui-ci ne se corrige plus.');
        $this->api($this->chief, 'POST', "/$new/reopen")->assertUnprocessable();
        $this->assertSame('rejected', $inventory->fresh()->status);
        $this->assertSame(0, $inventory->refusals()->count());
    }

    public function test_the_site_offers_the_correction_to_the_facility_only(): void
    {
        $inventory = $this->refused();
        $url = route('organizations.inventories.reopen', [$this->organization, $inventory]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'web')->get('/inventories')->assertOk()->assertDontSee($url, false);
        $this->flushSession();
        $this->actingAs($this->chief, 'web')->get('/inventories')->assertOk()->assertSee($url, false)->assertSee('Recomptez le lot A');
        $this->move($this->batch('B'), 'issue', 3);
        $this->from('/inventories')->post($url)->assertRedirect('/inventories')->assertSessionHas('status', fn ($text) => str_contains($text, 'À recompter'));
        $this->get('/inventories')->assertOk()->assertSee('À recompter')->assertSee('Motif du refus')->assertSee('Comptages refusés (1)');
    }
}
