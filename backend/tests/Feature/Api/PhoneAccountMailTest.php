<?php

namespace Tests\Feature\Api;

use App\Models\Country;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Notifications\NewAccountNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Un compte créé depuis le téléphone reçoit ses identifiants par e-mail, comme sur le site. */
class PhoneAccountMailTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->value('id'), 'code' => 'CM', 'name' => 'Cameroun']);
    }

    /** Connecte une personne avec ce rôle. */
    private function login(string $role, string $scope, ?string $id): void
    {
        $user = User::factory()->create(['organization_id' => $id ? $this->organization->id : null, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scope, 'scope_id' => $id]);
        Sanctum::actingAs($user);
    }

    /** Un projet et son premier Admin Projet. */
    private function project(array $admin = []): TestResponse
    {
        return $this->postJson("/api/v1/organizations/{$this->organization->id}/projects", [
            'mission_id' => $this->mission->id, 'code' => 'VIH', 'name' => 'Projet VIH', 'status' => 'active', 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1,
            'admin' => ['first_name' => 'Awa', 'last_name' => 'Essai', 'email' => 'awa@example.test', ...$admin],
        ]);
    }

    /** Le compte a reçu un e-mail avec un mot de passe qui marche, et la réponse ne le montre pas. */
    private function assertMailed(TestResponse $response): void
    {
        $response->assertCreated();
        $this->assertStringContainsString('Ses identifiants sont partis par e-mail à awa@example.test.', $response->json('message'));
        $user = User::where('email', 'awa@example.test')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        Notification::assertSentTo($user, NewAccountNotification::class, function (NewAccountNotification $mail) use ($user, $response): bool {
            $line = collect($mail->toMail($user)->introLines)->first(fn (string $line) => str_starts_with($line, 'Mot de passe provisoire : '));
            $password = substr($line, strlen('Mot de passe provisoire : '));
            $this->assertStringNotContainsString($password, $response->json('message'));

            return Hash::check($password, $user->password);
        });
    }

    public function test_an_account_receives_its_password_by_mail(): void
    {
        $this->login('coordination_admin', 'mission', $this->mission->id);
        $this->assertMailed($this->postJson('/api/v1/users', [
            'name' => 'Awa Essai', 'email' => 'awa@example.test', 'username' => 'awa',
            'role_id' => Role::where('code', 'coordination_admin')->value('id'), 'scope_type' => 'mission', 'scope_id' => $this->mission->id,
        ]));
    }

    public function test_the_first_project_admin_receives_its_password_by_mail(): void
    {
        $this->login('coordination_admin', 'mission', $this->mission->id);
        $this->assertMailed($this->project());
    }

    public function test_the_admin_of_a_new_organization_receives_its_password_by_mail(): void
    {
        $this->login('sago_admin', 'platform', null);
        $this->assertMailed($this->postJson('/api/v1/organizations', [
            'code' => 'NEUVE', 'name' => 'ONG neuve', 'geographic_access_type' => 'single_country', 'country_ids' => [$this->mission->country_id],
            'admin_first_name' => 'Awa', 'admin_last_name' => 'Essai', 'admin_email' => 'awa@example.test', 'admin_username' => 'awa',
        ]));
    }

    public function test_a_password_given_by_hand_offline_is_not_mailed(): void
    {
        $this->login('coordination_admin', 'mission', $this->mission->id);
        $this->project(['password_hash' => '$2b$'.substr(password_hash('Kp7m#Rx4', PASSWORD_BCRYPT, ['cost' => 10]), 4)])->assertCreated();
        Notification::assertNothingSent();
    }
}
