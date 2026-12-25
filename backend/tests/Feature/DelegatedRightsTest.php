<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\DelegatedRight;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\DelegatedRightsService;
use App\Services\HealthFacilityConfigurationService;
use App\Support\DelegableRights;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Lot D1 : chaque chef allume ou éteint les droits du niveau juste en dessous, et de personne d'autre. */
class DelegatedRightsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    /** @var array<string, array{mission: Mission, project: Project, site: Site}> */
    private array $places = [];

    /** Deux Coordinations, chacune avec un projet et une FOSA. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ORG', 'name' => 'Organisation']);
        foreach (['CM', 'TD'] as $code) {
            $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', $code)->firstOrFail()->id, 'code' => "M-$code", 'name' => "Mission $code", 'is_active' => true]);
            $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => "P-$code", 'name' => "Projet $code"]);
            $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => "F-$code", 'name' => "FOSA $code", 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
            $facility->projects()->sync([$project->id]);
            $this->places[$code] = ['mission' => $mission, 'project' => $project, 'site' => app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility)];
        }
    }

    /** Un compte de ce rôle, dans ce pays. */
    private function user(string $role, string $country = 'CM', array $more = []): User
    {
        [$type, $id] = match ($role) {
            'sago_admin' => ['platform', null],
            'coordination_admin' => ['mission', $this->places[$country]['mission']->id],
            'project_admin' => ['project', $this->places[$country]['project']->id],
            default => ['site', $this->places[$country]['site']->id],
        };
        $user = User::factory()->create(['organization_id' => $type === 'platform' ? null : $this->organization->id, 'is_active' => true, 'must_change_password' => false, ...$more]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $type, 'scope_id' => $id]);

        return $user;
    }

    /** Le chef touche un bouton. */
    private function press(User $actor, string $type, string $id, string $key, bool $enabled): void
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => $actor);
        app(DelegatedRightsService::class)->set($request, $type, $id, $key, $enabled);
    }

    /** Le bouton doit être refusé. */
    private function assertRefused(User $actor, string $type, string $id, string $key): void
    {
        try {
            $this->press($actor, $type, $id, $key, false);
            $this->fail('Ce bouton aurait dû être refusé.');
        } catch (HttpException $error) {
            $this->assertContains($error->getStatusCode(), [403, 404]);
        }
    }

    /** Sans bouton touché, chaque rôle garde exactement les droits de son rôle. */
    public function test_nothing_changes_until_a_button_is_touched(): void
    {
        foreach (['sago_admin', 'coordination_admin', 'project_admin', 'site_admin', 'site_user'] as $role) {
            $expected = Role::where('code', $role)->firstOrFail()->permissions->pluck('code')->sort()->values()->all();
            $this->assertSame($expected, app(DelegatedRightsService::class)->permissions($this->user($role))->sort()->values()->all(), $role);
        }
    }

    /** Chaque bouton coupe vraiment ses droits, seulement à cet endroit, puis les rend. */
    public function test_every_button_cuts_and_gives_back_its_right(): void
    {
        foreach (['mission' => ['sago_admin', 'coordination_admin'], 'project' => ['coordination_admin', 'project_admin'], 'site' => ['project_admin', 'site_admin']] as $type => [$boss, $role]) {
            [$actor, $target, $elsewhere] = [$this->user($boss), $this->user($role), $this->user($role, 'TD')];
            $id = $this->places['CM'][$type]->id;
            foreach (array_keys(DelegableRights::labels($type)) as $key) {
                foreach (DelegableRights::codes($type, $key) as $code) {
                    $this->assertTrue($target->hasPermission($code), "$role devrait avoir $code au départ");
                }
                $this->press($actor, $type, $id, $key, false);
                foreach (DelegableRights::codes($type, $key) as $code) {
                    $this->assertFalse($target->hasPermission($code), "$key devrait couper $code");
                    $this->assertTrue($elsewhere->hasPermission($code), "$key ne devrait pas toucher l'autre endroit");
                }
                $this->press($actor, $type, $id, $key, true);
                foreach (DelegableRights::codes($type, $key) as $code) {
                    $this->assertTrue($target->hasPermission($code), "$key devrait rendre $code");
                }
            }
        }
    }

    /** L'Agent : on peut retirer un droit de son rôle, ou lui en ajouter un. */
    public function test_an_agent_can_lose_and_gain_a_right(): void
    {
        [$boss, $agent, $colleague] = [$this->user('site_admin'), $this->user('site_user'), $this->user('site_user')];
        $id = (string) $agent->id;
        $this->press($boss, 'user', $id, 'dispensations', false);
        $this->press($boss, 'user', $id, 'receipts', true);
        $this->assertFalse($agent->hasPermission('dispensations.manage'));
        $this->assertTrue($agent->hasPermission('receipts.manage'));
        $this->assertTrue($colleague->hasPermission('dispensations.manage'));
        $this->assertFalse($colleague->hasPermission('receipts.manage'));
    }

    /** Un droit coupé pour la FOSA l'est aussi pour ses Agents, même si leur chef l'avait allumé. */
    public function test_a_right_cut_for_the_site_is_cut_for_its_agents(): void
    {
        $agent = $this->user('site_user');
        $this->press($this->user('site_admin'), 'user', (string) $agent->id, 'receipts', true);
        $this->press($this->user('project_admin'), 'site', $this->places['CM']['site']->id, 'receipts', false);
        $this->assertFalse($agent->hasPermission('receipts.manage'));
    }

    /** Seul le chef direct, chez lui, et pas en lecture seule. */
    public function test_only_the_direct_manager_can_press(): void
    {
        [$mission, $project, $site] = [$this->places['CM']['mission']->id, $this->places['CM']['project']->id, $this->places['CM']['site']->id];
        $agent = (string) $this->user('site_user')->id;
        // Pas soi-même, pas son chef, pas deux niveaux plus bas.
        $this->assertRefused($this->user('coordination_admin'), 'mission', $mission, 'products');
        $this->assertRefused($this->user('sago_admin'), 'project', $project, 'facilities');
        $this->assertRefused($this->user('coordination_admin'), 'site', $site, 'batches');
        $this->assertRefused($this->user('project_admin'), 'user', $agent, 'receipts');
        $this->assertRefused($this->user('site_user'), 'user', $agent, 'receipts');
        // Pas chez le voisin.
        $this->assertRefused($this->user('coordination_admin', 'TD'), 'project', $project, 'facilities');
        $this->assertRefused($this->user('project_admin', 'TD'), 'site', $site, 'batches');
        $this->assertRefused($this->user('site_admin', 'TD'), 'user', $agent, 'receipts');
        // Pas en lecture seule, pas un bouton inventé, pas un droit d'administration pour un Agent.
        $this->assertRefused($this->user('coordination_admin', 'CM', ['read_only' => true]), 'project', $project, 'facilities');
        $this->assertRefused($this->user('sago_admin'), 'mission', $mission, 'kits');
        $this->assertRefused($this->user('site_admin'), 'user', $agent, 'accounts');
        $this->assertSame(0, DelegatedRight::count());
    }

    /** Chaque vrai changement est au journal ; appuyer deux fois ne l'écrit qu'une fois. */
    public function test_every_change_is_audited_once(): void
    {
        $sago = $this->user('sago_admin');
        $id = $this->places['CM']['mission']->id;
        $this->press($sago, 'mission', $id, 'products', true);
        $this->press($sago, 'mission', $id, 'products', false);
        $this->press($sago, 'mission', $id, 'products', false);
        $log = AuditLog::where('event', 'like', 'delegated_right.%')->sole();
        $this->assertSame(['delegated_right.disabled', $sago->id], [$log->event, $log->user_id]);
        $this->assertSame(['droit' => 'Gérer les produits', 'pour' => 'Mission CM', 'état' => 'Activé'], $log->old_values);
        $this->assertSame('Désactivé', $log->new_values['état']);
    }

    /** Le serveur refuse vraiment l'action, et le téléphone reçoit la bonne liste de droits. */
    public function test_the_server_refuses_and_the_phone_is_told(): void
    {
        $admin = $this->user('site_admin');
        $this->press($this->user('project_admin'), 'site', $this->places['CM']['site']->id, 'batches', false);
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/organizations/{$this->organization->id}/catalog/batches", [])->assertForbidden();
        $permissions = $this->getJson('/api/v1/auth/me')->assertOk()->json('user.permissions');
        $this->assertNotContains('batches.manage', $permissions);
        $this->assertContains('receipts.manage', $permissions);
    }

    /** Les kits : la Coordination les gère d'office, les autres non, et rien d'autre ne s'ouvre. */
    public function test_the_coordination_manages_kits_and_nothing_more(): void
    {
        // Les kits sont masqués en vrai : on les rallume ici pour garder leur code testé.
        config(['pharmacare_v1.features.kits' => true]);
        $url = "/organizations/{$this->organization->id}/catalog";
        $product = $this->organization->products()->create(['code' => 'P1', 'name' => 'Compresse', 'product_type' => 'consumable']);
        $kit = ['code' => 'KIT', 'name' => 'Kit pansement', 'product_ids' => [$product->id], 'quantities' => [$product->id => 4]];

        $this->actingAs($this->user('coordination_admin'));
        $this->followingRedirects()->get('/standard-lists')->assertOk()->assertSee(route('modules.kits'), false);
        $this->followRedirects = false;
        $this->get('/kits')->assertRedirect("$url?section=kits");
        $this->get("$url?section=kits")->assertOk()->assertSee('Créer un kit')->assertDontSee('list-version-sheet', false);
        $this->post("$url/kits", $kit)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('kits', ['code' => 'KIT']);
        $this->get("$url?section=suppliers")->assertForbidden();
        $this->post("$url/suppliers", ['code' => 'S', 'name' => 'S'])->assertForbidden();

        foreach ([$this->user('coordination_admin', 'CM', ['read_only' => true]), $this->user('project_admin'), $this->user('site_admin'), $this->user('site_user'), $this->user('sago_admin')] as $other) {
            $this->actingAs($other);
            $this->post("$url/kits", [...$kit, 'code' => 'AUTRE'])->assertForbidden();
            $this->assertFalse($other->hasPermission('kits.manage'));
        }
        $this->assertDatabaseMissing('kits', ['code' => 'AUTRE']);
    }

    /** Kits masqués : la fiche d'une Coordination ne parle plus de leur droit. */
    public function test_the_account_page_hides_the_kits_right(): void
    {
        $coordination = $this->user('coordination_admin')->load(['roles.permissions', 'devices']);
        $this->actingAs($this->user('sago_admin'));
        $page = fn () => view('users.show', ['managedUser' => $coordination])->render();
        $this->assertStringNotContainsString('Gérer les kits', $page());
        config(['pharmacare_v1.features.kits' => true]);
        $this->assertStringContainsString('Gérer les kits', $page());
    }

    /** Lot D2 : Sago voit les six boutons de la Coordination choisie, et les touche depuis ses Paramètres. */
    public function test_sago_presses_the_buttons_from_the_settings(): void
    {
        $mission = $this->places['CM']['mission'];
        $coordination = $this->user('coordination_admin');
        $this->actingAs($this->user('sago_admin'));
        $this->get('/profile/settings')->assertOk()->assertSee('Droits des Coordinations')->assertDontSee('role="switch"', false);
        $page = $this->get("/profile/settings?droits_pour={$mission->id}")->assertOk()->assertDontSee('kits');
        $this->assertSame(6, substr_count($page->getContent(), 'role="switch"'));

        $url = "/sago/coordinations/{$mission->id}/rights";
        $this->put("$url/products", ['enabled' => 0])->assertRedirect("/profile/settings?droits_pour={$mission->id}#droits");
        $this->assertFalse($coordination->hasPermission('products.manage'));
        $this->get("/profile/settings?droits_pour={$mission->id}")->assertSee('aria-checked="false"', false);
        $this->put("$url/products", ['enabled' => 1])->assertRedirect();
        $this->assertTrue($coordination->hasPermission('products.manage'));
        $this->put("$url/kits", ['enabled' => 0])->assertNotFound();
        $this->put("$url/products", [])->assertSessionHasErrors('enabled');
        $this->get('/sago/audit')->assertOk()->assertSee('Droits · Désactivation')->assertSee('Mission CM');
    }

    /** Lot D2 : personne d'autre que Sago ne voit ni n'utilise ces boutons. */
    public function test_nobody_else_presses_the_buttons_of_sago(): void
    {
        $url = "/sago/coordinations/{$this->places['CM']['mission']->id}/rights/products";
        foreach (['coordination_admin', 'project_admin', 'site_admin', 'site_user'] as $role) {
            $this->actingAs($this->user($role));
            $this->get('/profile/settings')->assertOk()->assertDontSee('Droits des Coordinations');
            $this->put($url, ['enabled' => 0])->assertForbidden();
        }
        $this->assertSame(0, DelegatedRight::count());
    }

    /** « Gérer les comptes » éteint : ni création (même avec un projet), ni suspension. */
    public function test_the_accounts_button_really_closes_everything(): void
    {
        $mission = $this->places['CM']['mission'];
        [$coordination, $target] = [$this->user('coordination_admin'), $this->user('project_admin')];
        $this->assertTrue($coordination->can('setActive', $target));
        $this->press($this->user('sago_admin'), 'mission', $mission->id, 'accounts', false);

        $this->actingAs($coordination);
        $this->post("/coordination/accounts/{$target->id}/suspend")->assertForbidden();
        // Page des projets : le bouton « Créer un Admin Projet » a disparu.
        $this->get(route('modules.projects'))->assertOk()->assertDontSee('project-admin-sheet', false);
        $this->assertTrue($target->fresh()->is_active);
        $this->post('/users', [])->assertForbidden();
        $url = "/organizations/{$this->organization->id}/projects";
        $project = ['mission_id' => $mission->id, 'code' => 'NOUVEAU', 'name' => 'Nouveau projet', 'status' => 'draft'];
        $this->post($url, [...$project, 'admin' => ['first_name' => 'Awa', 'last_name' => 'Essai', 'email' => 'awa@example.test']])->assertForbidden();
        $this->assertDatabaseMissing('projects', ['code' => 'NOUVEAU']);
        // Un projet sans compte reste possible : ce droit-là n'est pas coupé.
        $this->post($url, $project)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['code' => 'NOUVEAU']);
    }

    /** Lot D3 : la Coordination touche les quatre boutons de ses projets, et le retrouve dans son journal. */
    public function test_the_coordination_presses_the_buttons_from_its_settings(): void
    {
        $project = $this->places['CM']['project'];
        $admin = $this->user('project_admin');
        $this->actingAs($this->user('coordination_admin'));
        $page = $this->get('/profile/settings')->assertOk()->assertSee('Droits des Admin Projet')->assertDontSee('Projet TD');
        $this->assertSame(4, substr_count($page->getContent(), 'role="switch"'));

        // Couper la validation des inventaires prévient : seule la Coordination pourra encore la faire.
        $this->assertSame(1, substr_count($page->getContent(), 'seule votre Coordination pourra encore valider'));

        $url = "/coordination/projects/{$project->id}/rights";
        $this->put("$url/facilities", ['enabled' => 0])->assertRedirect("/profile/settings?droits_pour={$project->id}#droits");
        $this->assertFalse($admin->hasPermission('health_facilities.manage'));
        $mission = $this->places['CM']['mission'];
        $this->get("/organizations/{$this->organization->id}/missions/{$mission->id}?tab=journal")->assertOk()
            ->assertSee('désactivé le droit')->assertSee('« Gérer les FOSA » pour Projet CM');
        $this->put("$url/facilities", ['enabled' => 1])->assertRedirect();
        $this->assertTrue($admin->hasPermission('health_facilities.manage'));

        $this->put("$url/kits", ['enabled' => 0])->assertNotFound();
        // Le projet d'une autre Coordination, ou les boutons de Sago : non.
        $this->put("/coordination/projects/{$this->places['TD']['project']->id}/rights/facilities", ['enabled' => 0])->assertForbidden();
        $this->put("/sago/coordinations/{$mission->id}/rights/products", ['enabled' => 0])->assertForbidden();
    }

    /** Lot D3 : ni Sago, ni les niveaux du dessous, ni la lecture seule ne touchent ces boutons. */
    public function test_nobody_else_presses_the_buttons_of_the_coordination(): void
    {
        $url = "/coordination/projects/{$this->places['CM']['project']->id}/rights/facilities";
        $people = [$this->user('sago_admin'), $this->user('project_admin'), $this->user('site_admin'), $this->user('site_user'), $this->user('coordination_admin', 'CM', ['read_only' => true])];
        foreach ($people as $person) {
            $this->actingAs($person);
            $this->get('/profile/settings')->assertOk()->assertDontSee('Droits des Admin Projet');
            $this->put($url, ['enabled' => 0])->assertForbidden();
        }
        $this->assertSame(0, DelegatedRight::count());
    }

    /** Chaque bouton éteint ferme vraiment la porte à l'Admin Projet, sur le site et pour le téléphone. */
    public function test_a_cut_button_really_stops_the_project_admin(): void
    {
        [$boss, $admin, $agent] = [$this->user('coordination_admin'), $this->user('project_admin'), $this->user('site_user')];
        $project = $this->places['CM']['project']->id;
        $facility = HealthFacility::where('code', 'F-CM')->firstOrFail();
        foreach (['facilities', 'accounts', 'inventories', 'reports_export'] as $key) {
            $this->press($boss, 'project', $project, $key, false);
        }
        $org = "/organizations/{$this->organization->id}";
        $this->actingAs($admin);
        $this->post("$org/facilities", [])->assertForbidden();
        $this->put("$org/facilities/{$facility->id}", [])->assertForbidden();
        $this->delete("$org/facilities/{$facility->id}")->assertForbidden();
        $this->post('/users', [])->assertForbidden();
        $this->put("/users/{$agent->id}", [])->assertForbidden();
        $this->delete("/users/{$agent->id}")->assertForbidden();
        $this->post("/users/{$agent->id}/reset-password", [])->assertForbidden();
        $this->get('/reports/export?format=csv')->assertForbidden();
        // L'accueil ne promet plus « Gérer ».
        $this->get('/dashboard')->assertOk()->assertSee('Voir les FOSA')->assertDontSee('Gérer les FOSA');
        // Regarder reste permis.
        foreach (['/health-facilities', '/users', '/inventories', '/reports'] as $page) {
            $this->followingRedirects()->get($page)->assertOk();
        }
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1$org/facilities", [])->assertForbidden();
        $this->postJson('/api/v1/users', [])->assertForbidden();
        $this->assertTrue($agent->fresh()->is_active);
    }

    /** Lot D4 : l'Admin Projet touche les neuf boutons de ses FOSA. */
    public function test_the_project_admin_presses_the_buttons_of_its_facilities(): void
    {
        $site = $this->places['CM']['site'];
        [$fosa, $agent] = [$this->user('site_admin'), $this->user('site_user')];
        $this->actingAs($this->user('project_admin'));
        $page = $this->get('/profile/settings')->assertOk()->assertSee('Droits des FOSA')->assertSee('FOSA CM')->assertDontSee('FOSA TD');
        $this->assertSame(9, substr_count($page->getContent(), 'role="switch"'));

        $url = "/profile/rights/sites/{$site->id}";
        $this->put("$url/dispensations", ['enabled' => 0])->assertRedirect("/profile/settings?droits_pour={$site->id}#droits");
        $this->assertFalse($fosa->hasPermission('dispensations.manage'));
        $this->assertFalse($agent->hasPermission('dispensations.manage'));
        $this->put("$url/dispensations", ['enabled' => 1])->assertRedirect();
        $this->assertTrue($agent->hasPermission('dispensations.manage'));
        $this->put("$url/kits", ['enabled' => 0])->assertNotFound();
        $this->put("/profile/rights/sites/{$this->places['TD']['site']->id}/stocks", ['enabled' => 0])->assertForbidden();
    }

    /** Lot D4 : personne d'autre ne touche les boutons des FOSA. */
    public function test_nobody_else_presses_the_buttons_of_the_facilities(): void
    {
        $url = "/profile/rights/sites/{$this->places['CM']['site']->id}/stocks";
        foreach ([$this->user('sago_admin'), $this->user('coordination_admin'), $this->user('site_admin'), $this->user('site_user'), $this->user('project_admin', 'CM', ['read_only' => true])] as $person) {
            $this->actingAs($person);
            $this->get('/profile/settings')->assertOk()->assertDontSee('Droits des FOSA');
            $this->put($url, ['enabled' => 0])->assertForbidden();
        }
        $this->assertSame(0, DelegatedRight::count());
    }

    /** Le lien « Gérer les lots » disparaît avec le droit. */
    public function test_the_batches_link_disappears_with_the_right(): void
    {
        $fosa = $this->user('site_admin');
        $this->actingAs($fosa)->followingRedirects()->get('/stocks')->assertOk()->assertSee('Gérer les lots');
        $this->press($this->user('project_admin'), 'site', $this->places['CM']['site']->id, 'batches', false);
        $this->followingRedirects()->get('/stocks')->assertOk()->assertDontSee('Gérer les lots');
    }

    /** Un patient envoyé par le téléphone. L'âge dit depuis combien de secondes il attendait. */
    private function sendPatient(User $user, string $name, ?string $age, ?string $key = null): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/v1/organizations/{$this->organization->id}/patients", [
            'client_reference' => (string) \Illuminate\Support\Str::uuid(), 'code' => 'PAT-'.\Illuminate\Support\Str::random(6), 'first_name' => $name, 'last_name' => 'Fictif', 'sex' => 'female',
            'date_of_birth' => '1990-01-01', 'site_id' => $this->places['CM']['site']->id,
        ], array_filter(['Idempotency-Key' => $key ?? (string) \Illuminate\Support\Str::uuid(), 'X-Offline-Age' => $age], fn ($value) => $value !== null));
    }

    /** Lot D4 : le travail fait hors ligne AVANT la coupure est accepté et noté ; le reste est refusé clairement. */
    public function test_offline_work_done_before_the_cut_is_accepted(): void
    {
        $fosa = $this->user('site_admin');
        $this->press($this->user('project_admin'), 'site', $this->places['CM']['site']->id, 'patients', false);
        $this->travel(1)->hours();

        $this->sendPatient($fosa, 'Avant', '7200')->assertCreated();
        $log = AuditLog::where('event', 'delegated_right.late_work')->sole();
        $this->assertSame([$fosa->id, 'Gérer les patients'], [$log->user_id, $log->new_values['droit']]);

        // Fait après la coupure, sans âge (envoi en direct), trop vieux, ou âge inventé : refusé.
        foreach (['1800', null, (string) (31 * 86400), '-7200', '7200abc', '99999999'] as $age) {
            $this->sendPatient($fosa, 'Refus', $age)->assertForbidden()->assertJsonPath('message', 'Votre responsable a désactivé ce droit. Demandez-lui de le réactiver.');
        }
        $this->assertSame(1, \App\Models\Patient::count());
        $this->assertSame(1, AuditLog::where('event', 'delegated_right.late_work')->count());
        // L'âge ne donne jamais un droit que le rôle n'a pas, et n'ouvre pas le site.
        Sanctum::actingAs($this->user('site_user'));
        $this->postJson("/api/v1/organizations/{$this->organization->id}/catalog/batches", [], ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid(), 'X-Offline-Age' => '7200'])
            ->assertForbidden()->assertJsonPath('message', 'Action non autorisée.');
    }

    /** Le refus dit toujours pourquoi, même quand c'est la page elle-même qui vérifie le droit. */
    public function test_a_cut_right_is_explained_everywhere(): void
    {
        $site = $this->places['CM']['site']->id;
        $boss = $this->user('project_admin');
        $fosa = $this->user('site_admin');
        $words = 'Votre responsable a désactivé ce droit. Demandez-lui de le réactiver.';
        foreach (['receipts' => 'receipts', 'batches' => 'catalog/batches', 'stocks' => 'stocks/movements', 'quarantine' => 'stocks/holds', 'patients' => 'patients', 'inventories' => 'inventories', 'orders' => 'orders', 'dispensations' => 'prescriptions'] as $key => $url) {
            $this->press($boss, 'site', $site, $key, false);
            $this->actingAs($fosa->refresh())->post("/organizations/{$this->organization->id}/$url", [])->assertForbidden()->assertSee($words);
            $this->postJson("/organizations/{$this->organization->id}/$url", [])->assertForbidden()->assertJsonPath('message', $words);
        }
        // Un droit que son rôle n'a jamais eu : la phrase habituelle.
        $this->put("/profile/rights/sites/{$site}/stocks", ['enabled' => 1])->assertForbidden()->assertDontSee($words);
    }

    /** Déjà enregistré, réponse perdue, puis droit coupé : le renvoi ne crée ni doublon ni conflit. */
    public function test_a_lost_answer_before_the_cut_is_replayed(): void
    {
        $fosa = $this->user('site_admin');
        $boss = $this->user('project_admin');
        Sanctum::actingAs($fosa);
        $body = ['client_reference' => (string) \Illuminate\Support\Str::uuid(), 'code' => 'PAT-1', 'first_name' => 'Une', 'last_name' => 'Fois', 'sex' => 'female', 'date_of_birth' => '1990-01-01', 'site_id' => $this->places['CM']['site']->id];
        $headers = ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()];
        $url = "/api/v1/organizations/{$this->organization->id}/patients";
        $this->postJson($url, $body, $headers)->assertCreated();
        $this->travel(1)->hours();
        $this->press($boss, 'site', $this->places['CM']['site']->id, 'patients', false);
        $this->travel(1)->hours();
        $this->postJson($url, $body, [...$headers, 'X-Offline-Age' => '7200'])->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertSame(1, \App\Models\Patient::count());
    }

    /** Lot D5 : l'Admin FOSA touche les six boutons de chaque Agent, un compte à la fois. */
    public function test_the_facility_admin_presses_the_buttons_of_each_agent(): void
    {
        $agent = $this->user('site_user', 'CM', ['name' => 'Awa Agent', 'username' => 'awa']);
        $colleague = $this->user('site_user', 'CM', ['name' => 'Awa Agent', 'username' => 'awa2']);
        $this->user('site_user', 'TD', ['name' => 'Agent Voisin']);
        $this->user('site_user', 'CM', ['name' => 'Agent Parti', 'is_active' => false]);
        $boss = $this->user('site_admin', 'CM', ['name' => 'Chef Fosa']);
        $this->user('site_admin', 'CM', ['name' => 'Autre Chef']);
        $this->actingAs($boss);
        // Seulement ses Agents actifs : ni le voisin, ni un compte coupé, ni un autre Admin FOSA.
        $this->get('/profile/settings')->assertOk()->assertSee('Droits des Agents')->assertSee('Awa Agent (awa)')->assertSee('Awa Agent (awa2)')
            ->assertDontSee('Agent Voisin')->assertDontSee('Agent Parti')->assertDontSee('Autre Chef')->assertDontSee('role="switch"', false);
        $page = $this->get("/profile/settings?droits_pour={$agent->id}")->assertOk()->assertSee('Cette personne perd ce droit tout de suite.');
        $this->assertSame(6, substr_count($page->getContent(), 'role="switch"'));
        // Au départ : seulement ce que son rôle permet déjà.
        $this->assertSame(2, substr_count($page->getContent(), 'aria-checked="true"'));

        $url = "/profile/rights/agents/{$agent->id}";
        foreach (DelegableRights::labels('user') as $key => $label) {
            $code = DelegableRights::codes('user', $key)[0];
            $start = $agent->hasPermission($code);
            foreach ([! $start, $start] as $on) {
                $this->put("$url/$key", ['enabled' => (int) $on])->assertRedirect("/profile/settings?droits_pour={$agent->id}#droits");
                $this->assertSame($on, $agent->hasPermission($code), "$key devrait suivre le bouton");
                $this->assertSame($start, $colleague->hasPermission($code), "$key ne devrait pas toucher le collègue");
            }
        }
        $this->put("$url/accounts", ['enabled' => 1])->assertNotFound();
        $log = AuditLog::where('event', 'delegated_right.enabled')->firstOrFail();
        $this->assertSame([$boss->id, 'Awa Agent'], [$log->user_id, $log->new_values['pour']]);
    }

    /** Lot D5 : personne d'autre ne touche les boutons d'un Agent. */
    public function test_nobody_else_presses_the_buttons_of_an_agent(): void
    {
        $agent = $this->user('site_user');
        $other = $this->user('site_admin');
        $url = "/profile/rights/agents/{$agent->id}/receipts";
        foreach ([$agent, $this->user('sago_admin'), $this->user('coordination_admin'), $this->user('project_admin'), $this->user('site_admin', 'CM', ['read_only' => true])] as $person) {
            $this->actingAs($person);
            $this->get('/profile/settings')->assertOk()->assertDontSee('Droits des Agents');
            $this->put($url, ['enabled' => 1])->assertForbidden();
        }
        // L'Admin de la FOSA voisine ; et un Admin FOSA n'est pas un Agent.
        $this->actingAs($this->user('site_admin', 'TD'))->put($url, ['enabled' => 1])->assertForbidden();
        $this->actingAs($other)->put("/profile/rights/agents/{$this->user('site_admin')->id}/stocks", ['enabled' => 0])->assertForbidden();
        $this->put("/profile/rights/agents/{$other->id}/stocks", ['enabled' => 0])->assertForbidden();
        $this->assertSame(0, DelegatedRight::count());
    }

    /** Lot D5 : un droit coupé pour toute la FOSA ne se rend pas à un Agent, et la page dit pourquoi. */
    public function test_a_right_cut_for_the_facility_cannot_be_given_to_an_agent(): void
    {
        $agent = $this->user('site_user');
        $boss = $this->user('site_admin');
        $project = $this->user('project_admin');
        $site = $this->places['CM']['site']->id;
        $this->press($boss, 'user', (string) $agent->id, 'receipts', true);
        $this->press($project, 'site', $site, 'receipts', false);
        $words = DelegatedRightsService::SITE_CUT_MESSAGE;
        $url = "/profile/rights/agents/{$agent->id}/receipts";
        $page = $this->actingAs($boss)->get("/profile/settings?droits_pour={$agent->id}")->assertOk()->assertSee($words);
        $this->assertSame(1, substr_count($page->getContent(), ' disabled'), 'un seul bouton est bloqué');
        $this->put($url, ['enabled' => 1])->assertForbidden()->assertSee($words);
        $this->put($url, ['enabled' => 0])->assertForbidden();
        $this->assertFalse($agent->hasPermission('receipts.manage'));

        // L'Admin Projet le rend : l'Agent retrouve ce que son chef lui avait donné.
        $this->press($project, 'site', $site, 'receipts', true);
        $this->assertTrue($agent->hasPermission('receipts.manage'));
        $this->get("/profile/settings?droits_pour={$agent->id}")->assertOk()->assertDontSee($words);
    }

    /** Lot D5 : le serveur suit le bouton (site et téléphone), même pour un travail fait hors ligne avant. */
    public function test_the_server_follows_the_button_of_the_agent(): void
    {
        $agent = $this->user('site_user');
        $boss = $this->user('site_admin');
        $id = (string) $agent->id;
        $paths = ['receipts' => 'receipts', 'stocks' => 'stocks/movements', 'inventories' => 'inventories', 'orders' => 'orders', 'prescriptions' => 'prescriptions', 'dispensations' => 'dispensations'];
        foreach ($paths as $key => $path) {
            $api = "/api/v1/organizations/{$this->organization->id}/$path";
            $late = fn () => ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid(), 'X-Offline-Age' => '7200'];
            $given = app(DelegatedRightsService::class)->isOn('user', $id, $key);
            Sanctum::actingAs($agent);
            if (! $given) {
                $this->postJson($api, [])->assertForbidden()->assertJsonPath('message', 'Action non autorisée.');
                $this->press($boss, 'user', $id, $key, true);
            }
            // 422 : le droit est là, il manque seulement les cases à remplir.
            $this->postJson($api, [])->assertStatus(422);
            $this->press($boss, 'user', $id, $key, false);
            $this->travel(1)->hours();
            $this->postJson($api, [])->assertForbidden()->assertJsonPath('message', DelegatedRightsService::CUT_MESSAGE);
            // Sur le site aussi, avec la même phrase.
            $this->actingAs($agent)->post("/organizations/{$this->organization->id}/$path", [])->assertForbidden()->assertSee(DelegatedRightsService::CUT_MESSAGE);
            Sanctum::actingAs($agent);
            $this->postJson($api, [], $late())->assertStatus(422);
            $this->press($boss, 'user', $id, $key, true);
            $this->assertContains(DelegableRights::codes('user', $key)[0], $this->getJson('/api/v1/auth/me')->json('user.permissions'));
        }
    }

    /** Lot D5 : un droit donné autrefois au compte (ancienne délégation) se voit sur le bouton, et se retire. */
    public function test_an_old_delegation_is_taken_over_by_the_button(): void
    {
        $agent = $this->user('site_user');
        $agent->directPermissions()->attach(\App\Models\Permission::where('code', 'receipts.manage')->firstOrFail());
        $this->assertTrue(app(DelegatedRightsService::class)->isOn('user', (string) $agent->id, 'receipts'));
        $this->press($this->user('site_admin'), 'user', (string) $agent->id, 'receipts', false);
        $this->assertFalse($agent->hasPermission('receipts.manage'));
    }

    /** Lot D6 : sur le téléphone, chaque chef lit et touche les mêmes boutons que sur le site, et seulement les siens. */
    public function test_the_phone_gives_each_chief_the_same_buttons(): void
    {
        $agent = $this->user('site_user');
        $chiefs = [
            'sago_admin' => ['mission', $this->places['CM']['mission']->id, 'projects', 2],
            'coordination_admin' => ['project', $this->places['CM']['project']->id, 'facilities', 1],
            'project_admin' => ['site', $this->places['CM']['site']->id, 'batches', 1],
            'site_admin' => ['user', (string) $agent->id, 'dispensations', 1],
        ];
        foreach ($chiefs as $role => [$type, $id, $key, $count]) {
            Sanctum::actingAs($chief = $this->user($role));
            $panel = $this->getJson('/api/v1/profile/rights')->assertOk()->assertJsonPath('type', $type)->assertJsonCount($count, 'places');
            $place = collect($panel->json('places'))->firstWhere('id', $id);
            $this->assertSame(array_keys(DelegableRights::labels($type)), array_column($place['buttons'], 'key'));
            $url = "/api/v1/profile/rights/$type/$id";
            $this->putJson("$url/$key", ['enabled' => false])->assertOk()->assertJsonPath('message', 'Droit désactivé.')->assertJsonPath('right.id', "$type/$id/$key");
            $button = collect(collect($this->getJson('/api/v1/profile/rights')->json('places'))->firstWhere('id', $id)['buttons'])->firstWhere('key', $key);
            $this->assertFalse($button['on']);
            $this->assertSame($chief->name, $button['changed_by']);
            $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $button['changed_at']);
            $this->putJson("$url/$key", ['enabled' => true])->assertOk();
            $this->putJson("$url/inconnu", ['enabled' => true])->assertNotFound();
            $this->putJson("$url/$key", [])->assertStatus(422);
        }

        // Pas pour un Agent, ni en lecture seule, ni chez le voisin, ni deux niveaux plus bas.
        foreach ([$agent, $this->user('site_admin', 'CM', ['read_only' => true])] as $nobody) {
            Sanctum::actingAs($nobody);
            $this->getJson('/api/v1/profile/rights')->assertOk()->assertExactJson(['type' => null, 'places' => []]);
            $this->putJson("/api/v1/profile/rights/user/{$agent->id}/dispensations", ['enabled' => false])->assertForbidden();
        }
        foreach ([$this->user('site_admin', 'TD'), $this->user('project_admin'), $this->user('sago_admin')] as $other) {
            Sanctum::actingAs($other);
            $this->putJson("/api/v1/profile/rights/user/{$agent->id}/dispensations", ['enabled' => false])->assertForbidden();
        }
        $this->assertTrue($agent->hasPermission('dispensations.manage'));
    }

    /** Lot D6 : un bouton touché sans Internet s'applique plus tard, mais n'écrase pas un changement plus récent. */
    public function test_a_button_pressed_offline_never_overwrites_a_newer_change(): void
    {
        $agent = $this->user('site_user');
        $boss = $this->user('site_admin');
        $colleague = $this->user('site_admin');
        $url = "/api/v1/profile/rights/user/{$agent->id}/receipts";
        $late = fn (bool $on, int $age) => $this->putJson($url, ['enabled' => $on], ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid(), 'X-Offline-Age' => (string) $age]);
        $isOn = fn () => app(DelegatedRightsService::class)->isOn('user', (string) $agent->id, 'receipts');

        // Trois gestes sans Internet, envoyés d'un coup : le dernier gagne.
        Sanctum::actingAs($boss);
        $late(true, 300)->assertOk();
        $late(false, 200)->assertOk();
        $late(true, 100)->assertOk();
        $this->assertTrue($isOn());
        $this->assertArrayHasKey('fait sans Internet le', AuditLog::latest('id')->first()->new_values);

        // Un collègue a changé le bouton après le geste : le vieux geste est refusé, avec une phrase claire.
        $this->travel(1)->hours();
        Sanctum::actingAs($colleague);
        $this->putJson($url, ['enabled' => false])->assertOk();
        Sanctum::actingAs($boss);
        $late(true, 600)->assertStatus(409)->assertJsonPath('message', "Ce droit a été changé depuis par {$colleague->name}. Votre choix fait sans Internet n’a pas été appliqué.");
        $this->assertFalse($isOn());

        // Pareil si c'est lui-même, plus tard, avec Internet.
        $this->putJson($url, ['enabled' => true])->assertOk();
        $late(false, 600)->assertStatus(409);
        $this->assertTrue($isOn());

        // Un geste plus récent que le dernier changement passe.
        $this->travel(1)->hours();
        $late(false, 60)->assertOk();
        $this->assertFalse($isOn());
    }
}
