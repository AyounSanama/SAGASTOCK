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
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Décision du porteur (22/12/2026) : l'Admin Projet gère les Utilisateurs du
 * Site de son projet (modifier, archiver, restaurer, nouveau mot de passe),
 * comme il gère déjà les Admins Site. Jamais ceux d'un autre projet.
 */
class ProjectAdminManagesSiteUsersTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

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

    public function test_project_admin_manages_a_site_user_of_its_project(): void
    {
        /** @var Project $project */
        /** @var Site $site */
        [$project, $site] = $this->projectWithSite('VIH');
        $admin = $this->user('project_admin', 'project', $project->id);
        $siteUser = $this->user('site_user', 'site', $site->id);
        Sanctum::actingAs($admin);

        // Le champ « can » ouvre le menu Actions du téléphone.
        $listed = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->firstWhere('id', $siteUser->id);
        $this->assertTrue($listed['can']['update']);
        $this->assertTrue($listed['can']['reset_password']);
        $this->assertTrue($listed['can']['delete']);

        // Modifier.
        $this->putJson("/api/v1/users/{$siteUser->id}", ['name' => 'Nouveau nom'])->assertOk();
        $this->assertSame('Nouveau nom', $siteUser->fresh()->name);

        // Nouveau mot de passe provisoire.
        $this->postJson("/api/v1/users/{$siteUser->id}/reset-password")->assertOk();
        $this->assertTrue($siteUser->fresh()->must_change_password);

        // Archiver.
        $this->deleteJson("/api/v1/users/{$siteUser->id}")->assertNoContent();
        $this->assertSoftDeleted($siteUser);

        // Dans les archives, « Restaurer » est permis, puis la restauration marche.
        $archived = collect($this->getJson('/api/v1/users/archived')->assertOk()->json('data'))->firstWhere('id', $siteUser->id);
        $this->assertTrue($archived['can']['restore']);
        $this->postJson("/api/v1/users/archived/{$siteUser->id}/restore")->assertOk();
        $this->assertNotSoftDeleted($siteUser);
        $this->assertTrue($siteUser->fresh()->is_active);
    }

    public function test_project_admin_cannot_manage_a_site_user_of_another_project(): void
    {
        [$project] = $this->projectWithSite('VIH');
        [, $otherSite] = $this->projectWithSite('PALU');
        $admin = $this->user('project_admin', 'project', $project->id);
        $stranger = $this->user('site_user', 'site', $otherSite->id);
        Sanctum::actingAs($admin);

        // Le compte n'apparaît pas et toute action répond « introuvable ».
        $this->assertNull(collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->firstWhere('id', $stranger->id));
        $this->putJson("/api/v1/users/{$stranger->id}", ['name' => 'Piraté'])->assertNotFound();
        $this->postJson("/api/v1/users/{$stranger->id}/reset-password")->assertNotFound();
        $this->deleteJson("/api/v1/users/{$stranger->id}")->assertNotFound();
        $this->assertNotSame('Piraté', $stranger->fresh()->name);
        $this->assertNotSoftDeleted($stranger);

        // Même rangé aux archives, il reste hors de portée.
        $stranger->delete();
        $this->postJson("/api/v1/users/archived/{$stranger->id}/restore")->assertNotFound();
        $this->assertSoftDeleted($stranger);
    }

    public function test_site_accounts_still_cannot_manage_each_other(): void
    {
        [, $site] = $this->projectWithSite('VIH');
        $siteAdmin = $this->user('site_admin', 'site', $site->id);
        $siteUser = $this->user('site_user', 'site', $site->id);
        $colleague = $this->user('site_user', 'site', $site->id);

        // La règle élargie ne vaut que pour l'Admin Projet : rien ne change pour les comptes de site.
        foreach ([$siteAdmin, $siteUser] as $actor) {
            Sanctum::actingAs($actor);
            $this->putJson("/api/v1/users/{$colleague->id}", ['name' => 'Autre nom'])->assertForbidden();
            $this->postJson("/api/v1/users/{$colleague->id}/reset-password")->assertForbidden();
            $this->deleteJson("/api/v1/users/{$colleague->id}")->assertForbidden();
        }
        $this->assertNotSame('Autre nom', $colleague->fresh()->name);
        $this->assertNotSoftDeleted($colleague);
    }
}
