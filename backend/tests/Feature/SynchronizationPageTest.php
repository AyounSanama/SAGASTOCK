<?php

namespace Tests\Feature;

use App\Models\ApiIdempotencyKey;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\PhoneAction;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Lot V4 : la page Synchronisation du site et l'alerte « Échec de synchro ». Tout est inventé. */
class SynchronizationPageTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Project $project;

    private Site $site;

    private User $admin;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG Essai', 'is_active' => true]);
        $common = ['organization_id' => $this->organization->id];
        $mission = Mission::create([...$common, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'M-CM', 'name' => 'Mission CM', 'is_active' => true]);
        $this->project = Project::create([...$common, 'mission_id' => $mission->id, 'code' => 'P-CM', 'name' => 'Projet CM', 'status' => 'draft']);
        $this->site = $this->facility('CM');
        $this->admin = $this->account('site_admin', 'site', $this->site->id, 'Awa Responsable');
        $this->agent = $this->account('site_user', 'site', $this->site->id, 'Paul Agent');
        // Pour ces essais, l'Agent peut aussi enregistrer des patients.
        $this->agent->directPermissions()->attach(Permission::where('code', 'patients.manage')->firstOrFail());
    }

    /** Une FOSA validée du projet, avec sa pharmacie. */
    private function facility(string $code): Site
    {
        $common = ['organization_id' => $this->organization->id];
        $facility = HealthFacility::create([...$common, 'mission_id' => $this->project->mission_id, 'code' => "F-$code", 'name' => "FOSA $code", 'facility_type' => 'health_center', 'is_active' => true, 'validation_status' => 'validated']);
        $facility->projects()->attach($this->project);

        return Site::create([...$common, 'health_facility_id' => $facility->id, 'code' => "S-$code", 'name' => "Pharmacie $code", 'site_type' => 'pharmacy', 'is_active' => true]);
    }

    private function account(string $role, string $scopeType, string $scopeId, string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    /** Le téléphone envoie un patient. Sans âge : fait tout de suite, avec Internet. */
    private function sendPatient(User $user, string $key, ?int $age, array $patient)
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/v1/organizations/{$this->organization->id}/patients", $patient, ['Idempotency-Key' => $key, ...($age === null ? [] : ['X-Offline-Age' => (string) $age])]);
    }

    private function goodPatient(string $code = 'PAT-1'): array
    {
        return ['code' => $code, 'first_name' => 'Test', 'last_name' => 'INVENTE', 'sex' => 'female', 'date_of_birth' => '1990-01-01', 'site_id' => $this->site->id];
    }

    public function test_a_refused_offline_send_raises_the_alert_until_it_is_corrected(): void
    {
        $key = (string) Str::uuid();
        $dashboard = fn () => $this->actingAs($this->account('project_admin', 'project', $this->project->id, 'Chef '.Str::random(4)))->get('/dashboard')->assertOk();

        // Une faute corrigée tout de suite, avec Internet : pas un échec de synchronisation.
        $this->sendPatient($this->agent, (string) Str::uuid(), null, [])->assertUnprocessable();
        $this->assertDatabaseCount('api_idempotency_keys', 0);

        // Un travail fait sans Internet, refusé à l'arrivée : l'alerte s'allume.
        $this->sendPatient($this->agent, $key, 3600, [...$this->goodPatient(), 'last_name' => ''])->assertUnprocessable();
        $this->assertDatabaseHas('api_idempotency_keys', ['key' => $key, 'response_status' => 422]);
        $dashboard()->assertSee('Échec de synchro');
        $this->actingAs($this->admin)->get('/synchronization')->assertOk()
            ->assertSee('Échec de synchro')->assertSee('Création — Patient · PAT-1')->assertSee('Paul Agent')->assertDontSee('INVENTE');

        // Corrigé et renvoyé avec la même clé : enregistré une fois, et l'alerte s'éteint.
        $this->sendPatient($this->agent, $key, 3700, $this->goodPatient())->assertCreated();
        $this->sendPatient($this->agent, $key, 3700, $this->goodPatient())->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertDatabaseCount('patients', 1);
        $dashboard()->assertDontSee('Échec de synchro');
        $this->actingAs($this->admin)->get('/synchronization')->assertOk()->assertDontSee('Échec de synchro')->assertSee('Aucun envoi refusé.');
    }

    public function test_only_the_reason_is_kept_and_it_is_locked(): void
    {
        $key = (string) Str::uuid();
        $this->sendPatient($this->agent, $key, 60, [...$this->goodPatient(), 'last_name' => 'TRESSECRET', 'sex' => 'inconnu'])->assertUnprocessable();

        $row = ApiIdempotencyKey::where('key', $key)->firstOrFail();
        $this->assertEqualsCanonicalizing(['message', 'errors', 'subject'], array_keys(json_decode($row->response_body, true)));
        $this->assertStringNotContainsString('TRESSECRET', $row->response_body);
        $this->assertStringNotContainsString('message', $row->getRawOriginal('response_body'));
    }

    public function test_an_expired_session_is_not_a_failure(): void
    {
        // Mot de passe à changer : le téléphone redemande la connexion, puis renvoie tout seul.
        $this->agent->forceFill(['must_change_password' => true])->save();
        $this->sendPatient($this->agent, (string) Str::uuid(), 60, $this->goodPatient())->assertForbidden();
        $this->assertDatabaseCount('api_idempotency_keys', 0);
    }

    public function test_giving_up_on_the_phone_removes_the_alert_but_never_someone_elses(): void
    {
        $key = (string) Str::uuid();
        $this->sendPatient($this->agent, $key, 60, [])->assertUnprocessable();

        // Une autre personne ne peut pas l'effacer.
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/auth/refused/$key")->assertNoContent();
        $this->assertDatabaseHas('api_idempotency_keys', ['key' => $key]);

        Sanctum::actingAs($this->agent);
        $this->deleteJson("/api/v1/auth/refused/$key")->assertNoContent();
        $this->assertDatabaseMissing('api_idempotency_keys', ['key' => $key]);

        // Une réussite reste : c'est elle qui évite les doublons.
        $this->sendPatient($this->agent, $key, 60, $this->goodPatient())->assertCreated();
        $this->deleteJson("/api/v1/auth/refused/$key")->assertNoContent();
        $this->assertDatabaseHas('api_idempotency_keys', ['key' => $key, 'response_status' => 201]);
        $this->deleteJson('/api/v1/auth/refused/pas-une-cle')->assertNotFound();
    }

    public function test_each_account_sees_only_what_concerns_it(): void
    {
        $other = $this->account('site_admin', 'site', $this->facility('TD')->id, 'Voisin Curieux');
        $this->sendPatient($this->admin, (string) Str::uuid(), 60, [])->assertUnprocessable();
        $this->sendPatient($this->agent, (string) Str::uuid(), null, $this->goodPatient())->assertCreated();

        // L'Admin FOSA : toute son équipe.
        $this->actingAs($this->admin)->get('/synchronization')->assertOk()
            ->assertSee('Téléphones de l’équipe')->assertSee('Paul Agent')->assertSee('Derniers envois reçus')->assertDontSee('Voisin Curieux');
        // L'Agent : ses envois seulement. Le refus de sa responsable n'est pas à lui.
        $this->actingAs($this->agent)->get('/synchronization')->assertOk()
            ->assertDontSee('Téléphones de l’équipe')->assertDontSee('Awa Responsable')->assertSee('Aucun envoi refusé.')->assertSee('Création — Patient')->assertDontSee('Échec de synchro');
        // La FOSA voisine ne voit rien de tout cela.
        $this->actingAs($other)->get('/synchronization')->assertOk()
            ->assertDontSee('Paul Agent')->assertDontSee('Création — Patient')->assertSee('Aucun envoi reçu');
        // Le Projet garde son tableau de bord : cette page reste fermée pour lui.
        $this->actingAs($this->account('project_admin', 'project', $this->project->id, 'Chef'))->get('/synchronization')->assertForbidden();
    }

    public function test_the_words_are_simple(): void
    {
        $base = '/api/v1/organizations/1/';
        $this->assertSame('Création — Réception', PhoneAction::title('POST', $base.'receipts'));
        $this->assertSame('Validation — Réception', PhoneAction::title('POST', $base.'receipts/2/validate'));
        $this->assertSame('Comptage — Inventaire', PhoneAction::title('PUT', $base.'inventories/2/count'));
        $this->assertSame('Modification — Point de dispensation', PhoneAction::title('PUT', $base.'facilities/2/sites/3'));
        $this->assertSame('Libération — Quarantaine', PhoneAction::title('POST', $base.'stocks/holds/2/release'));
        $this->assertTrue(PhoneAction::isPersonal('/api/v1/auth/locale'));
        $this->assertFalse(PhoneAction::isPersonal($base.'receipts'));
    }
}
