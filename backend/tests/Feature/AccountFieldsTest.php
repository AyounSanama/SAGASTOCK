<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\KnownPasswords;
use App\Support\PasswordPolicy;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Lot F2 : les mêmes règles pour tous les formulaires de compte. */
class AccountFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    private Project $project;

    private User $coordination;

    /** Prépare une coordination au Cameroun, avec un projet. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $cameroon = Country::where('iso2', 'CM')->firstOrFail();
        $this->organization = Organization::create(['code' => 'ONG-F2', 'name' => 'ONG F2', 'is_active' => true]);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => $cameroon->id, 'code' => 'CM-F2', 'name' => 'Mission F2', 'is_active' => true]);
        $this->project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'P-F2', 'name' => 'Projet F2', 'status' => 'active', 'is_active' => true]);
        $this->coordination = User::factory()->create(['organization_id' => $this->organization->id, 'username' => 'coord.f2']);
        $this->coordination->roles()->attach(Role::where('code', 'coordination_admin')->firstOrFail(), ['scope_type' => 'mission', 'scope_id' => $this->mission->id]);
    }

    /** Un compte d'Admin Projet bien rempli, comme l'envoie le téléphone. */
    private function payload(array $changes = []): array
    {
        return [
            'name' => 'Awa Test', 'first_name' => 'Awa', 'last_name' => 'Test', 'username' => 'awa.test', 'email' => 'awa@exemple.org',
            'role_id' => Role::where('code', 'project_admin')->value('id'), 'scope_type' => 'project', 'scope_id' => $this->project->id,
            ...$changes,
        ];
    }

    /** Envoie le compte par l'API. */
    private function send(array $changes = [])
    {
        return $this->actingAs($this->coordination, 'sanctum')->postJson('/api/v1/users', $this->payload($changes));
    }

    public function test_the_input_is_tidied_and_the_country_code_is_added(): void
    {
        $this->send([
            'name' => "  Awa \u{200B}  Test ", 'first_name' => "Awa\u{200B}", 'username' => ' AWA.Test ', 'email' => ' Awa@Exemple.ORG ',
            'phone' => '699 11 22 33', 'address' => "Rue 12,\n  Yaoundé",
        ])->assertCreated();

        $user = User::where('email', 'awa@exemple.org')->firstOrFail();
        $this->assertSame(['Awa Test', 'Awa', 'awa.test', '+237 699112233', 'Rue 12, Yaoundé'], [$user->name, $user->first_name, $user->username, $user->phone, $user->address]);
        $this->assertTrue($user->must_change_password);
    }

    public function test_phone_and_address_are_optional(): void
    {
        $this->send(['phone' => '', 'address' => ''])->assertCreated();
        $user = User::where('username', 'awa.test')->firstOrFail();
        $this->assertNull($user->phone);
        $this->assertNull($user->address);
    }

    public function test_bad_values_are_refused_with_a_sentence(): void
    {
        foreach (['email' => 'a@b', 'phone' => 'appelez-moi', 'name' => '<script>alert(1)</script>', 'username' => 'awa test', 'address' => '<b>Rue</b>'] as $field => $value) {
            $this->send([$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseMissing('users', ['email' => 'awa@exemple.org']);
    }

    public function test_the_same_email_in_capitals_is_the_same_account(): void
    {
        $this->send()->assertCreated();
        $this->send(['email' => 'AWA@EXEMPLE.ORG', 'username' => 'autre'])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_a_typed_password_is_always_changed_at_first_login(): void
    {
        $this->send(['password' => 'Tabouret#48', 'password_confirmation' => 'Tabouret#48', 'must_change_password' => false])->assertCreated();
        $this->assertTrue(User::where('username', 'awa.test')->firstOrFail()->must_change_password);
    }

    public function test_known_and_too_long_passwords_are_refused(): void
    {
        $ok = fn (string $password) => Validator::make(['password' => $password], ['password' => [PasswordPolicy::rule()]])->passes();
        foreach (['Password1!', 'P@ssw0rd2026#', 'Azerty123!', '@zertY123!', 'Motdepasse#1', 'PharmaCare2026!'] as $known) {
            $this->assertTrue(KnownPasswords::contains($known), $known);
            $this->assertFalse($ok($known), $known);
        }
        $this->assertTrue($ok('Tabouret#48'));
        $this->assertTrue($ok('Aa1!'.str_repeat('x', 68)));
        $this->assertFalse($ok('Aa1!'.str_repeat('x', 69)));
    }

    public function test_phone_numbers_follow_the_country(): void
    {
        $this->assertSame('+237 699112233', PhoneNumber::normalize('699 11 22 33', 'CM'));
        $this->assertSame('+237 699112233', PhoneNumber::normalize('237 699 11 22 33', 'CM'));
        $this->assertSame('+237 699112233', PhoneNumber::normalize('00237-699-112-233', 'TD'));
        $this->assertSame('+33 612345678', PhoneNumber::normalize('06 12 34 56 78', 'FR'));
        // En Côte d'Ivoire, le 0 fait partie du numéro.
        $this->assertSame('+225 0712345678', PhoneNumber::normalize('07 12 34 56 78', 'CI'));
        $this->assertNull(PhoneNumber::normalize('699112233'));
        $this->assertNull(PhoneNumber::normalize('12', 'CM'));
        $this->assertNull(PhoneNumber::normalize('+999 12345678', 'CM'));
        // Chaque pays de la table a son indicatif.
        $this->assertSame([], Country::pluck('iso2')->diff(array_keys(config('phone_codes.codes')))->values()->all());
    }

    public function test_an_old_phone_number_does_not_block_other_changes(): void
    {
        $this->coordination->update(['phone' => 'poste 12']);
        $form = ['first_name' => 'Awa', 'last_name' => 'Nouveau', 'username' => 'coord.f2', 'email' => 'awa@exemple.org', 'address' => 'Douala'];
        $this->actingAs($this->coordination)->put('/profile', [...$form, 'phone' => 'poste 12'])->assertSessionHasNoErrors();
        $this->assertSame(['Awa Nouveau', 'poste 12', 'Douala'], array_values($this->coordination->fresh()->only(['name', 'phone', 'address'])));
        // Mais un nouveau numéro impossible est refusé.
        $this->put('/profile', [...$form, 'phone' => 'poste 13'])->assertSessionHasErrors('phone');
    }

    public function test_the_website_follows_the_same_rules(): void
    {
        $form = [...$this->payload(['phone' => '699112233', 'address' => 'Yaoundé', 'email' => 'Awa@Exemple.org']), 'organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'project_id' => $this->project->id];
        $this->actingAs($this->coordination)->post('/users', [...$form, 'email' => 'a@b'])->assertSessionHasErrors('email');
        $this->actingAs($this->coordination)->post('/users', $form)->assertSessionHasNoErrors();
        $user = User::where('email', 'awa@exemple.org')->firstOrFail();
        $this->assertSame(['+237 699112233', 'Yaoundé', true], [$user->phone, $user->address, $user->must_change_password]);

        $this->actingAs($this->coordination)->put('/profile', ['first_name' => 'Co', 'last_name' => 'Ord', 'username' => 'Coord.F2', 'email' => 'CO@exemple.org', 'phone' => '677 00 11 22', 'address' => 'Douala'])->assertSessionHasNoErrors();
        $this->assertSame(['coord.f2', 'co@exemple.org', '+237 677001122', 'Douala'], array_values($this->coordination->fresh()->only(['username', 'email', 'phone', 'address'])));
    }

    public function test_login_ignores_capitals_in_the_email(): void
    {
        $this->coordination->update(['email' => 'Chef@Exemple.org', 'password' => Hash::make('Tabouret#48')]);
        $this->post('/login', ['login' => 'CHEF@exemple.org', 'password' => 'Tabouret#48']);
        $this->assertAuthenticatedAs($this->coordination);
    }

    public function test_two_creations_at_the_same_moment_give_a_sentence_not_an_error(): void
    {
        // L'autre envoi arrive juste après notre contrôle « déjà pris » et juste avant l'enregistrement.
        User::creating(function (User $user): void {
            if ($user->username === 'awa.test') {
                \Illuminate\Support\Facades\DB::table('users')->insert(['uuid' => (string) Str::uuid(), 'name' => 'Rapide', 'email' => 'awa@exemple.org', 'password' => 'x']);
            }
        });
        $this->send()->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(1, User::where('email', 'awa@exemple.org')->count());
    }

    public function test_too_many_accounts_are_slowed_down_and_the_retry_works(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->send(['username' => "awa$i", 'email' => "awa$i@exemple.org"])->assertCreated();
        }
        $key = (string) Str::uuid();
        $late = fn () => $this->actingAs($this->coordination, 'sanctum')->withHeader('Idempotency-Key', $key)->postJson('/api/v1/users', $this->payload());
        $late()->assertStatus(429);
        // Une minute plus tard, le téléphone renvoie la même demande : elle passe.
        $this->travel(61)->seconds();
        $late()->assertCreated();
    }

    public function test_the_phone_has_the_same_list_of_known_passwords(): void
    {
        $file = base_path('../mobile/lib/src/core/security/known_passwords.dart');
        if (! is_file($file)) {
            $this->markTestSkipped('Le code du téléphone n’est pas là.');
        }
        preg_match_all("/^  '([a-z]+)',/m", file_get_contents($file), $words);
        $this->assertSame(KnownPasswords::WORDS, $words[1]);
    }
}
