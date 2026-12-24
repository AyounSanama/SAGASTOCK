<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoginGuardService;
use App\Services\SuspiciousActivityService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Débloquer ou désactiver un compte, activités suspectes, désarchivage, menus à trois points. */
class AccountUnlockAndAlertsTest extends TestCase
{
    use RefreshDatabase;

    /** Un mot de passe inventé, seulement pour ces essais. */
    private const PASSWORD = 'Essai-Secret#2026';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SAGASTOCK_TEST_PASSWORD='.self::PASSWORD);
        $_ENV['SAGASTOCK_TEST_PASSWORD'] = $_SERVER['SAGASTOCK_TEST_PASSWORD'] = self::PASSWORD;
        $this->seed(DatabaseSeeder::class);
        $this->seed(TestAccountsSeeder::class);
        // Ces comptes ont déjà choisi leur mot de passe.
        User::query()->update(['must_change_password' => false]);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /** Une autre personne arrive : on repart d'une visite toute neuve. */
    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    private function lock(string $username): User
    {
        $user = $this->user($username);
        $user->update(['failed_login_attempts' => 5, 'locked_until' => now()->addMinutes(15)]);

        return $user;
    }

    public function test_five_errors_lock_the_account_and_sago_unlocks_it(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'coord', 'password' => 'faux']);
            $this->travel(20)->seconds();
        }
        $this->assertTrue($this->user('coord')->locked_until->isFuture());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.locked', 'user_id' => $this->user('coord')->id]);

        $sago = $this->user('sago');
        $this->as($sago)->get('/sago/audit?tab=blocked')->assertOk()->assertSee($this->user('coord')->email)->assertSee('Débloquer');
        $this->as($sago)->get('/sago/audit?tab=suspicious')->assertOk()->assertSee('Compte bloqué après 5 erreurs');
        $this->as($sago)->post(route('sago.accounts.unlock', $this->user('coord')))->assertRedirect();

        $this->assertNull($this->user('coord')->locked_until);
        $this->assertSame(0, $this->user('coord')->failed_login_attempts);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.unlocked', 'user_id' => $sago->id, 'auditable_id' => (string) $this->user('coord')->id]);
        $this->post('/logout');
        $this->post('/login', ['login' => 'coord', 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user('coord'));
    }

    public function test_sago_disables_and_reactivates_a_coordination_account(): void
    {
        $sago = $this->user('sago');
        $this->as($sago)->post(route('sago.accounts.suspend', $this->user('coord')))->assertRedirect();
        $this->assertFalse($this->user('coord')->is_active);
        // Désactivé, le compte reste visible : on peut le réactiver.
        $this->as($sago)->get('/sago/audit?tab=blocked')->assertOk()->assertSee($this->user('coord')->email)->assertSee('Réactiver');
        $this->as($sago)->post(route('sago.accounts.reactivate', $this->user('coord')))->assertRedirect();
        $this->assertTrue($this->user('coord')->is_active);
    }

    /** L'Admin Sago s'occupe des Coordinations seulement, et jamais de lui-même. */
    public function test_sago_cannot_act_on_other_roles_or_on_itself(): void
    {
        foreach (['projet', 'fosa', 'agent', 'sago'] as $username) {
            $target = $this->lock($username);
            foreach (['unlock', 'suspend'] as $action) {
                $this->as($this->user('sago'))->post(route("sago.accounts.$action", $target))->assertForbidden();
            }
            $this->assertTrue($target->fresh()->is_active);
            $this->assertNotNull($target->fresh()->locked_until);
        }
    }

    public function test_coordination_unlocks_its_project_and_site_accounts(): void
    {
        $coord = $this->user('coord');
        foreach (['projet', 'fosa', 'agent', 'coord.lecture'] as $username) {
            $target = $this->lock($username);
            $this->as($coord)->post(route('coordination.accounts.unlock', $target))->assertRedirect();
            $this->assertNull($target->fresh()->locked_until, $username);
        }
    }

    /** Une autre mission ou une autre organisation : le compte n'existe pas pour elle. */
    public function test_coordination_cannot_reach_accounts_of_another_scope(): void
    {
        $this->lock('projet');
        $this->lock('agent.vie');
        foreach ([['coord.tchad', 'projet'], ['coord.vie', 'projet'], ['coord', 'agent.vie'], ['coord', 'coord.vie'], ['coord', 'sago']] as [$actor, $target]) {
            $this->as($this->user($actor))->post(route('coordination.accounts.unlock', $this->user($target)))->assertNotFound();
        }
        $this->assertNotNull($this->user('projet')->locked_until);
    }

    public function test_read_only_and_lower_roles_cannot_unlock(): void
    {
        $target = $this->lock('agent');
        foreach (['coord.lecture', 'projet', 'fosa'] as $actor) {
            $this->assertContains($this->as($this->user($actor))->post(route('coordination.accounts.unlock', $target))->status(), [403, 404], $actor);
            $this->assertSame(403, $this->as($this->user($actor))->post(route('sago.accounts.unlock', $target))->status(), $actor);
        }
        $this->assertNotNull($target->fresh()->locked_until);
    }

    public function test_coordination_journal_shows_only_its_own_blocked_accounts(): void
    {
        $this->lock('projet');
        $this->lock('agent.vie');
        AuditLog::create(['user_id' => $this->user('projet')->id, 'event' => 'auth.locked', 'ip_address' => '10.0.0.1']);
        AuditLog::create(['user_id' => $this->user('agent.vie')->id, 'event' => 'auth.locked', 'ip_address' => '10.0.0.2']);
        $coord = $this->user('coord');
        $mission = Mission::findOrFail($coord->roles()->first()->pivot->scope_id);
        $url = route('organizations.missions.show', [$mission->organization_id, $mission, 'tab' => 'journal']);
        $this->as($coord)->get($url)->assertOk()->assertSee('Comptes bloqués')->assertSee('Débloquer')
            ->assertSee($this->user('projet')->email)->assertDontSee($this->user('agent.vie')->email);
        // La lecture seule voit, mais n'a aucun bouton.
        $this->as($this->user('coord.lecture'))->get($url)->assertOk()->assertSee($this->user('projet')->email)->assertDontSee('Débloquer');
    }

    public function test_suspicious_activity_rules(): void
    {
        $add = fn (string $event, ?string $username, string $ip) => AuditLog::create(['event' => $event, 'user_id' => $username ? $this->user($username)->id : null, 'ip_address' => $ip]);
        $types = fn () => app(SuspiciousActivityService::class)->alerts($this->user('sago'))->pluck('type')->sort()->values()->all();
        $add('auth.login_failed', 'coord', '1.1.1.1');
        $add('auth.login_failed', 'coord', '1.1.1.1');
        $this->assertSame([], $types());
        $add('auth.login_failed', 'coord', '1.1.1.1');
        $this->assertSame(['failures'], $types());
        $add('auth.login', 'coord', '1.1.1.1');
        $this->assertSame(['entry_after_failures', 'failures'], $types());
        $add('auth.login_failed', 'projet', '1.1.1.1');
        $add('auth.login_failed', 'fosa', '1.1.1.1');
        $this->assertSame(['address', 'entry_after_failures', 'failures'], $types());
        for ($i = 0; $i < 5; $i++) {
            $add('auth.unknown_login', null, '2.2.2.2');
        }
        $this->assertContains('unknown', $types());
        // Après 8 jours, tout cela est ancien.
        $this->travel(9)->days();
        $this->assertSame([], $types());
    }

    /** Un identifiant inconnu est compté, mais ce qui a été tapé n'est jamais recopié. */
    public function test_unknown_login_is_recorded_without_the_typed_text(): void
    {
        $this->post('/login', ['login' => 'MonMotDePasse!', 'password' => 'x']);
        $log = AuditLog::where('event', 'auth.unknown_login')->sole();
        $this->assertNull($log->user_id);
        $this->assertStringNotContainsString('MonMotDePasse', json_encode($log->toArray()));
    }

    public function test_api_offers_the_same_actions_with_the_same_limits(): void
    {
        $this->lock('coord');
        $this->lock('projet');
        $as = fn (string $username) => ['Authorization' => 'Bearer '.$this->user($username)->createToken('essai')->plainTextToken, 'Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()];
        $answer = $this->withHeaders($as('sago'))->getJson('/api/v1/security/alerts')->assertOk();
        $this->assertCount(2, $answer->json('blocked'));
        $this->assertSame([true, false], collect($answer->json('blocked'))->sortBy(fn ($row) => $row['username'])->pluck('can_act')->values()->all());
        $this->withHeaders($as('sago'))->postJson('/api/v1/security/accounts/'.$this->user('coord')->id.'/unlock')->assertOk();
        $this->withHeaders($as('sago'))->postJson('/api/v1/security/accounts/'.$this->user('projet')->id.'/unlock')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($as('coord'))->getJson('/api/v1/security/alerts')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($as('coord'))->postJson('/api/v1/coordination/accounts/'.$this->user('projet')->id.'/unlock')->assertOk();
        $this->assertSame(0, LoginGuardService::onlyLocked(User::query())->count());
    }

    public function test_sago_menu_hides_missions_and_archives_can_come_back(): void
    {
        $sago = $this->user('sago');
        $coord = $this->user('coord');
        $mission = Mission::findOrFail($coord->roles()->first()->pivot->scope_id);
        $organization = Organization::findOrFail($mission->organization_id);

        $this->as($sago)->get(route('configuration.organization'))->assertOk()->assertDontSee('Voir les missions')->assertSee('data-action-menu', false);
        // Une coordination archivée.
        $mission->delete();
        $this->as($sago)->get(route('configuration.organization'))->assertSee('Désarchiver')->assertSee($mission->name);
        $this->as($sago)->post(route('sago.coordinations.restore', $mission->id))->assertRedirect();
        $this->assertNotSoftDeleted($mission);
        // Seul l'Admin Sago passe par cette porte.
        $mission->delete();
        $this->as($coord)->post(route('sago.coordinations.restore', $mission->id))->assertForbidden();
        $this->assertSoftDeleted($mission);
        $mission->restore();
        // Une organisation archivée : ses comptes perdent l'accès, puis le retrouvent.
        $this->as($sago)->delete(route('configuration.organization.archive', $organization))->assertRedirect();
        $this->as($sago)->get(route('configuration.organization'))->assertSee('Désarchiver')->assertSee($organization->name);
        $this->as($coord)->post(route('organizations.restore', $organization->id));
        $this->assertSoftDeleted($organization);
        $this->as($sago)->post(route('organizations.restore', $organization->id))->assertRedirect();
        $this->assertNotSoftDeleted($organization);
        $this->assertTrue($organization->fresh()->is_active);
        $this->assertNull(\App\Http\Middleware\EnsureAccountIsActive::blockingReason($coord->fresh()));
    }
}
