<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Country;
use App\Models\Dispensation;
use App\Models\DispensationItem;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Product;
use App\Models\Project;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockOrigin;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use App\Services\StockAnalysisService;
use App\Services\StockLedgerService;
use App\Services\StockOriginService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Lot A6 : l'origine « ONG / Bailleur » de chaque boîte qui entre.
 * Règles acceptées par le porteur le 25/12/2026.
 */
class StockOriginTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    private Project $project;

    private HealthFacility $facility;

    private Site $site;

    private Product $product;

    private User $admin;

    private string $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-12-22 12:00:00');
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG Essai']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->value('id'), 'code' => 'M', 'name' => 'Coordination', 'is_active' => true]);
        $this->project = $this->project('P1');
        $this->giveDonor($this->project);
        $this->facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'F', 'name' => 'CSI Un', 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $this->facility->projects()->sync([$this->project->id]);
        $this->site = app(HealthFacilityConfigurationService::class)->ensurePrimarySite($this->facility);
        $this->product = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine']);
        $this->admin = $this->user('site_admin', 'site', $this->site->id);
        $this->api = "/api/v1/organizations/{$this->organization->id}";
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function project(string $code, array $more = []): Project
    {
        return Project::create([...['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => $code, 'name' => "Projet $code"], ...$more]);
    }

    private function user(string $role, string $type, ?string $id): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $type, 'scope_id' => $id]);

        return $user;
    }

    /** Ajoute un deuxième projet, avec son bailleur, à la FOSA. */
    private function secondProject(?string $donor = 'UNICEF', array $more = []): Project
    {
        $project = $this->project('P2', $more);
        if ($donor) {
            $this->giveDonor($project, $donor);
        }
        $this->facility->projects()->syncWithoutDetaching([$project->id]);

        return $project;
    }

    /** L'identifiant d'une origine de la FOSA, trouvée par son nom. */
    private function origin(string $label): string
    {
        return app(StockOriginService::class)->forSites([$this->site->id])[$this->site->id]['origins']->firstWhere('label', $label)->id;
    }

    /** Une entrée envoyée par le téléphone, avec un nouveau lot. */
    private function enter(array $more = [])
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson("{$this->api}/stocks/movements", [...[
            'site_id' => $this->site->id, 'product_id' => $this->product->id, 'batch_id' => 'new', 'new_batch_number' => 'L-1',
            'new_batch_expires_on' => '2028-06-30', 'movement_type' => 'receipt', 'quantity' => 10,
        ], ...$more]);
    }

    private function receipt(array $more = [], array $item = []): array
    {
        return [...[
            'site_id' => $this->site->id, 'reference' => 'REC-1', 'received_on' => '2026-12-22',
            'items' => [[...['product_id' => $this->product->id, 'batch_number' => 'L-1', 'expires_on' => '2028-06-30', 'quantity_ordered' => 10, 'quantity_received' => 10, 'quantity_accepted' => 10], ...$item]],
        ], ...$more];
    }

    /** Règle 1 : l'ONG est la mise en œuvre du projet, sinon l'organisation. */
    public function test_the_ngo_is_the_implementing_partner_or_the_organization(): void
    {
        $this->assertNotEmpty($this->origin('ONG Essai / NGOSSO'));
        $this->project->update(['implementing_partner' => '  Santé   pour tous ']);
        $this->assertNotEmpty($this->origin('Santé pour tous / NGOSSO'));
    }

    /** Une seule origine : le serveur la met seul. Une vieille entrée du téléphone marche donc toujours. */
    public function test_one_origin_is_filled_alone(): void
    {
        $this->enter()->assertCreated()->assertJsonPath('movement.batch.stock_origin.label', 'ONG Essai / NGOSSO');
        $this->assertSame($this->origin('ONG Essai / NGOSSO'), Batch::sole()->origin_id);
        $this->assertSame(1, StockOrigin::count());
    }

    /** Règle 2 : le même numéro donné par deux bailleurs fait deux lignes. */
    public function test_the_same_number_from_two_donors_makes_two_lines(): void
    {
        $this->secondProject();
        // Deux origines possibles : il faut choisir.
        $this->enter()->assertUnprocessable()->assertJsonPath('errors.origin_id.0', 'Choisissez l’origine (ONG/Bailleur) de ces boîtes.');
        $this->enter(['origin_id' => $this->origin('ONG Essai / NGOSSO')])->assertCreated();
        // L'autre bailleur a sa propre date de péremption : c'est un autre lot.
        $this->enter(['origin_id' => $this->origin('ONG Essai / UNICEF'), 'quantity' => 4, 'new_batch_expires_on' => '2027-06-30'])->assertCreated();
        // Encore le premier bailleur : on ajoute à sa ligne.
        $this->enter(['origin_id' => $this->origin('ONG Essai / NGOSSO'), 'quantity' => 5])->assertCreated();

        $this->assertSame(2, Batch::where('batch_number', 'L-1')->count());
        $lines = StockBalance::with('batch')->get()->mapWithKeys(fn ($b) => [$b->batch->stockOrigin->label => (float) $b->theoretical_quantity])->sortKeys()->all();
        $this->assertSame(['ONG Essai / NGOSSO' => 15.0, 'ONG Essai / UNICEF' => 4.0], $lines);

        // Une sortie d'une ligne ne touche pas l'autre.
        $second = Batch::where('origin_id', $this->origin('ONG Essai / UNICEF'))->sole();
        $this->enter(['batch_id' => $second->id, 'movement_type' => 'loss', 'reason' => 'Boîtes cassées', 'quantity' => 1])->assertCreated();
        $this->assertSame([3.0, 15.0], StockBalance::pluck('theoretical_quantity')->map(fn ($q) => (float) $q)->sort()->values()->all());
        // La page du stock montre les deux origines.
        $this->actingAs($this->admin)->get(route('organizations.stocks.index', $this->organization))->assertOk()
            ->assertSee('ONG Essai / NGOSSO')->assertSee('L-1 (ONG Essai / UNICEF)');
    }

    /** Règle 3 : un projet sans bailleur ne peut rien recevoir, sur le site et le téléphone. */
    public function test_a_project_without_donor_is_refused(): void
    {
        $this->project->donors()->detach();
        $message = StockOriginService::MISSING_DONOR;
        $this->enter()->assertUnprocessable()->assertJsonPath('errors.origin_id.0', $message);
        $this->postJson("{$this->api}/receipts", $this->receipt())->assertUnprocessable()->assertJsonPath('errors.origin_id.0', $message);
        $this->postJson("{$this->api}/catalog/batches", ['product_id' => $this->product->id, 'batch_number' => 'X', 'expires_on' => '2028-01-01', 'status' => 'available'])
            ->assertUnprocessable()->assertJsonPath('errors.origin_id.0', $message);
        $this->getJson("{$this->api}/stocks/options")->assertOk()->assertJsonPath("origins.{$this->site->id}.problem", $message)->assertJsonPath("origins.{$this->site->id}.origins", []);
        $this->actingAs($this->admin)->post(route('organizations.receipts.store', $this->organization), $this->receipt())->assertSessionHasErrors(['origin_id' => $message]);
        // Rien n'est resté à moitié écrit.
        $this->assertSame([0, 0, 0, 0], [Batch::count(), Receipt::count(), StockBalance::count(), StockOrigin::count()]);
    }

    public function test_a_national_program_uses_the_ministry(): void
    {
        $this->project->donors()->detach();
        $this->project->update(['type' => 'national_program']);
        $first = $this->origin('ONG Essai / Ministère de la Santé');
        $this->enter()->assertCreated()->assertJsonPath('movement.batch.stock_origin.id', $first);
    }

    /** Un des deux projets n'a pas de bailleur : on ne choisit pas à la place de la personne. */
    public function test_nothing_is_guessed_when_a_donor_is_missing(): void
    {
        $this->secondProject(null);
        $this->enter()->assertUnprocessable()->assertJsonValidationErrors('origin_id');
        $this->enter(['origin_id' => $this->origin('ONG Essai / NGOSSO')])->assertCreated();
    }

    /** Un projet arrêté n'est plus proposé. */
    public function test_a_closed_project_is_not_offered(): void
    {
        $this->secondProject()->update(['status' => 'closed']);
        $this->enter()->assertCreated()->assertJsonPath('movement.batch.stock_origin.label', 'ONG Essai / NGOSSO');
    }

    public function test_an_origin_of_another_project_is_refused(): void
    {
        $other = $this->project('P9');
        $this->giveDonor($other, 'AUTRE');
        $stranger = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'G', 'name' => 'CSI Deux', 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $stranger->projects()->sync([$other->id]);
        $site = app(HealthFacilityConfigurationService::class)->ensurePrimarySite($stranger);
        $foreign = app(StockOriginService::class)->choose($site->id, null);

        $this->enter(['origin_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('origin_id');
        // Un lot de l'autre bailleur, jamais venu ici, ne peut pas entrer.
        $lot = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $this->product->id, 'batch_number' => 'G-1', 'expires_on' => '2028-01-01', 'status' => 'available', 'origin_id' => $foreign->id]);
        $this->enter(['batch_id' => $lot->id])->assertUnprocessable()->assertJsonValidationErrors('batch_id');
        // Venu par un transfert, il peut être corrigé ici.
        app(StockLedgerService::class)->record($this->organization, $this->site, $lot, 'transfer_in', 5, null);
        $this->enter(['batch_id' => $lot->id, 'movement_type' => 'adjustment_in', 'reason' => 'Boîte retrouvée', 'quantity' => 1])->assertCreated();
    }

    /** La réception : l'origine choisie vaut pour toutes ses lignes, sur le site et le téléphone. */
    public function test_a_receipt_keeps_its_origin(): void
    {
        $this->secondProject();
        $unicef = $this->origin('ONG Essai / UNICEF');
        Sanctum::actingAs($this->admin);
        $this->getJson("{$this->api}/receipts/options")->assertOk()->assertJsonCount(2, "origins.{$this->site->id}.origins")->assertJsonPath("origins.{$this->site->id}.default", null);
        $this->postJson("{$this->api}/receipts", $this->receipt())->assertUnprocessable()->assertJsonValidationErrors('origin_id');
        $id = $this->postJson("{$this->api}/receipts", $this->receipt(['origin_id' => $unicef]))->assertCreated()->json('receipt.id');
        $this->postJson("{$this->api}/receipts/{$id}/validate")->assertOk();
        $this->getJson("{$this->api}/receipts")->assertOk()->assertJsonPath('data.0.items.0.batch.stock_origin.label', 'ONG Essai / UNICEF');

        $this->actingAs($this->admin)->get(route('organizations.receipts.index', $this->organization))->assertOk()->assertSee('Origine (ONG/Bailleur) *')->assertSee('ONG Essai / UNICEF');
        $this->post(route('organizations.receipts.store', $this->organization), $this->receipt(['reference' => 'REC-2', 'origin_id' => $this->origin('ONG Essai / NGOSSO')]))->assertSessionHasNoErrors();
        $this->assertSame(2, Batch::where('batch_number', 'L-1')->count());
        $this->get(route('organizations.receipts.show', [$this->organization, $id]))->assertOk()->assertSee('ONG Essai / UNICEF');
    }

    /** « Gérer les lots » : l'origine est obligatoire, et corriger une fiche ne la perd pas. */
    public function test_the_lot_sheet_keeps_the_origin(): void
    {
        $this->secondProject();
        [$ngosso, $unicef] = [$this->origin('ONG Essai / NGOSSO'), $this->origin('ONG Essai / UNICEF')];
        $sheet = ['product_id' => $this->product->id, 'batch_number' => 'L-1', 'expires_on' => '2028-01-01', 'status' => 'available'];
        Sanctum::actingAs($this->admin);
        $url = "{$this->api}/catalog/batches";
        $this->getJson("{$this->api}/catalog/batch-origins")->assertOk()->assertJsonCount(2, 'origins');
        $this->postJson($url, $sheet)->assertUnprocessable()->assertJsonValidationErrors('origin_id');
        $id = $this->postJson($url, [...$sheet, 'origin_id' => $ngosso])->assertCreated()->json('batch.id');
        $this->postJson($url, [...$sheet, 'origin_id' => $ngosso])->assertUnprocessable()->assertJsonValidationErrors('batch_number');
        $this->postJson($url, [...$sheet, 'origin_id' => $unicef])->assertCreated();
        // Une ancienne version du téléphone n'envoie pas l'origine : elle reste.
        $this->putJson("$url/$id", [...$sheet, 'unit_cost' => 5])->assertOk()->assertJsonPath('batch.origin_id', $ngosso);
        // Les deux fiches ne peuvent pas devenir la même.
        $this->putJson("$url/$id", [...$sheet, 'origin_id' => $unicef])->assertUnprocessable()->assertJsonValidationErrors('batch_number');
        $this->actingAs($this->admin)->get(route('organizations.catalog.index', [$this->organization, 'section' => 'batches']))->assertOk()
            ->assertSee('Origine (ONG/Bailleur)')->assertSee('ONG Essai / UNICEF');
    }

    /** Un ancien lot sans origine reçoit la sienne à sa prochaine entrée. */
    public function test_an_old_lot_gets_its_origin(): void
    {
        $old = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $this->product->id, 'batch_number' => 'L-1', 'expires_on' => '2028-06-30', 'status' => 'available']);
        $this->enter()->assertCreated();
        $this->assertSame(1, Batch::count());
        $this->assertSame($this->origin('ONG Essai / NGOSSO'), $old->fresh()->origin_id);
    }

    /** La commande de mise à jour : une seule réponse possible, sinon le lot reste à compléter. */
    public function test_the_command_fills_old_lots(): void
    {
        $lot = fn (string $number) => Batch::create(['organization_id' => $this->organization->id, 'product_id' => $this->product->id, 'batch_number' => $number, 'expires_on' => '2028-06-30', 'status' => 'available']);
        [$used, $never] = [$lot('SERVI'), $lot('JAMAIS')];
        app(StockLedgerService::class)->record($this->organization, $this->site, $used, 'opening', 5, null);
        $this->artisan('pharmacare:origine-des-lots')->expectsOutput('Lots complétés : 1.')->expectsOutputToContain('lot JAMAIS')->assertSuccessful();
        $this->assertSame('ONG Essai / NGOSSO', $used->fresh()->stockOrigin->label);
        $this->assertNull($never->fresh()->origin_id);
        // La lancer deux fois ne change rien.
        $this->artisan('pharmacare:origine-des-lots')->expectsOutput('Lots complétés : 0.');
        // Deux origines possibles : on ne devine pas.
        $this->secondProject();
        $unknown = $lot('INCONNU');
        app(StockLedgerService::class)->record($this->organization, $this->site, $unknown, 'opening', 5, null);
        $this->artisan('pharmacare:origine-des-lots')->expectsOutputToContain('lot INCONNU');
        $this->assertNull($unknown->fresh()->origin_id);
    }

    public function test_a_renamed_donor_stays_the_same_origin(): void
    {
        $this->enter()->assertCreated();
        $this->project->donors()->first()->update(['name' => 'NGOSSO Cameroun']);
        $this->enter()->assertCreated()->assertJsonPath('movement.batch.stock_origin.label', 'ONG Essai / NGOSSO Cameroun');
        $this->assertSame([1, 1], [Batch::count(), StockOrigin::count()]);
    }

    /** Le filtre des analyses : chaque origine a ses chiffres, et leur somme donne le total. */
    public function test_the_analyses_can_show_one_origin(): void
    {
        $this->secondProject();
        [$ngosso, $unicef] = [$this->origin('ONG Essai / NGOSSO'), $this->origin('ONG Essai / UNICEF')];
        Carbon::setTestNow('2026-08-20 12:00:00');
        $this->enter(['origin_id' => $ngosso, 'quantity' => 300])->assertCreated();
        $this->enter(['origin_id' => $unicef, 'quantity' => 1000, 'new_batch_expires_on' => '2027-02-10'])->assertCreated();
        $this->give($ngosso, 300, '2026-10-10 12:00:00');
        $this->give($unicef, 600, '2026-11-10 12:00:00');
        Carbon::setTestNow('2026-12-22 12:00:00');

        $service = app(StockAnalysisService::class);
        $ids = collect([$this->site->id]);
        $row = fn (?string $origin) => collect($service->rows($ids, 3, $origin)->sole())->only(['average', 'stock', 'status'])->all();
        $this->assertSame(['average' => 300.0, 'stock' => 400.0, 'status' => 'ok'], $row(null));
        $this->assertSame(['average' => 100.0, 'stock' => 0.0, 'status' => 'stockout'], $row($ngosso));
        $this->assertSame(['average' => 200.0, 'stock' => 400.0, 'status' => 'ok'], $row($unicef));

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/stock-analysis')->assertOk()->assertJsonCount(2, 'data.origins')->assertJsonCount(1, 'data.products')
            ->assertJsonPath("data.products_by_origin.{$ngosso}.0.status", 'stockout')->assertJsonPath('data.lots.0.origin_id', $unicef);

        $page = fn (array $query, string $route = 'modules.analyses') => $this->actingAs($this->admin)->get(route($route, $query))->assertOk();
        $page([])->assertSee('Toutes les origines')->assertDontSee('Avec ce filtre, on compte');
        $page(['origin_id' => $ngosso])->assertSee('Avec ce filtre, on compte')->assertViewHas('stats', fn ($stats) => $stats['stockouts'] === 1);
        $page(['origin_id' => $unicef], 'modules.analyses.expiries')->assertViewHas('rows', fn ($rows) => $rows->total() === 1)->assertSee('ONG Essai / UNICEF');
        $page(['origin_id' => $ngosso], 'modules.analyses.expiries')->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
        // Une origine inventée : on montre tout.
        $page(['origin_id' => 'inconnue'])->assertViewHas('stats', fn ($stats) => $stats['stockouts'] === 0);
    }

    /** Une remise à un patient avec les boîtes d'une origine. */
    private function give(string $origin, float $quantity, string $at): void
    {
        Carbon::setTestNow($at);
        $lot = Batch::where('origin_id', $origin)->sole();
        $patient = Patient::firstOrCreate(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'code' => 'P-1'], ['first_name' => 'Fictif', 'last_name' => 'Patient', 'sex' => 'female', 'is_active' => true]);
        $dispensation = Dispensation::create(['organization_id' => $this->organization->id, 'patient_id' => $patient->id, 'site_id' => $this->site->id, 'reference' => "D-$at", 'dispensed_at' => $at, 'status' => 'validated', 'destination_type' => 'patient']);
        DispensationItem::create(['dispensation_id' => $dispensation->id, 'product_id' => $lot->product_id, 'batch_id' => $lot->id, 'quantity_requested' => $quantity, 'quantity' => $quantity, 'quantity_shortage' => 0, 'quantity_returned' => 0]);
        app(StockLedgerService::class)->record($this->organization, $this->site, $lot, 'issue', $quantity, null, ['reference_type' => 'dispensation', 'reference_id' => $dispensation->id]);
    }
}
