<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Role;
use App\Models\User;
use App\Services\AppSettingsService;
use App\Services\TwoFactorService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Paramètres, mode sombre, double authentification et journal d'audit. */
class SettingsAndTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    /** Un mot de passe inventé, seulement pour ces essais. */
    private const PASSWORD = 'Essai-Secret#2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function account(string $role = 'sago_admin', string $scope = 'platform'): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scope, 'scope_id' => null]);

        return $user;
    }

    /** Le code que le téléphone de la personne afficherait maintenant. */
    private function phoneCode(User $user, int $shift = 0): string
    {
        return app(TwoFactorService::class)->codeAt($user->fresh()->two_factor_secret, intdiv(now()->getTimestamp(), 30) + $shift);
    }

    /** Une personne déjà protégée, avec ses codes de secours. */
    private function protectedAccount(): array
    {
        $user = $this->account();
        app(TwoFactorService::class)->begin($user);
        $codes = app(TwoFactorService::class)->confirm($user, $this->phoneCode($user));
        // Le temps passe : le code suivant est un code tout neuf.
        $this->travel(2)->minutes();

        return [$user, $codes];
    }

    private function apiLogin(User $user, array $extra = [])
    {
        return $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::PASSWORD,
            'device_name' => 'Essai', 'device_id' => (string) Str::uuid(), 'platform' => 'android', ...$extra]);
    }

    /** Les exemples officiels de la norme RFC 6238 donnent bien les codes attendus. */
    public function test_codes_match_the_official_examples(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, app(TwoFactorService::class)->codeAt($secret, intdiv($time, 30)));
        }
    }

    public function test_the_top_bar_has_a_language_list_and_no_online_light(): void
    {
        $this->actingAs($this->account())->get('/profile/settings')->assertOk()
            ->assertSee('<select name="locale"', false)->assertSee('data-theme-toggle', false)
            ->assertSee(route('settings.show'), false)
            ->assertDontSee('data-connection-status', false)->assertDontSee('topbar-locale-option', false);
    }

    public function test_the_theme_is_saved_and_follows_the_person_to_the_phone(): void
    {
        $user = $this->account();
        $this->actingAs($user)->postJson('/profile/theme', ['theme' => 'dark'])->assertNoContent();
        $this->get('/profile/settings')->assertSee('window.PC_THEME = "dark"', false);
        $this->postJson('/profile/theme', ['theme' => 'rose'])->assertUnprocessable();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.theme_preference', 'dark');
    }

    public function test_the_admin_chooses_the_starting_theme_and_language_for_everyone(): void
    {
        $admin = $this->account();
        $this->actingAs($admin)->put('/sago/application-settings', ['default_locale' => 'en', 'default_theme' => 'dark'])->assertSessionHasNoErrors();
        // Une nouvelle personne commence en anglais et en sombre ; un choix déjà fait n'est pas touché.
        $new = User::create(['name' => 'Nouvelle Personne', 'email' => 'nouvelle@example.test', 'password' => self::PASSWORD]);
        $this->assertSame('en', $new->fresh()->preferred_locale);
        $this->assertSame('dark', app(AppSettingsService::class)->themeFor($new));
        $this->assertSame('fr', $admin->fresh()->preferred_locale ?? 'fr');
        $this->assertDatabaseHas('audit_logs', ['event' => 'application_settings.updated', 'user_id' => $admin->id]);
    }

    public function test_only_the_admin_opens_global_settings_and_the_audit_log(): void
    {
        $other = $this->account('coordination_admin', 'mission');
        $this->actingAs($other)->get('/profile/settings')->assertOk()->assertDontSee('id="application"', false);
        $this->put('/sago/application-settings', ['default_locale' => 'en', 'default_theme' => 'dark'])->assertForbidden();
        $this->get('/sago/audit')->assertForbidden();
        $this->assertDatabaseCount('app_settings', 0);
    }

    public function test_turning_it_on_needs_the_password_then_a_code_and_stores_nothing_readable(): void
    {
        $user = $this->account();
        $this->actingAs($user)->post('/profile/two-factor', ['current_password' => 'faux'])->assertSessionHasErrors('current_password');
        $this->assertNull($user->fresh()->two_factor_secret);

        $this->post('/profile/two-factor', ['current_password' => self::PASSWORD])->assertRedirect();
        $this->get('/profile/settings')->assertOk()->assertSee('<svg', false);
        // Une clé préparée ne bloque pas encore la connexion.
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->post('/profile/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/profile/two-factor/confirm', ['code' => $this->phoneCode($user)])->assertOk()->assertSee('Vos codes de secours');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString($user->fresh()->two_factor_secret, $row->two_factor_secret);
        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());
        $this->assertDatabaseHas('audit_logs', ['event' => 'two_factor.enabled', 'user_id' => $user->id]);
    }

    public function test_web_login_asks_for_the_code_and_a_code_works_only_once(): void
    {
        [$user] = $this->protectedAccount();
        $this->post('/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        // Le mot de passe seul n'ouvre rien.
        $this->assertGuest();
        $this->get('/profile')->assertRedirect(route('login'));
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = $this->phoneCode($user);
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post('/login', ['login' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_page_is_closed_without_the_password_first(): void
    {
        [$user] = $this->protectedAccount();
        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
        $this->post('/two-factor-challenge', ['code' => $this->phoneCode($user)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_five_wrong_codes_lock_the_account_even_if_the_password_is_retyped(): void
    {
        [$user] = $this->protectedAccount();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        foreach (range(1, 5) as $try) {
            $this->post('/login', ['login' => $user->email, 'password' => self::PASSWORD]);
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }
        $this->assertTrue($user->fresh()->locked_until->isFuture());
        $this->post('/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_a_recovery_code_opens_once(): void
    {
        [$user, $codes] = $this->protectedAccount();
        $this->assertCount(8, $codes);
        $this->apiLogin($user, ['two_factor_code' => $codes[0]])->assertOk();
        $this->apiLogin($user, ['two_factor_code' => $codes[0]])->assertUnprocessable();
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_the_phone_login_asks_for_the_code(): void
    {
        [$user] = $this->protectedAccount();
        $this->apiLogin($user)->assertForbidden()->assertJsonPath('code', 'two_factor_required')->assertJsonMissingPath('token');
        $this->apiLogin($user, ['two_factor_code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->assertSame(0, $user->tokens()->count());
        $this->apiLogin($user, ['two_factor_code' => $this->phoneCode($user)])->assertOk()->assertJsonPath('user.two_factor_enabled', true);
    }

    public function test_the_phone_can_turn_it_on_and_off_without_leaving_a_copy_of_the_secret(): void
    {
        $user = $this->account();
        $token = $this->apiLogin($user)->assertOk()->json('token');
        $headers = ['Authorization' => "Bearer $token", 'Idempotency-Key' => (string) Str::uuid()];
        $this->postJson('/api/v1/auth/two-factor', ['current_password' => 'faux'], $headers)->assertUnprocessable();
        $secret = $this->postJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD], $headers)->assertOk()->json('secret');
        $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => $this->phoneCode($user)], $headers)->assertOk()->assertJsonCount(8, 'recovery_codes');
        $this->assertDatabaseCount('api_idempotency_keys', 0);
        $this->assertSame(0, AuditLog::where('new_values', 'like', "%$secret%")->count());

        $this->travel(2)->minutes();
        $this->deleteJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD, 'code' => '000000'], $headers)->assertUnprocessable();
        $this->deleteJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD, 'code' => $this->phoneCode($user)], $headers)->assertOk();
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_the_admin_cannot_force_everyone_before_being_protected(): void
    {
        $body = ['default_locale' => 'fr', 'default_theme' => 'light', 'two_factor_required' => '1'];
        $this->actingAs($this->account())->put('/sago/application-settings', $body)->assertSessionHasErrors('two_factor_required');
        $this->assertFalse(app(AppSettingsService::class)->twoFactorRequired());

        [$admin] = $this->protectedAccount();
        // On change de personne : on repart d'une visite toute neuve.
        $this->flushSession();
        $this->actingAs($admin)->put('/sago/application-settings', $body)->assertSessionHasNoErrors();
        $this->assertTrue(app(AppSettingsService::class)->twoFactorRequired());
        // L'administrateur continue normalement.
        $this->get('/sago/audit')->assertOk();
    }

    public function test_when_mandatory_an_unprotected_person_only_reaches_their_settings(): void
    {
        app(AppSettingsService::class)->save(['two_factor_required' => '1']);
        $user = $this->account('coordination_admin', 'mission');
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('settings.show'));
        $this->get('/profile/settings')->assertOk();

        app('auth')->forgetGuards();
        $token = $this->apiLogin($user)->assertOk()->assertJsonPath('user.two_factor_setup_required', true)->json('token');
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/notifications', ['Authorization' => "Bearer $token"])->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer $token"])->assertOk();
    }

    public function test_the_audit_log_filters_and_never_shows_health_data(): void
    {
        $admin = $this->account();
        AuditLog::create(['user_id' => $admin->id, 'event' => 'project.created', 'new_values' => ['name' => 'Projet Essai']]);
        AuditLog::create(['user_id' => $admin->id, 'event' => 'patient.created', 'auditable_type' => Patient::class, 'auditable_id' => 'x', 'new_values' => ['name' => 'Patient Secret']]);

        $this->actingAs($admin)->get('/sago/audit')->assertOk()->assertSee('Projets · Création')->assertSee('Projet Essai')->assertDontSee('Patient Secret');
        $this->get('/sago/audit?family=mission')->assertOk()->assertDontSee('Projet Essai');
        $this->get('/sago/audit?search=personne-inconnue')->assertOk()->assertSee('Aucune action trouvée');
        $this->get('/sago/audit?from=pas-une-date')->assertSessionHasErrors('from');
        $this->get('/sago/dashboard')->assertSee(route('sago.audit'), false);
    }

    public function test_logins_are_written_in_the_audit_log(): void
    {
        $user = $this->account();
        $this->post('/login', ['login' => $user->email, 'password' => 'faux']);
        $this->post('/login', ['login' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/logout');
        $this->assertSame(['auth.login_failed', 'auth.login', 'auth.logout'], AuditLog::where('user_id', $user->id)->orderBy('id')->pluck('event')->all());
        // Le mot de passe tapé n'est jamais écrit.
        $this->assertSame(0, AuditLog::where('new_values', 'like', '%'.self::PASSWORD.'%')->count());
    }

    public function test_another_admin_role_reads_only_its_own_people(): void
    {
        $outsider = $this->account();
        AuditLog::create(['user_id' => $outsider->id, 'event' => 'project.created']);
        $reader = $this->account('coordination_admin', 'mission');
        $this->assertSame(0, app(\App\Services\AuditTrailService::class)->query($reader)->where('user_id', $outsider->id)->count());
    }
}
