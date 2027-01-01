<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Dispensation;
use App\Models\Patient;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockHold;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\SiteProductScope;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Un patient rend des boîtes : bon état dans le stock, douteuses en quarantaine. */
class DispensationReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $chief;

    private Dispensation $dispensation;

    private Batch $batch;

    /** Un lot de 10 boîtes, dont 6 remises par l'Agent. */
    protected function setUp(): void
    {
        parent::setUp();
        putenv('SAGASTOCK_TEST_PASSWORD=Essai-Secret#2026');
        $_ENV['SAGASTOCK_TEST_PASSWORD'] = $_SERVER['SAGASTOCK_TEST_PASSWORD'] = 'Essai-Secret#2026';
        $this->seed(DatabaseSeeder::class);
        $this->seed(TestAccountsSeeder::class);
        User::query()->update(['must_change_password' => false]);
        [$this->agent, $this->chief] = [User::where('username', 'agent')->firstOrFail(), User::where('username', 'fosa')->firstOrFail()];
        $site = Site::with('healthFacility.organization')->findOrFail($this->agent->roles->first()->pivot->scope_id);
        $product = app(SiteProductScope::class)->allowed($site->healthFacility->organization, [$site->id])->firstOrFail();
        $this->batch = Batch::create(['organization_id' => $product->organization_id, 'product_id' => $product->id, 'batch_number' => 'RETOUR', 'expires_on' => now()->addYear(), 'unit_cost' => 5, 'currency' => 'XAF', 'status' => 'available']);
        $ledger = app(StockLedgerService::class);
        $ledger->record($site->healthFacility->organization, $site, $this->batch, 'opening', 10, $this->chief->id);
        $ledger->record($site->healthFacility->organization, $site, $this->batch, 'issue', 6, $this->agent->id);
        $patient = Patient::create(['organization_id' => $product->organization_id, 'site_id' => $site->id, 'code' => 'P-ESSAI', 'first_name' => 'Patient', 'last_name' => 'Essai', 'sex' => 'female', 'date_of_birth' => '1990-01-01']);
        $this->dispensation = Dispensation::create(['patient_id' => $patient->id, 'organization_id' => $product->organization_id, 'site_id' => $site->id, 'offline_uuid' => (string) Str::uuid(), 'reference' => 'DSP-1', 'dispensed_at' => now(), 'status' => 'validated', 'dispensed_by' => $this->agent->id]);
        $this->dispensation->items()->create(['product_id' => $product->id, 'batch_id' => $this->batch->id, 'quantity' => 6, 'quantity_returned' => 0]);
    }

    /** Rend des boîtes depuis le téléphone. */
    private function giveBack(float $quantity, ?string $condition, ?User $user = null, array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers)->withToken(($user ?? $this->agent)->createToken('essai')->plainTextToken)
            ->postJson("/api/v1/organizations/{$this->dispensation->organization_id}/dispensations/{$this->dispensation->id}/return", ['reason' => 'Traitement arrêté', 'items' => [
                array_filter(['dispensation_item_id' => $this->dispensation->items()->first()->id, 'quantity' => $quantity, 'condition' => $condition], fn ($value) => $value !== null),
            ]]);
    }

    private function stock(): float
    {
        return (float) StockBalance::where('batch_id', $this->batch->id)->value('theoretical_quantity');
    }

    public function test_good_boxes_return_to_the_stock(): void
    {
        $this->giveBack(2, 'good')->assertOk()->assertJsonPath('dispensation.status', 'partially_returned');
        $this->assertSame(6.0, $this->stock());
        $this->assertSame(0, StockHold::where('batch_id', $this->batch->id)->count());
        // Une ancienne version du téléphone ou du site ne dit pas l'état : comme avant.
        $this->giveBack(4, null)->assertOk()->assertJsonPath('dispensation.status', 'returned');
        $this->assertSame(10.0, $this->stock());
        $this->assertSame(0, $this->chief->notifications()->where('data->title', 'Boîtes rendues en quarantaine')->count());
    }

    public function test_doubtful_boxes_are_isolated_and_the_chief_decides(): void
    {
        $this->giveBack(3, 'doubtful')->assertOk()->assertJsonPath('dispensation.status', 'partially_returned');
        // Rien de plus à donner, mais les boîtes sont connues.
        $this->assertSame(4.0, $this->stock());
        $hold = StockHold::where('batch_id', $this->batch->id)->sole();
        $this->assertSame(['quarantine', 'active', 3.0, 'Retour de dispensation : Traitement arrêté'], [$hold->hold_type, $hold->status, (float) $hold->quantity, $hold->reason]);
        $this->assertSame(['quarantine', 'return_in'], StockMovement::where('batch_id', $this->batch->id)->whereIn('movement_type', ['return_in', 'quarantine'])->pluck('movement_type')->sort()->values()->all());
        $this->assertSame(1, $this->chief->notifications()->where('data->title', 'Boîtes rendues en quarantaine')->count());
        $this->assertSame(0, $this->agent->notifications()->where('data->title', 'Boîtes rendues en quarantaine')->count());

        // Le Responsable a regardé : elles peuvent resservir.
        $this->app['auth']->forgetGuards();
        $this->withToken($this->chief->createToken('essai')->plainTextToken)
            ->postJson("/api/v1/organizations/{$this->dispensation->organization_id}/stocks/holds/{$hold->id}/release", ['reason' => 'Boîtes fermées et propres'])->assertOk();
        $this->assertSame(7.0, $this->stock());
    }

    public function test_wrong_returns_change_nothing(): void
    {
        $this->giveBack(7, 'good')->assertUnprocessable();
        $this->giveBack(2, 'cassé')->assertUnprocessable();
        $this->giveBack(0, 'good')->assertUnprocessable();
        $this->giveBack(5, 'doubtful')->assertOk();
        // 5 boîtes déjà rendues : il n'en reste qu'une.
        $this->giveBack(2, 'good')->assertUnprocessable();
        $this->assertContains($this->giveBack(1, 'good', User::where('username', 'agent.vie')->first())->status(), [403, 404]);
        $this->assertSame(4.0, $this->stock());
        $this->assertSame(5.0, (float) $this->dispensation->items()->first()->quantity_returned);
    }

    /** Le téléphone renvoie deux fois la même demande : elle ne compte qu'une fois. */
    public function test_the_same_return_sent_twice_counts_once(): void
    {
        $key = ['Idempotency-Key' => (string) Str::uuid()];
        $this->giveBack(2, 'doubtful', null, $key)->assertOk();
        $this->giveBack(2, 'doubtful', null, $key)->assertOk();
        $this->assertSame(2.0, (float) $this->dispensation->items()->first()->quantity_returned);
        $this->assertSame(1, StockHold::where('batch_id', $this->batch->id)->count());
    }

    public function test_the_site_asks_for_the_condition(): void
    {
        $page = route('modules.dispensing');
        $this->actingAs($this->agent)->get($page)->assertOk()->assertSee('État des boîtes *')->assertSee('Abîmées ou douteuses : quarantaine');
        $this->from($page)->post(route('organizations.dispensations.return', [$this->dispensation->organization_id, $this->dispensation]), [
            'reason' => 'Boîtes ouvertes', 'items' => [['dispensation_item_id' => $this->dispensation->items()->first()->id, 'quantity' => 1, 'condition' => 'doubtful']],
        ])->assertRedirect($page)->assertSessionHas('status', 'Retour enregistré. Les boîtes sont en quarantaine.');
        $this->assertSame(4.0, $this->stock());
    }
}
