<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\LoginGuardService;
use App\Services\TwoFactorService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cinq erreurs : le compte reste bloqué, et la Coordination le débloque dans ses Paramètres. */
class LoginLockTest extends TestCase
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
        User::query()->update(['must_change_password' => false]);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /** Essaie d'entrer par le site. */
    private function enter(string $username, string $password)
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this->post('/login', ['login' => $username, 'password' => $password]);
    }

    /** Essaie d'entrer par le téléphone. */
    private function phone(string $username, string $password)
    {
        return $this->postJson('/api/v1/auth/login', ['login' => $username, 'password' => $password, 'device_name' => 'Essai', 'device_id' => '123e4567-e89b-12d3-a456-426614174000', 'platform' => 'android']);
    }

    public function test_the_account_stays_locked_until_the_coordination_unlocks_it(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->enter('fosa', 'faux')->assertSessionHasErrors(['login' => 'Identifiants incorrects.']);
        }
        // La cinquième erreur, faite sur le téléphone, compte avec celles du site.
        $this->phone('fosa', 'faux')->assertUnprocessable()->assertJsonPath('errors.login.0', LoginGuardService::LOCKED_MESSAGE);
        // Un an après, même avec le bon mot de passe, la porte est toujours fermée.
        $this->travel(1)->years();
        $this->enter('fosa', self::PASSWORD)->assertSessionHasErrors(['login' => LoginGuardService::LOCKED_MESSAGE]);
        $this->phone('fosa', self::PASSWORD)->assertUnprocessable();
        $this->assertSame(1, AuditLog::where('event', 'auth.locked')->count());

        $coord = $this->user('coord');
        $this->flushSession();
        $this->actingAs($coord)->get('/profile/settings')->assertOk()->assertSee('Comptes bloqués')->assertSee($this->user('fosa')->name)->assertSee('Bloqué depuis le')
            ->assertSee(route('coordination.accounts.unlock', $this->user('fosa')), false);
        $this->from('/profile/settings')->post(route('coordination.accounts.unlock', $this->user('fosa')))->assertRedirect('/profile/settings');
        $this->get('/profile/settings')->assertSee('Aucun compte bloqué.');
        $this->enter('fosa', self::PASSWORD)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user('fosa'));
    }

    public function test_a_good_entry_starts_the_count_again(): void
    {
        foreach ([1, 2] as $round) {
            for ($i = 1; $i <= 4; $i++) {
                $this->enter('agent', 'faux');
            }
            $this->enter('agent', self::PASSWORD)->assertSessionHasNoErrors();
            $this->assertSame(0, $this->user('agent')->failed_login_attempts);
        }
    }

    /** Toute une FOSA partage le même réseau : les erreurs de l'un ne gênent pas les autres. */
    public function test_many_people_of_the_same_network_can_enter(): void
    {
        for ($i = 0; $i < 20; $i++) {
            foreach (['agent', 'fosa'] as $username) {
                $this->phone($username, self::PASSWORD)->assertOk();
            }
        }
        for ($i = 0; $i < 6; $i++) {
            $this->phone('agent', 'faux')->assertUnprocessable();
        }
        $this->phone('fosa', self::PASSWORD)->assertOk();
    }

    /** Les mauvais codes comptent aussi, et ajoutent aux mauvais mots de passe. */
    public function test_wrong_codes_lock_the_account_too(): void
    {
        $user = $this->user('projet');
        $two = app(TwoFactorService::class);
        $two->begin($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->assertTrue($user->fresh()->hasTwoFactor());
        for ($i = 0; $i < 3; $i++) {
            $this->enter('projet', 'faux');
        }
        $this->enter('projet', self::PASSWORD)->assertRedirect(route('two-factor.challenge'));
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertRedirect(route('login'))->assertSessionHasErrors(['login' => LoginGuardService::LOCKED_MESSAGE]);
        $this->assertTrue(app(LoginGuardService::class)->isLocked($user->fresh()));
    }

    /** Deux essais au même instant : la base compte les deux, même avec une copie ancienne du compte. */
    public function test_errors_at_the_same_moment_are_all_counted(): void
    {
        $copies = [];
        for ($i = 0; $i < 5; $i++) {
            $copies[] = $this->user('agent');
        }
        $results = array_map(fn (User $copy) => app(LoginGuardService::class)->recordFailure($copy), $copies);
        $this->assertSame([false, false, false, false, true], $results);
    }

    public function test_the_settings_card_is_only_for_the_coordination(): void
    {
        foreach (['fosa', 'agent.vie'] as $username) {
            $this->user($username)->update(['failed_login_attempts' => 5, 'locked_until' => LoginGuardService::FOREVER]);
        }
        // Une autre organisation : on ne voit pas son compte.
        $this->actingAs($this->user('coord'))->get('/profile/settings')->assertSee($this->user('fosa')->username)->assertDontSee('>agent.vie<', false);
        // La lecture seule voit, sans interrupteur.
        $this->flushSession();
        $this->actingAs($this->user('coord.lecture'))->get('/profile/settings')->assertOk()->assertSee('Comptes bloqués')->assertDontSee('title="Débloquer"', false);
        foreach (['sago', 'projet', 'agent'] as $username) {
            $this->flushSession();
            $this->actingAs($this->user($username))->get('/profile/settings')->assertOk()->assertDontSee('Comptes bloqués');
        }
    }

    public function test_the_phone_receives_the_locked_accounts(): void
    {
        $this->user('fosa')->update(['failed_login_attempts' => 5, 'locked_until' => LoginGuardService::FOREVER]);
        foreach (['coord' => true, 'coord.lecture' => false] as $username => $canAct) {
            $this->app['auth']->forgetGuards();
            $token = $this->user($username)->createToken('essai')->plainTextToken;
            $this->withToken($token)->getJson('/api/v1/coordination/overview')->assertOk()
                ->assertJsonCount(1, 'blocked')->assertJsonPath('blocked.0.username', 'fosa')->assertJsonPath('blocked.0.can_act', $canAct);
        }
    }

    public function test_the_server_command_unlocks_the_sago_admin(): void
    {
        $this->user('sago')->update(['failed_login_attempts' => 5, 'locked_until' => LoginGuardService::FOREVER]);
        $this->artisan('pharmacare:debloquer', ['identifiant' => 'personne'])->assertFailed();
        $this->artisan('pharmacare:debloquer', ['identifiant' => 'SAGO'])->expectsOutputToContain('débloqué')->assertSuccessful();
        $this->assertNull($this->user('sago')->locked_until);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.unlocked']);
        $this->artisan('pharmacare:debloquer', ['identifiant' => 'sago'])->expectsOutputToContain('n’est pas bloqué')->assertSuccessful();
    }
}
