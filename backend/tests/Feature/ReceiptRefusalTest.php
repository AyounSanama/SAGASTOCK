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
use App\Models\StockMovement;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Lot E5 (25/12/2026) : refuser une entrée en stock, sur le site et par l'API. */
class ReceiptRefusalTest extends TestCase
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

    /** L'adresse des réceptions, pour l'API. */
    private function api(Receipt $receipt, string $action): string
    {
        return "/api/v1/organizations/{$this->organization->id}/receipts/{$receipt->id}/$action";
    }

    public function test_the_phone_refuses_a_draft_and_the_stock_does_not_move(): void
    {
        [, , $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $chief = $this->user('site_admin', 'site', $site->id);
        $agent = $this->user('site_user', 'site', $site->id);
        [, , $elsewhere] = $this->place('B');
        $stranger = $this->user('site_user', 'site', $elsewhere->id);
        $receipt = $this->receipt($site, $author, 10, 'REC-1');

        // Sans vrai motif : refusé par le serveur, et la réception reste un brouillon.
        Sanctum::actingAs($chief);
        foreach ([[], ['reason' => 'non'], ['reason' => '12345']] as $bad) {
            $this->postJson($this->api($receipt, 'refuse'), $bad)->assertUnprocessable()->assertJsonValidationErrors('reason');
        }
        $this->assertSame('draft', $receipt->fresh()->status);

        $this->postJson($this->api($receipt, 'refuse'), ['reason' => 'Cartons mouillés'])->assertOk()
            ->assertJsonPath('receipt.status', 'refused')
            ->assertJsonPath('receipt.refusal_reason', 'Cartons mouillés')
            ->assertJsonPath('receipt.refuser.name', $chief->name);
        $this->assertSame(0, StockMovement::count());
        $this->assertNotNull($receipt->fresh()->refused_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'receipt.refused', 'auditable_id' => $receipt->id, 'user_id' => $chief->id]);
        // La personne qui l'a saisie et les Agents de la FOSA sont prévenus. Jamais une autre FOSA, et jamais de « nouveau produit ».
        $this->assertSame($this->bell($author), $this->bell($agent));
        $this->assertSame([], $this->bell($stranger));
        $this->assertSame(['Réception refusée | La réception REC-1 a été refusée. Ouvrez-la pour lire le motif. | /receipts'], $this->bell($author));
        $this->assertSame([], $this->bell($chief));

        // La liste du téléphone garde la réception, avec le nom et le motif.
        $this->getJson("/api/v1/organizations/{$this->organization->id}/receipts")->assertOk()
            ->assertJsonPath('data.0.status', 'refused')->assertJsonPath('data.0.refuser.name', $chief->name)
            ->assertJsonMissingPath('data.0.refuser.email');
    }

    public function test_only_one_answer_counts(): void
    {
        [, , $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $refused = $this->receipt($site, $author, 10, 'REC-1');
        $validated = $this->receipt($site, $author, 10, 'REC-2');
        $stale = Receipt::find($validated->id);
        Sanctum::actingAs($author);

        $this->postJson($this->api($refused, 'refuse'), ['reason' => 'Mauvaise livraison'])->assertOk();
        $this->postJson($this->api($refused, 'refuse'), ['reason' => 'Mauvaise livraison'])->assertUnprocessable()
            ->assertJsonPath('message', 'Cette réception a déjà été refusée.');
        $this->postJson($this->api($refused, 'validate'))->assertUnprocessable()->assertJsonPath('message', 'Cette réception a déjà été refusée.');
        $this->assertSame(0, StockMovement::count());

        $this->postJson($this->api($validated, 'validate'))->assertOk();
        $this->postJson($this->api($validated, 'refuse'), ['reason' => 'Trop tard'])->assertUnprocessable()
            ->assertJsonPath('message', 'Cette réception a déjà été validée.');
        $this->postJson($this->api($validated, 'validate'))->assertUnprocessable();
        $this->assertSame(1, StockMovement::count());

        // Deux clics au même instant : la deuxième copie croit encore que c'est un brouillon.
        $this->assertSame('draft', $stale->status);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $stale->leaveDraft(['status' => 'refused']);
    }

    public function test_only_the_facility_admin_of_this_place_can_refuse(): void
    {
        [$mission, $project, $site] = $this->place('A');
        [, , $otherSite] = $this->place('B');
        $author = $this->user('site_admin', 'site', $site->id);
        $receipt = $this->receipt($site, $author, 10, 'REC-1');
        $url = "/organizations/{$this->organization->id}/receipts/{$receipt->id}/refuse";
        $people = [
            [$this->user('site_admin', 'site', $otherSite->id), 404],
            [$this->user('site_user', 'site', $site->id), 403],
            [$this->user('project_admin', 'project', $project->id), 403],
            [$this->user('coordination_admin', 'mission', $mission->id), 403],
        ];
        $this->postJson($this->api($receipt, 'refuse'), ['reason' => 'Cartons mouillés'])->assertUnauthorized();
        foreach ($people as [$person, $code]) {
            Sanctum::actingAs($person);
            $this->postJson($this->api($receipt, 'refuse'), ['reason' => 'Cartons mouillés'])->assertStatus($code);
            $this->actingAs($person, 'web')->post($url, ['reason' => 'Cartons mouillés'])->assertStatus($code);
        }
        $this->assertSame('draft', $receipt->fresh()->status);
    }

    public function test_the_site_refuses_and_shows_who_when_and_why(): void
    {
        [, , $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $agent = $this->user('site_user', 'site', $site->id);
        $receipt = $this->receipt($site, $author, 10, 'REC-1');
        $list = "/organizations/{$this->organization->id}/receipts";
        $refuse = "$list/{$receipt->id}/refuse";

        // Le bouton est là pour l'Admin FOSA, sur la liste et sur le rapport ; pas pour l'Agent.
        $this->actingAs($author)->get($list)->assertOk()->assertSee($refuse);
        $this->get("$list/{$receipt->id}")->assertOk()->assertSee($refuse);
        $this->actingAs($agent)->get($list)->assertOk()->assertDontSee($refuse);

        $this->actingAs($author)->from($list)->post($refuse, ['reason' => ''])->assertRedirect($list)->assertSessionHasErrors('reason');
        $this->get($list)->assertSee('La réception n’a pas été refusée.');
        $this->from($list)->post($refuse, ['reason' => 'Cartons <b>mouillés</b>'])->assertRedirect($list)->assertSessionHas('status');

        // Tout le monde dans la FOSA lit la réponse. Les boutons ont disparu.
        $this->actingAs($agent)->get("$list?status=refused")->assertOk()->assertSee('Refusée par '.$author->name)
            ->assertSee('mouillés')->assertDontSee('<b>mouillés</b>', false);
        $this->actingAs($author)->get($list)->assertDontSee($refuse)->assertDontSee("$list/{$receipt->id}/validate");
        $this->from($list)->post("$list/{$receipt->id}/validate")->assertRedirect($list)->assertSessionHasErrors('receipt');
        $this->assertSame(0, StockMovement::count());

        // Le rapport : rien n'est accepté, tout est refusé.
        $report = $this->get("$list/{$receipt->id}")->assertOk()->viewData('report');
        $this->assertSame('Refusée', $report['facts']['État']);
        $this->assertStringStartsWith($author->name, $report['facts']['Refusée par']);
        $this->assertStringContainsString('mouillés', $report['facts']['Motif du refus']);
        $this->assertEquals([10, 10, 0, 10], array_column(array_slice($report['summary'], 0, 4), 'value'));
    }

    public function test_a_refusal_is_allowed_while_the_stock_is_frozen(): void
    {
        [, , $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $receipt = $this->receipt($site, $author, 10, 'REC-1');
        \App\Models\Inventory::create(['organization_id' => $this->organization->id, 'site_id' => $site->id, 'reference' => 'INV-1', 'inventory_type' => 'monthly', 'period_date' => today(), 'status' => 'submitted', 'created_by' => $author->id]);
        Sanctum::actingAs($author);

        // Valider est bloqué, et la réception reste bien un brouillon.
        $this->postJson($this->api($receipt, 'validate'))->assertStatus(423);
        $this->assertSame('draft', $receipt->fresh()->status);
        $this->postJson($this->api($receipt, 'refuse'), ['reason' => 'Cartons mouillés'])->assertOk();
    }

    public function test_a_refused_receipt_is_worth_nothing_in_the_period_report(): void
    {
        [, , $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $receipt = $this->receipt($site, $author, 10, 'REC-1');
        $receipt->items()->update(['unit_cost' => 100]);
        Sanctum::actingAs($author);
        $url = "/api/v1/organizations/{$this->organization->id}/reports?type=receipts&period=month";
        $value = fn (): array => collect(data_get($this->getJson($url)->assertOk()->json(), 'summary') ?? data_get($this->getJson($url)->json(), 'data.summary'))->pluck('value', 'label')->all();
        $this->assertEquals(1000, $value()['Valeur acceptée']);
        $this->postJson($this->api($receipt, 'refuse'), ['reason' => 'Cartons mouillés'])->assertOk();
        $this->assertEquals(0, $value()['Valeur acceptée']);
        $this->assertEquals(1, $value()['Refusées']);
    }

    /** Refusée pour une mauvaise date : on corrige la date du lot, puis on ressaisit la réception. */
    public function test_a_wrong_expiry_can_be_corrected_after_a_refusal(): void
    {
        [, , $site] = $this->place('A');
        $author = $this->user('site_admin', 'site', $site->id);
        $receipt = $this->receipt($site, $author, 10, 'REC-1');
        $batch = $receipt->items->first()->batch;
        $base = "/api/v1/organizations/{$this->organization->id}";
        Sanctum::actingAs($author);
        $this->postJson($this->api($receipt, 'refuse'), ['reason' => 'Mauvaise date'])->assertOk();
        $this->putJson("$base/catalog/batches/{$batch->id}", ['product_id' => $batch->product_id, 'batch_number' => 'L-1', 'expires_on' => now()->addYears(2)->toDateString(), 'status' => 'available'])->assertOk();
        $this->assertSame(now()->addYears(2)->toDateString(), $batch->fresh()->expires_on->toDateString());
    }
}
