<?php

namespace Tests\Feature\Web;

use App\Models\HealthFacility;
use App\Models\Inventory;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Vérifie que le site écrit les choses comme le téléphone (mots français, nombres simples). */
class WebMobileParityTest extends TestCase
{
    use RefreshDatabase;

    /** Les quantités sont écrites sans zéros inutiles, avec une virgule. */
    public function test_quantities_are_written_like_on_the_phone(): void
    {
        $this->assertSame('100', Display::quantity('100.0000'));
        $this->assertSame('2,5', Display::quantity('2.5000'));
        $this->assertSame('-3', Display::quantity('-3.0000'));
        $this->assertSame('0', Display::quantity('0.0000'));
        $this->assertSame('—', Display::quantity(null));
        // Une espace insécable tous les trois chiffres, comme sur le téléphone (22/12/2026).
        $this->assertSame("12\u{00A0}500", Display::quantity('12500.0000'));
        $this->assertSame("-1\u{00A0}234\u{00A0}567,5", Display::quantity('-1234567.5'));
        $this->assertSame("12\u{00A0}500,00", Display::number(12500, 2));
    }

    /** Les états sont écrits en français, jamais en code anglais. */
    public function test_states_are_written_in_french(): void
    {
        $this->assertSame('Comptage en cours', Display::inventoryStatus('counting'));
        $this->assertSame('Refusé', Display::inventoryStatus('rejected'));
        $this->assertSame('Quarantaine', Display::batchStatus('quarantine'));
        $this->assertSame('Périmé', Display::batchStatus('expired'));
        $this->assertSame('Partielle', Display::dispensationStatus('partial'));
    }

    /** La page des inventaires montre « Brouillon », pas « draft ». */
    public function test_inventory_page_shows_french_status(): void
    {
        [$organization, $site, $user] = $this->person(['inventories.view', 'inventories.manage']);
        Inventory::create(['organization_id' => $organization->id, 'site_id' => $site->id, 'reference' => 'INV-PAR-1', 'inventory_type' => 'monthly', 'period_date' => today(), 'status' => 'draft', 'created_by' => $user->id]);

        $this->actingAs($user)->get('/inventories')->assertOk()
            ->assertSee('INV-PAR-1')
            ->assertSee('Brouillon')
            ->assertDontSee('">draft</span>', false);
    }

    /** Sans le droit de créer une commande, le bouton « Nouvelle commande » n'est pas montré. */
    public function test_order_create_button_is_hidden_without_permission(): void
    {
        [, , $viewer] = $this->person(['orders.view']);
        $this->actingAs($viewer)->get('/orders')->assertOk()->assertDontSee('order-create-sheet');

        [, , $manager] = $this->person(['orders.view', 'orders.manage'], 'B');
        $this->actingAs($manager)->get('/orders')->assertOk()->assertSee('order-create-sheet');
    }

    /** Crée une organisation, un site et une personne avec seulement ces droits. */
    private function person(array $codes, string $suffix = 'A'): array
    {
        $organization = Organization::create(['code' => 'PAR-'.$suffix, 'name' => 'Organisation '.$suffix]);
        $facility = HealthFacility::create(['organization_id' => $organization->id, 'code' => 'F'.$suffix, 'name' => 'Centre '.$suffix, 'facility_type' => 'clinic']);
        $site = Site::create(['organization_id' => $organization->id, 'health_facility_id' => $facility->id, 'code' => 'S'.$suffix, 'name' => 'Pharmacie '.$suffix, 'site_type' => 'stock']);
        $role = Role::create(['code' => 'parity_'.$suffix, 'name' => 'Rôle '.$suffix]);
        $role->permissions()->attach(collect($codes)->map(fn ($code) => Permission::firstOrCreate(['code' => $code], ['name' => $code])->id));
        $user = User::factory()->create(['organization_id' => $organization->id]);
        $user->roles()->attach($role, ['scope_type' => 'organization', 'scope_id' => $organization->id]);

        return [$organization, $site, $user];
    }
}
