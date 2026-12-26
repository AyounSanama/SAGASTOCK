<?php

namespace Tests\Feature\Web;

use App\Models\Batch;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Stock de médicaments : le Responsable FOSA modifie, corrige et archive, ligne par ligne. */
class StockLineActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $chief;

    private StockBalance $line;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SAGASTOCK_TEST_PASSWORD=Essai-Secret#2026');
        $_ENV['SAGASTOCK_TEST_PASSWORD'] = $_SERVER['SAGASTOCK_TEST_PASSWORD'] = 'Essai-Secret#2026';
        $this->seed(DatabaseSeeder::class);
        $this->seed(TestAccountsSeeder::class);
        User::query()->update(['must_change_password' => false]);
        $this->chief = $this->user('fosa');
        $this->line = $this->line();
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /** Un lot neuf avec 10 boîtes, dans la FOSA du Responsable. */
    private function line(): StockBalance
    {
        $site = \App\Models\Site::findOrFail($this->chief->roles->first()->pivot->scope_id);
        $product = app(\App\Services\SiteProductScope::class)->allowed($site->healthFacility->organization, [$site->id])->firstOrFail();
        $batch = Batch::create(['organization_id' => $product->organization_id, 'product_id' => $product->id, 'batch_number' => 'LIGNE-'.Str::random(5), 'expires_on' => now()->addYear(), 'unit_cost' => 5, 'currency' => 'XAF', 'status' => 'available']);
        app(StockLedgerService::class)->record($site->healthFacility->organization, $site, $batch, 'opening', 10, $this->chief->id);

        return StockBalance::where('batch_id', $batch->id)->firstOrFail();
    }

    private function page(): string
    {
        return route('organizations.stocks.index', $this->line->organization_id);
    }

    private function correct(array $data, ?User $user = null)
    {
        $this->flushSession();

        return $this->actingAs($user ?? $this->chief)->from($this->page())->post(route('organizations.stocks.balances.correct', [$this->line->organization_id, $this->line]), ['seen' => '10', 'reason' => 'Boîtes recomptées', ...$data]);
    }

    public function test_the_chief_has_the_three_actions_and_the_agent_has_none(): void
    {
        $texts = ['Modifier le lot', 'Corriger la quantité', route('organizations.catalog.batches.destroy', [$this->line->organization_id, $this->line->batch_id])];
        $page = $this->actingAs($this->chief)->get($this->page())->assertOk();
        foreach ($texts as $text) {
            $page->assertSee($text, false);
        }
        $this->flushSession();
        $page = $this->actingAs($this->user('agent'))->get($this->page())->assertOk()->assertSee($this->line->batch->batch_number);
        foreach ($texts as $text) {
            $page->assertDontSee($text, false);
        }
    }

    public function test_a_correction_adds_a_movement_and_keeps_the_old_one(): void
    {
        $this->correct(['quantity' => '7.5'])->assertRedirect($this->page())->assertSessionHasNoErrors();
        $this->assertEquals(7.5, $this->line->fresh()->theoretical_quantity);
        $movements = StockMovement::where('batch_id', $this->line->batch_id)->orderBy('created_at')->orderBy('id')->get();
        $this->assertEqualsCanonicalizing([['opening', 10.0], ['adjustment_out', -2.5]], $movements->map(fn ($m) => [$m->movement_type, (float) $m->quantity])->all());
        $this->assertSame('Boîtes recomptées', $movements->firstWhere('movement_type', 'adjustment_out')->reason);
        $this->correct(['quantity' => '12', 'seen' => '7.5'])->assertSessionHasNoErrors();
        $this->assertEquals(12, $this->line->fresh()->theoretical_quantity);
    }

    public function test_a_wrong_correction_changes_nothing(): void
    {
        $this->correct(['quantity' => '-1'])->assertSessionHasErrors('quantity');
        $this->correct(['quantity' => '10'])->assertSessionHasErrors(['quantity' => 'C’est déjà la quantité en stock.']);
        $this->correct(['quantity' => '5', 'reason' => 'non'])->assertSessionHasErrors('reason');
        // Quelqu'un a servi des boîtes pendant que la page était ouverte.
        $this->correct(['quantity' => '5', 'seen' => '14'])->assertSessionHasErrors('quantity');
        $this->line->update(['reserved_quantity' => 6]);
        $this->correct(['quantity' => '5'])->assertSessionHasErrors('quantity');
        $this->assertEquals(10, $this->line->fresh()->theoretical_quantity);
        $this->assertSame(1, StockMovement::where('batch_id', $this->line->batch_id)->count());
    }

    public function test_only_the_chief_of_this_facility_can_correct(): void
    {
        foreach (['agent', 'projet', 'coord', 'agent.vie'] as $username) {
            $this->assertContains($this->correct(['quantity' => '1'], $this->user($username))->status(), [403, 404], $username);
        }
        $this->assertEquals(10, $this->line->fresh()->theoretical_quantity);
    }

    public function test_the_batch_is_edited_from_the_stock_page(): void
    {
        $values = $this->line->batch->formValues();
        $send = fn (array $change) => $this->actingAs($this->chief)->from($this->page())->put(route('organizations.catalog.batches.update', [$this->line->organization_id, $this->line->batch_id]), [...$values, ...$change]);
        $send(['batch_number' => 'NOUVEAU-1'])->assertRedirect($this->page())->assertSessionHasNoErrors();
        $this->assertSame('NOUVEAU-1', $this->line->batch->fresh()->batch_number);
        // Un refus : la fenêtre se rouvre avec la saisie.
        $send(['batch_number' => ''])->assertRedirect($this->page())->assertSessionHasErrors('batch_number');
        $this->get($this->page())->assertOk()->assertSee('data-batch-error', false);
    }

    public function test_only_an_empty_batch_is_archived_then_it_leaves_the_list_and_comes_back(): void
    {
        $url = route('organizations.catalog.batches.destroy', [$this->line->organization_id, $this->line->batch_id]);
        $this->actingAs($this->chief)->from($this->page())->delete($url)->assertSessionHasErrors(['batch' => 'Il reste 10 en stock dans ce lot. Sortez d’abord les boîtes, ou corrigez la quantité.']);
        $this->correct(['quantity' => '0'])->assertSessionHasNoErrors();
        $api = fn () => collect($this->withToken($this->chief->createToken('essai')->plainTextToken)->getJson("/api/v1/organizations/{$this->line->organization_id}/stocks/balances")->assertOk()->json('data'))->contains('id', $this->line->id);
        $this->assertTrue($api());
        $this->from($this->page())->delete($url)->assertRedirect($this->page())->assertSessionHasNoErrors();
        $this->assertFalse($api());
        // Le Responsable retrouve son lot dans « Gérer les lots » ; l'Agent, non.
        $archives = route('organizations.catalog.index', [$this->line->organization_id, 'section' => 'batches']);
        $restore = route('organizations.catalog.batches.restore', [$this->line->organization_id, $this->line->batch_id]);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($this->user('agent'))->get($archives)->assertDontSee($restore, false);
        $this->flushSession();
        $this->actingAs($this->chief)->get($archives)->assertOk()->assertSee('data-archives', false)->assertSee($restore, false);
        $this->post(route('organizations.catalog.batches.restore', [$this->line->organization_id, $this->line->batch_id]))->assertSessionHasNoErrors();
        $this->assertTrue($api());
        // L'historique n'a jamais bougé.
        $this->assertSame(2, StockMovement::where('batch_id', $this->line->batch_id)->count());
    }
}
