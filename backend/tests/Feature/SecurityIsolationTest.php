<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chacun chez soi : ces tests jouent le rôle d'un curieux qui essaie
 * d'ouvrir ce qui n'est pas à lui. Toutes les personnes sont inventées.
 */
class SecurityIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    /** @var array<string, array{mission: Mission, project: Project, site: Site}> */
    private array $places = [];

    protected function setUp(): void
    {
        parent::setUp();
        // On remplit la base avec les rôles et les pays.
        $this->seed(DatabaseSeeder::class);
        // On crée une ONG inventée.
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG Essai', 'is_active' => true]);
        // On lui donne deux pays : le Cameroun et le Tchad, avec un patient chacun.
        $this->places = ['CM' => $this->place('CM', 'KAMGA'), 'TD' => $this->place('TD', 'MAHAMAT')];
    }

    /**
     * Chaque visite repart de zéro, comme sur le vrai site. Sans cela, les
     * tests connaissent déjà la personne et ne voient pas une barrière mal placée.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        // On oublie qui était connecté dans la mémoire du programme.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->setDefaultDriver('web');
        // On prépare le fabricant d'adresses, qui a besoin d'une visite pour démarrer.
        $this->app['url'];
        // On oublie la visite d'avant.
        $this->app->forgetInstance('request');

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /** Crée un pays complet : mission, projet, FOSA, site et un patient. */
    private function place(string $iso, string $patient): array
    {
        $common = ['organization_id' => $this->organization->id];
        $mission = Mission::create([...$common, 'country_id' => Country::where('iso2', $iso)->firstOrFail()->id, 'code' => "M-$iso", 'name' => "Mission $iso", 'is_active' => true]);
        $project = Project::create([...$common, 'mission_id' => $mission->id, 'code' => "P-$iso", 'name' => "Projet $iso", 'status' => 'draft']);
        $facility = HealthFacility::create([...$common, 'mission_id' => $mission->id, 'code' => "F-$iso", 'name' => "FOSA $iso", 'facility_type' => 'health_center', 'is_active' => true, 'validation_status' => 'validated']);
        $facility->projects()->attach($project);
        $site = Site::create([...$common, 'health_facility_id' => $facility->id, 'code' => "S-$iso", 'name' => "Site $iso", 'site_type' => 'pharmacy', 'is_active' => true]);
        Patient::create([...$common, 'health_facility_id' => $facility->id, 'site_id' => $site->id, 'code' => "PAT-$iso", 'first_name' => 'Test', 'last_name' => $patient, 'is_active' => true]);

        return compact('mission', 'project', 'site');
    }

    /** Crée un compte inventé avec un rôle. */
    private function account(string $role, string $scopeType, ?string $scopeId, bool $readOnly = false): User
    {
        $user = User::factory()->create([
            'organization_id' => $role === 'sago_admin' ? null : $this->organization->id,
            'password' => 'Essai-1234!', 'is_active' => true, 'must_change_password' => false, 'read_only' => $readOnly,
        ]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    /** Se connecte par la vraie page de connexion. */
    private function signIn(User $user): User
    {
        $this->post('/login', ['login' => $user->email, 'password' => 'Essai-1234!'])->assertRedirect();

        return $user;
    }

    public function test_a_site_user_only_sees_the_patients_of_their_own_site(): void
    {
        $this->signIn($this->account('site_user', 'site', $this->places['CM']['site']->id));

        // Il voit le patient de son site, jamais celui de l'autre pays.
        $this->get('/dispensations')->assertOk()->assertSee('KAMGA')->assertDontSee('MAHAMAT')->assertDontSee('PAT-TD');
    }

    public function test_the_api_applies_the_same_patient_rule(): void
    {
        $user = $this->account('site_user', 'site', $this->places['CM']['site']->id);
        $headers = ['Authorization' => 'Bearer '.$user->createToken('mobile')->plainTextToken];

        $this->getJson("/api/v1/organizations/{$this->organization->id}/patients", $headers)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.last_name', 'KAMGA');
    }

    public function test_hidden_modules_are_closed_on_the_web_after_a_real_login(): void
    {
        $this->signIn($this->account('coordination_admin', 'mission', $this->places['CM']['mission']->id));
        foreach (['/dispensations', '/orders', '/stocks', '/users'] as $path) {
            $this->get($path)->assertForbidden();
        }
        // Les inventaires sont ouverts pour valider (porteur, 24/12/2026).
        $this->get('/inventories')->assertOk();
        // Les rapports sont ouverts, avec ses FOSA seulement (porteur, 23/12/2026).
        $this->get('/reports')->assertOk();
    }

    public function test_hidden_modules_are_closed_in_the_api_with_a_real_token(): void
    {
        $user = $this->account('coordination_admin', 'mission', $this->places['CM']['mission']->id);
        $headers = ['Authorization' => 'Bearer '.$user->createToken('mobile')->plainTextToken];
        foreach (['users', "organizations/{$this->organization->id}/patients", "organizations/{$this->organization->id}/orders", "organizations/{$this->organization->id}/stocks/balances"] as $path) {
            $this->getJson("/api/v1/$path", $headers)->assertForbidden()->assertJsonPath('code', 'module_not_available_v1');
        }
        // Un visiteur sans jeton doit d'abord se connecter.
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    public function test_the_sago_admin_stays_out_of_health_data_on_the_web(): void
    {
        $this->signIn($this->account('sago_admin', 'platform', null));
        $this->get('/dispensations')->assertForbidden()->assertSee('réservé aux administrateurs des organisations');
    }

    public function test_the_barriers_leave_useful_pages_open(): void
    {
        $organization = "/organizations/{$this->organization->id}";

        // La Coordination crée toujours ses bailleurs et ses programmes.
        $this->signIn($this->account('coordination_admin', 'mission', $this->places['CM']['mission']->id));
        $this->post("$organization/donors", ['code' => 'BAIL', 'name' => 'Bailleur Essai'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('donors', ['code' => 'BAIL']);
        $this->post('/logout');

        // L'Admin Projet atteint toujours le formulaire des FOSA (formulaire vide : erreurs de saisie, pas un refus).
        $this->signIn($this->account('project_admin', 'project', $this->places['CM']['project']->id));
        $this->post("$organization/facilities", [])->assertRedirect()->assertSessionHasErrors();
        // Il n'a pas le droit de voir les bailleurs : le bouton ne lui est pas montré.
        $this->get('/projects')->assertOk()->assertDontSee('/funding', false);
    }

    public function test_notifications_and_settings_still_reach_the_phone(): void
    {
        $accounts = [
            $this->account('coordination_admin', 'mission', $this->places['CM']['mission']->id),
            $this->account('project_admin', 'project', $this->places['CM']['project']->id),
        ];
        foreach ($accounts as $user) {
            $headers = ['Authorization' => 'Bearer '.$user->createToken('mobile')->plainTextToken];
            $this->getJson('/api/v1/notifications', $headers)->assertOk();
            $this->getJson('/api/v1/configuration/effective', $headers)->assertOk();
        }
    }

    public function test_a_coordination_can_only_name_a_read_only_coordination(): void
    {
        $mission = $this->places['CM']['mission'];
        $actor = $this->account('coordination_admin', 'mission', $mission->id);
        $target = $this->account('project_admin', 'project', $this->places['CM']['project']->id);
        $role = Role::where('code', 'coordination_admin')->firstOrFail();

        // Par le site Web. (Le module est masqué en V1 : on ouvre la barrière pour tester la règle elle-même.)
        $this->withoutMiddleware(\App\Http\Middleware\EnforceV1ModuleAvailability::class);
        $this->signIn($actor);
        $this->put("/users/{$target->id}", ['name' => 'X', 'email' => $target->email, 'is_active' => 1, 'role_id' => $role->id, 'scope' => "mission:{$mission->id}"])->assertRedirect();
        $this->assertTrue($target->fresh()->read_only);

        // Par l'API.
        $second = $this->account('project_admin', 'project', $this->places['CM']['project']->id);
        $headers = ['Authorization' => 'Bearer '.$actor->createToken('mobile')->plainTextToken];
        $this->putJson("/api/v1/users/{$second->id}", ['role_id' => $role->id, 'scope_type' => 'mission', 'scope_id' => $mission->id], $headers)->assertOk();
        $this->assertTrue($second->fresh()->read_only);
    }

    public function test_editing_an_existing_coordination_keeps_its_rights(): void
    {
        $mission = $this->places['CM']['mission'];
        $governance = app(\App\Services\GovernanceService::class);
        $coordination = $this->account('coordination_admin', 'mission', $mission->id);
        $sago = $this->account('sago_admin', 'platform', null);
        $role = Role::where('code', 'coordination_admin')->get();

        foreach ([true, false] as $readOnly) {
            $target = $this->account('coordination_admin', 'mission', $mission->id, $readOnly);
            // Modifier la fiche ne donne et n'enlève aucun droit.
            $this->assertSame($readOnly, $governance->readOnlyAfterRoleChange($coordination, $target, $role));
            $this->assertSame($readOnly, $governance->readOnlyAfterRoleChange($sago, $target, $role));
        }
    }

    /** Crée la liste standard d'un projet, avec un produit et une version brouillon. */
    private function standardList(string $iso): array
    {
        $product = \App\Models\Product::create(['organization_id' => $this->organization->id, 'code' => "PRD-$iso", 'name' => "Produit $iso", 'product_type' => 'medicine', 'is_active' => true]);
        $list = \App\Models\StandardList::create(['organization_id' => $this->organization->id, 'code' => "L-$iso", 'name' => "Liste $iso", 'scope_type' => 'project', 'scope_id' => $this->places[$iso]['project']->id, 'is_active' => true]);
        $version = $list->versions()->create(['version_number' => 1, 'status' => 'draft']);
        $version->products()->sync([$product->id]);

        return [$list, $version, $product];
    }

    /** Le ticket d'un téléphone. */
    private function phone(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('mobile')->plainTextToken];
    }

    public function test_a_coordination_cannot_touch_the_standard_list_of_another_country(): void
    {
        [$mine] = $this->standardList('CM');
        [$other, $version, $product] = $this->standardList('TD');
        $headers = $this->phone($this->account('coordination_admin', 'mission', $this->places['CM']['mission']->id));
        $url = "/api/v1/organizations/{$this->organization->id}/catalog/lists";
        $change = ['code' => 'PIRATE', 'name' => 'Liste changée'];

        // La liste du Tchad : tout est refusé, comme si elle n'existait pas.
        $this->putJson("$url/{$other->id}", $change, $headers)->assertNotFound();
        $this->postJson("$url/{$other->id}/versions", ['items' => [['product_id' => $product->id]]], $headers)->assertNotFound();
        $this->deleteJson("$url/{$other->id}", [], $headers)->assertNotFound();
        $this->assertDatabaseHas('standard_lists', ['id' => $other->id, 'code' => 'L-TD', 'deleted_at' => null]);
        // Elle ne peut pas non plus en créer une pour le Tchad, ni pour toute l'ONG.
        $this->postJson($url, [...$change, 'scope_type' => 'project', 'scope_id' => $this->places['TD']['project']->id], $headers)->assertForbidden();
        $this->postJson($url, [...$change, 'scope_type' => 'organization', 'scope_id' => $this->organization->id], $headers)->assertForbidden();
        // Une liste archivée ailleurs ne peut pas être restaurée.
        $other->delete();
        $this->postJson("$url/archived/{$other->id}/restore", [], $headers)->assertNotFound();

        // Sa propre liste : ça marche toujours.
        $this->putJson("$url/{$mine->id}", ['code' => 'L-CM2', 'name' => 'Liste CM 2'], $headers)->assertOk();
    }

    public function test_a_site_reads_only_the_published_list_of_its_own_project(): void
    {
        ['CM' => $cm, 'TD' => $td] = $this->places;
        $list = \App\Models\StandardList::create(['organization_id' => $this->organization->id, 'scope_type' => 'project', 'scope_id' => $cm['project']->id, 'code' => 'LS', 'name' => 'Liste du Cameroun', 'is_active' => true]);
        $list->versions()->create(['version_number' => 1, 'status' => 'published', 'published_at' => now()]);
        // Un brouillon : la FOSA ne doit pas le voir.
        $list->versions()->create(['version_number' => 2, 'status' => 'draft']);
        $url = fn (array $place) => "/api/v1/projects/{$place['project']->id}/standard-list";

        foreach (['site_admin', 'site_user'] as $role) {
            $phone = $this->phone($this->account($role, 'site', $cm['site']->id));
            // Sa liste : oui, mais seulement la version publiée, sans les réglages.
            $this->getJson($url($cm), $phone)->assertOk()
                ->assertJsonPath('list.name', 'Liste du Cameroun')
                ->assertJsonCount(1, 'list.versions')->assertJsonPath('list.versions.0.version_number', 1)
                ->assertJsonMissingPath('options')->assertJsonMissingPath('project_context');
            // La liste d'un autre projet : introuvable.
            $this->getJson($url($td), $phone)->assertNotFound();
            // La fiche du projet et la modification restent interdites.
            $this->getJson("/api/v1/projects/{$cm['project']->id}", $phone)->assertForbidden();
            $this->postJson($url($cm), [], $phone)->assertForbidden();
        }
    }

    public function test_changing_product_links_is_written_in_the_audit_log(): void
    {
        [, , $product] = $this->standardList('CM');
        $actor = $this->account('coordination_admin', 'mission', $this->places['CM']['mission']->id);
        $level = \App\Models\CatalogReference::where('reference_type', 'care_level')->firstOrFail();
        $url = "/api/v1/projects/{$this->places['CM']['project']->id}/standard-list/products/{$product->id}/mappings";

        $this->putJson($url, ['mappings' => [['care_level_id' => $level->id]]], $this->phone($actor))->assertOk();

        // Le journal dit qui, quel produit, et les liens avant et après.
        $log = \App\Models\AuditLog::where('event', 'product_mappings.updated')->firstOrFail();
        $this->assertSame($actor->id, $log->user_id);
        $this->assertSame($product->id, $log->auditable_id);
        $this->assertSame($level->id, $log->new_values['mappings'][0]['care_level_id']);
    }

    public function test_a_new_password_closes_the_other_web_sessions(): void
    {
        $user = $this->signIn($this->account('site_user', 'site', $this->places['CM']['site']->id));
        $this->get('/profile')->assertOk();

        // Le mot de passe change ailleurs (administrateur ou « mot de passe oublié »).
        $user->fresh()->update(['password' => 'Nouveau-1234!']);

        // La page ouverte avec l'ancien mot de passe est déconnectée.
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_the_person_who_changes_their_password_stays_connected(): void
    {
        $this->signIn($this->account('site_user', 'site', $this->places['CM']['site']->id));
        $this->put('/profile/password', ['current_password' => 'Essai-1234!', 'password' => 'Nouveau-1234!', 'password_confirmation' => 'Nouveau-1234!'])->assertSessionHasNoErrors();
        $this->get('/profile')->assertOk();
    }

    public function test_a_new_password_on_the_phone_disconnects_the_other_phones(): void
    {
        $user = $this->account('site_user', 'site', $this->places['CM']['site']->id);
        [$mine, $stolen] = [$this->phone($user), $this->phone($user)];

        $this->putJson('/api/v1/auth/password', ['current_password' => 'Essai-1234!', 'password' => 'Nouveau-1234!', 'password_confirmation' => 'Nouveau-1234!'], $mine)->assertOk();

        // Le téléphone utilisé reste connecté, l'autre non.
        $this->getJson('/api/v1/auth/me', $mine)->assertOk();
        $this->getJson('/api/v1/auth/me', $stolen)->assertUnauthorized();
    }

    public function test_saved_answers_are_unreadable_in_the_database(): void
    {
        $user = $this->account('site_admin', 'site', $this->places['CM']['site']->id);
        $key = '3d6f0a66-7a62-4cb1-999c-81435c806997';
        $headers = [...$this->phone($user), 'Idempotency-Key' => $key];
        $url = "/api/v1/organizations/{$this->organization->id}/patients";
        $patient = ['code' => 'PAT-X', 'first_name' => 'Awa', 'last_name' => 'TRESSECRET', 'sex' => 'female', 'date_of_birth' => '1990-01-01', 'site_id' => $this->places['CM']['site']->id];
        // Une vieille copie, périmée depuis hier.
        \App\Models\ApiIdempotencyKey::create(['user_id' => $user->id, 'key' => '11111111-1111-4111-8111-111111111111', 'method' => 'POST', 'path' => '/x', 'response_status' => 200, 'response_body' => 'vieux', 'expires_at' => now()->subDay()]);

        $first = $this->postJson($url, $patient, $headers)->assertCreated();

        // Dans la base, le nom du patient n'est pas lisible, et la vieille copie a disparu.
        $rows = \Illuminate\Support\Facades\DB::table('api_idempotency_keys')->get();
        $this->assertCount(1, $rows);
        $this->assertStringNotContainsString('TRESSECRET', $rows[0]->response_body);
        // Mais le téléphone reçoit bien la même réponse s'il redemande.
        $this->postJson($url, $patient, $headers)->assertCreated()->assertHeader('Idempotency-Replayed', 'true')->assertExactJson($first->json());

        // Une copie écrite avant le coffre reste lisible par l'application.
        \Illuminate\Support\Facades\DB::table('api_idempotency_keys')->where('key', $key)->update(['response_body' => '{"ancien":true}']);
        $this->postJson($url, $patient, $headers)->assertCreated()->assertExactJson(['ancien' => true]);
    }
}
