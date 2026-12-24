<?php

namespace Tests\Feature\Web;

use App\Models\Batch;
use App\Models\Country;
use App\Models\Dispensation;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\User;
use App\Notifications\ChoosePasswordNotification;
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ce qui marchait sur le téléphone et manquait sur le site (22/12/2026) :
 * les comptes de FOSA gérés par l'Admin Projet, la dispensation avec la
 * photo de l'ordonnance, les rapports opérationnels et « Gérer les lots ».
 */
class WebMobileParityGapsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    /** Prépare une organisation et une coordination. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id,
            'code' => 'MAROUA', 'name' => 'Coordination Maroua', 'is_active' => true]);
    }

    /** Crée un projet avec une FOSA validée et son site principal. */
    private function projectWithSite(string $code): array
    {
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => "P-{$code}", 'name' => "Projet {$code}",
            'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1]);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => "CSI-{$code}", 'name' => "CSI {$code}",
            'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$project->id]);

        return [$project, app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility)];
    }

    /** Crée un compte actif avec un rôle sur un endroit. */
    private function user(string $role, string $scopeType, string $scopeId): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    public function test_project_admin_manages_a_facility_account_on_the_web_like_on_the_phone(): void
    {
        Notification::fake();
        [$project, $site] = $this->projectWithSite('VIH');
        $admin = $this->user('project_admin', 'project', $project->id);
        $agent = $this->user('site_user', 'site', $site->id);
        $this->actingAs($admin);

        // La liste montre « Modifier » et « Archiver », la fiche « Réinitialiser ».
        $this->get(route('users.index'))->assertOk()->assertSee(route('users.edit', $agent), false)->assertSee(route('users.destroy', $agent), false);
        $this->get(route('users.show', $agent))->assertOk()->assertSee('Réinitialiser le mot de passe');

        // Modifier : la fiche change, le rôle et le lieu restent les mêmes.
        $this->get(route('users.edit', $agent))->assertOk()->assertDontSee('name="role_id"', false)->assertSee('Le rôle et le lieu ne changent pas ici.');
        $this->put(route('users.update', $agent), ['name' => 'Awa Nouveau', 'email' => 'awa@example.test', 'is_active' => '1'])
            ->assertRedirect(route('users.show', $agent));
        $agent->refresh();
        $this->assertSame('Awa Nouveau', $agent->name);
        $this->assertTrue($agent->is_active);
        $this->assertTrue($agent->roles()->where('code', 'site_user')->wherePivot('scope_id', $site->id)->exists());

        // Réinitialiser : la personne reçoit un e-mail pour choisir son mot de passe.
        $this->post(route('users.reset-password', $agent))->assertSessionHas('success');
        $this->assertTrue($agent->fresh()->must_change_password);
        Notification::assertSentTo($agent, ChoosePasswordNotification::class);

        // Archiver, puis restaurer depuis les archives.
        $this->delete(route('users.destroy', $agent))->assertRedirect(route('users.index'));
        $this->assertSoftDeleted($agent);
        $this->get(route('users.archived'))->assertOk()->assertSee(route('users.restore', $agent->id), false);
        $this->post(route('users.restore', $agent->id))->assertRedirect(route('users.index'));
        $this->assertNotSoftDeleted($agent);
        $this->assertTrue($agent->fresh()->is_active);
    }

    public function test_project_admin_cannot_touch_an_account_of_another_project_on_the_web(): void
    {
        [$project] = $this->projectWithSite('VIH');
        [, $otherSite] = $this->projectWithSite('PALU');
        $admin = $this->user('project_admin', 'project', $project->id);
        $stranger = $this->user('site_user', 'site', $otherSite->id);
        $this->actingAs($admin);

        $this->get(route('users.edit', $stranger))->assertNotFound();
        $this->put(route('users.update', $stranger), ['name' => 'Piraté', 'email' => 'pirate@example.test'])->assertNotFound();
        $this->post(route('users.reset-password', $stranger))->assertNotFound();
        $this->delete(route('users.destroy', $stranger))->assertNotFound();
        $this->assertNotSame('Piraté', $stranger->fresh()->name);
        $this->assertNotSoftDeleted($stranger);

        $stranger->delete();
        $this->post(route('users.restore', $stranger->id))->assertNotFound();
        $this->assertSoftDeleted($stranger);
    }

    public function test_project_admin_cannot_change_the_role_of_a_facility_account(): void
    {
        [$project, $site] = $this->projectWithSite('VIH');
        $admin = $this->user('project_admin', 'project', $project->id);
        $agent = $this->user('site_user', 'site', $site->id);
        $this->actingAs($admin);

        // Un rôle envoyé quand même est ignoré : le compte garde le sien.
        $this->put(route('users.update', $agent), ['name' => 'Awa', 'email' => 'awa@example.test', 'is_active' => '1',
            'role_id' => Role::where('code', 'site_admin')->value('id'), 'scope' => "site:{$site->id}"])->assertRedirect();
        $this->assertTrue($agent->fresh()->roles()->where('code', 'site_user')->exists());
        $this->assertFalse($agent->fresh()->roles()->where('code', 'site_admin')->exists());
    }

    /** Une organisation avec un site, un produit en stock et un compte de soins. */
    private function clinicalContext(): array
    {
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'code' => 'FOSA', 'name' => 'Centre de santé', 'facility_type' => 'clinic']);
        $site = Site::create(['organization_id' => $this->organization->id, 'health_facility_id' => $facility->id, 'code' => 'PHARMA', 'name' => 'Pharmacie', 'site_type' => 'stock_and_dispensing']);
        $product = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine']);
        $batch = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'batch_number' => 'L1', 'expires_on' => now()->addMonths(6), 'status' => 'available']);
        StockBalance::create(['organization_id' => $this->organization->id, 'site_id' => $site->id, 'product_id' => $product->id, 'batch_id' => $batch->id, 'theoretical_quantity' => 10, 'reserved_quantity' => 0]);
        $permissions = collect(['patients.view', 'patients.manage', 'prescriptions.view', 'prescriptions.manage', 'dispensations.view', 'dispensations.manage', 'dispensing.view', 'reports.view'])
            ->map(fn ($code) => Permission::firstOrCreate(['code' => $code], ['name' => $code]));
        $role = Role::create(['code' => 'care_web_test', 'name' => 'Soins']);
        $role->permissions()->attach($permissions);
        $user = User::factory()->create(['is_active' => true, 'organization_id' => $this->organization->id, 'must_change_password' => false]);
        $user->roles()->attach($role, ['scope_type' => 'organization', 'scope_id' => $this->organization->id]);
        $patient = Patient::create(['organization_id' => $this->organization->id, 'site_id' => $site->id, 'health_facility_id' => $facility->id, 'code' => 'P001', 'first_name' => 'Marie', 'last_name' => 'Test', 'sex' => 'female', 'is_active' => true]);

        return compact('site', 'product', 'user', 'patient');
    }

    public function test_web_dispensation_without_prescription_needs_the_photo_like_the_phone(): void
    {
        Storage::fake();
        $c = $this->clinicalContext();
        $this->actingAs($c['user']);
        $this->get(route('modules.dispensing'))->assertOk()->assertSee('Photo de l’ordonnance')->assertSee('Sans ordonnance enregistrée (photo)');
        $payload = ['form_context' => 'dispensation-create', 'reference' => 'DIS-WEB-1', 'patient_id' => $c['patient']->id, 'site_id' => $c['site']->id,
            'dispensed_at' => now()->subMinute()->format('Y-m-d\TH:i'), 'prescription_id' => '', 'items' => [['prescription_item_id' => '', 'product_id' => $c['product']->id, 'quantity' => 4]]];

        // Sans photo : refusé, avec le même message que le téléphone.
        $this->from(route('modules.dispensing'))->post(route('organizations.dispensations.store', $this->organization), $payload)
            ->assertSessionHasErrors(['attachment' => 'Photographiez ou sélectionnez l’ordonnance.']);
        $this->assertSame(0, Dispensation::count());

        // Avec la photo : la remise est faite et le stock baisse.
        $this->from(route('modules.dispensing'))->post(route('organizations.dispensations.store', $this->organization), [...$payload, 'attachment' => UploadedFile::fake()->image('ordonnance.jpg')])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $dispensation = Dispensation::firstOrFail();
        $this->assertNull($dispensation->prescription_id);
        $this->assertNotNull($dispensation->prescription_attachment_path);
        Storage::assertExists($dispensation->prescription_attachment_path);
        $this->assertEquals(6, (float) StockBalance::where('site_id', $c['site']->id)->sum('theoretical_quantity'));
    }

    /** L'heure tapée sur le site est celle du Cameroun ; la base la garde en temps universel. */
    public function test_web_dispensation_time_is_the_time_of_cameroon(): void
    {
        Storage::fake();
        $c = $this->clinicalContext();
        $this->actingAs($c['user']);
        \Illuminate\Support\Carbon::setTestNow('2026-12-22 23:30:00');
        $payload = ['form_context' => 'dispensation-create', 'reference' => 'DIS-WEB-H', 'patient_id' => $c['patient']->id, 'site_id' => $c['site']->id,
            'prescription_id' => '', 'items' => [['prescription_item_id' => '', 'product_id' => $c['product']->id, 'quantity' => 1]], 'attachment' => UploadedFile::fake()->image('ordonnance.jpg')];
        $send = fn (string $time) => $this->from(route('modules.dispensing'))->post(route('organizations.dispensations.store', $this->organization), [...$payload, 'dispensed_at' => $time]);

        // Le formulaire propose l'heure du pays : 0 h 30, le 23.
        $this->get(route('modules.dispensing'))->assertSee('2026-12-23T00:30');
        // Une heure à venir est refusée, et ce qui a été tapé reste dans le formulaire.
        $send('2026-12-23T00:45')->assertSessionHasErrors('dispensed_at')->assertSessionHasInput('dispensed_at', '2026-12-23T00:45');
        $send('2026-12-23T00:20')->assertSessionHasNoErrors();
        $this->assertSame('2026-12-22 23:20:00', Dispensation::firstOrFail()->dispensed_at->format('Y-m-d H:i:s'));
        $this->get(route('modules.dispensing'))->assertSee('23/12/2026 00:20');
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_web_reports_show_the_same_figures_as_the_phone(): void
    {
        $c = $this->clinicalContext();
        $this->actingAs($c['user']);

        $this->get(route('modules.reports'))->assertOk()
            // La page des rapports par période (22/12/2026) : même calcul que le téléphone.
            ->assertSee('Rapport d’activité')->assertSee('Hebdomadaire')->assertSee('Mensuel')->assertSee('Annuel')
            ->assertSee('Lots en stock à ce jour')->assertSee('Stock en fin de période')
            ->assertDontSee('module-placeholder', false);
    }

    public function test_site_admin_finds_manage_batches_on_the_stock_page(): void
    {
        [, $site] = $this->projectWithSite('VIH');
        $siteAdmin = $this->user('site_admin', 'site', $site->id);
        $this->actingAs($siteAdmin);

        $this->get(route('organizations.stocks.index', $this->organization))->assertOk()
            ->assertSee('Gérer les lots')
            ->assertSee(route('organizations.catalog.index', [$this->organization, 'section' => 'batches']), false);
    }
}
