<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Règle H-2 : un compte créé sans internet arrive avec l'empreinte de son
 * mot de passe (remis en main propre), jamais le mot de passe lui-même.
 */
class OfflineAccountCreationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'MAROUA', 'name' => 'Coordination Maroua']);
    }

    private function actor(string $role, string $scopeType, string $scopeId): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    /** Une empreinte comme celle du téléphone (préfixe $2b$, coût 10). */
    private function phoneHash(string $password): string
    {
        return '$2b$'.substr(password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), 4);
    }

    public function test_a_project_created_offline_gets_its_first_admin_from_the_password_fingerprint(): void
    {
        Sanctum::actingAs($this->actor('coordination_admin', 'mission', $this->mission->id));

        $this->postJson("/api/v1/organizations/{$this->organization->id}/projects", [
            'mission_id' => $this->mission->id, 'code' => 'VIH', 'name' => 'Projet VIH', 'status' => 'active', 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1,
            'admin' => ['first_name' => 'Awa', 'last_name' => 'Ndiaye', 'email' => 'awa@example.test', 'password_hash' => $this->phoneHash('Kp7m#Rx4')],
        ])->assertCreated();

        $admin = User::where('email', 'awa@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Kp7m#Rx4', $admin->password));
        $this->assertTrue($admin->must_change_password);
    }

    public function test_an_account_created_offline_can_log_in_with_the_password_given_by_hand(): void
    {
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'VIH', 'name' => 'Projet VIH']);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'CSI-1', 'name' => 'CSI Dogba', 'facility_type' => 'health_center', 'validation_status' => 'validated']);
        $facility->projects()->attach($project);
        $site = Site::create(['organization_id' => $this->organization->id, 'health_facility_id' => $facility->id, 'code' => 'S-1', 'name' => 'Pharmacie', 'site_type' => 'dispensing']);
        Sanctum::actingAs($this->actor('project_admin', 'project', $project->id));

        $this->postJson('/api/v1/users', [
            'name' => 'Paul Biya', 'email' => 'paul@example.test', 'username' => 'paul',
            'role_id' => Role::where('code', 'site_admin')->value('id'), 'scope_type' => 'site', 'scope_id' => $site->id,
            'password_hash' => $this->phoneHash('Kp7m#Rx4'),
        ])->assertCreated();

        $user = User::where('email', 'paul@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Kp7m#Rx4', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_a_password_reset_offline_uses_the_fingerprint_and_the_person_can_log_in(): void
    {
        // L'Admin Projet réinitialise le mot de passe de l'Admin Site d'une de ses FOSA.
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'VIH', 'name' => 'Projet VIH']);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'CSI-1', 'name' => 'CSI Dogba', 'facility_type' => 'health_center', 'validation_status' => 'validated']);
        $facility->projects()->attach($project);
        $site = Site::create(['organization_id' => $this->organization->id, 'health_facility_id' => $facility->id, 'code' => 'S-1', 'name' => 'Pharmacie', 'site_type' => 'dispensing']);
        Sanctum::actingAs($this->actor('project_admin', 'project', $project->id));
        $person = $this->actor('site_admin', 'site', $site->id);

        $this->postJson("/api/v1/users/{$person->id}/reset-password", ['password_hash' => $this->phoneHash('Kp7m#Rx4')])->assertOk();

        $person->refresh();
        $this->assertTrue(Hash::check('Kp7m#Rx4', $person->password));
        $this->assertTrue($person->must_change_password);
        // La personne se connecte vraiment avec le mot de passe remis.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['login' => $person->email, 'password' => 'Kp7m#Rx4', 'device_name' => 'essai', 'platform' => 'android', 'device_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk()->assertJsonPath('user.must_change_password', true);
    }

        public function test_a_bad_fingerprint_or_both_fields_are_refused(): void
    {
        Sanctum::actingAs($this->actor('coordination_admin', 'mission', $this->mission->id));
        $url = "/api/v1/organizations/{$this->organization->id}/projects";
        $admin = ['first_name' => 'Awa', 'last_name' => 'Ndiaye', 'email' => 'awa@example.test'];

        // Un mot de passe en clair déguisé en empreinte est refusé.
        $this->postJson($url, ['mission_id' => $this->mission->id, 'code' => 'A', 'name' => 'A', 'status' => 'active', 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1, 'admin' => $admin + ['password_hash' => 'motdepasse']])
            ->assertUnprocessable()->assertJsonValidationErrors('admin.password_hash');
        // Les deux à la fois : refusé.
        $this->postJson($url, ['mission_id' => $this->mission->id, 'code' => 'B', 'name' => 'B', 'status' => 'active', 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1, 'admin' => $admin + ['password' => 'Kp7m#Rx4', 'password_confirmation' => 'Kp7m#Rx4', 'password_hash' => $this->phoneHash('x')]])
            ->assertUnprocessable();
        // Sans admin du tout : le projet se crée normalement.
        $this->postJson($url, ['mission_id' => $this->mission->id, 'code' => 'C', 'name' => 'C', 'status' => 'active', 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1])->assertCreated();
    }
}
